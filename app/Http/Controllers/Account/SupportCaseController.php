<?php

namespace App\Http\Controllers\Account;

use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\StoreSupportCaseRequest;
use App\Models\Booking;
use App\Models\CaseMessage;
use App\Models\SupportCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S12–S13: own support cases, idempotent creation and a private thread (F12).
 */
class SupportCaseController extends Controller
{
    /**
     * Status filters on the case list ("awaiting" means waiting for the devotee's reply).
     *
     * @var list<string>
     */
    private const STATUS_FILTERS = ['open', 'awaiting', 'closed'];

    /**
     * List cases and show the create form.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $status = in_array($request->query('status'), self::STATUS_FILTERS, true) ? (string) $request->query('status') : null;
        $search = Str::limit(trim((string) $request->query('q')), 80, '');
        $search = $search === '' ? null : $search;

        $cases = $this->filtered($user, $status, $search)
            ->with('booking')
            ->latest('updated_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (SupportCase $case) => $this->summary($case));

        $bookings = $user->bookings()->submitted()->with('service')->latest()->take(50)->get();
        $prefill = $bookings->firstWhere('id', $request->query('booking'));

        return Inertia::render('account/support/Index', [
            'cases' => $cases,
            'filters' => ['status' => $status, 'q' => $search],
            'counts' => [
                'all' => $this->filtered($user, null, $search)->count(),
                ...collect(self::STATUS_FILTERS)->mapWithKeys(fn (string $name) => [$name => $this->filtered($user, $name, $search)->count()])->all(),
            ],
            'hasAnyCase' => $user->supportCases()->exists(),
            'categories' => collect(CaseCategory::cases())
                ->reject(fn (CaseCategory $category) => $category === CaseCategory::ContentCorrection)
                ->map(fn (CaseCategory $category) => ['value' => $category->value, 'label' => __($category->label())])
                ->values(),
            'bookings' => $bookings->map(fn (Booking $booking) => [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'title' => $booking->service?->translated('title'),
                'status_label' => __($booking->status->label()),
            ])->values(),
            'prefillBookingId' => $prefill?->id,
            'openCreate' => $prefill !== null || $request->boolean('new'),
        ]);
    }

    /**
     * Create a case once per submission key.
     */
    public function store(StoreSupportCaseRequest $request): RedirectResponse
    {
        $user = $request->user();
        $key = $request->validated('submission_key');

        $existing = SupportCase::query()->where('submission_key', $key)->first();

        if ($existing !== null) {
            abort_unless($existing->user_id === $user->id, 404);

            return redirect()->route('account.support.show', $existing);
        }

        $category = CaseCategory::from($request->validated('category'));
        $urgent = in_array($category, [CaseCategory::Urgent, CaseCategory::Payment], true);

        $case = DB::transaction(function () use ($user, $request, $category, $urgent, $key): SupportCase {
            $case = SupportCase::create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'category' => $category,
                'subject' => $request->validated('subject'),
                'booking_id' => $request->validated('booking_id'),
                'status' => CaseStatus::Open,
                'priority' => $urgent ? 'high' : 'normal',
                'source' => 'account',
                'due_at' => $category === CaseCategory::Urgent ? now()->addHours(2) : now()->addDay(),
                'contact_permission' => true,
                'submission_key' => $key,
            ]);

            $case->messages()->create([
                'author_id' => $user->id,
                'author_type' => 'user',
                'body' => $request->validated('message'),
                'is_internal' => false,
            ]);

            return $case;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Case :reference created. We will reply here and by email.', ['reference' => $case->reference])]);

        return redirect()->route('account.support.show', $case);
    }

    /**
     * Private thread for the owner. Internal staff notes are never included.
     */
    public function show(Request $request, string $locale, SupportCase $case): Response
    {
        $this->ensureOwnsCase($request->user(), $case);

        $case->load('booking.service');

        return Inertia::render('account/support/Show', [
            'supportCase' => [
                ...$this->summary($case),
                'booking' => $case->booking ? [
                    'id' => $case->booking->id,
                    'reference' => $case->booking->reference,
                    'title' => $case->booking->service?->translated('title'),
                ] : null,
                'resolved_at' => $case->resolved_at?->toIso8601String(),
                'can_reply' => ! in_array($case->status, [CaseStatus::Resolved, CaseStatus::Closed], true),
                'can_reopen' => $case->status === CaseStatus::Resolved,
                'can_resolve' => ! in_array($case->status, [CaseStatus::Resolved, CaseStatus::Closed], true),
            ],
            'messages' => $case->publicMessages()->get()->map(fn (CaseMessage $message) => [
                'id' => $message->id,
                'mine' => $message->author_type === 'user',
                'author' => $message->author_type === 'user' ? __('You') : __('Temple Astro support'),
                'body' => $message->body,
                'created_at' => $message->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Add a reply to an open case.
     */
    public function reply(Request $request, string $locale, SupportCase $case): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwnsCase($user, $case);

        $validated = $request->validate(
            ['body' => ['required', 'string', 'min:2', 'max:5000']],
            ['body.required' => __('Write a reply before sending.')],
        );

        if (in_array($case->status, [CaseStatus::Resolved, CaseStatus::Closed], true)) {
            return back()->withErrors(['body' => __('This case is :status. Reopen it to continue the conversation.', ['status' => mb_strtolower(__($case->status->label()))])]);
        }

        $case->messages()->create([
            'author_id' => $user->id,
            'author_type' => 'user',
            'body' => $validated['body'],
            'is_internal' => false,
        ]);

        $case->forceFill(['status' => $case->status === CaseStatus::AwaitingUser ? CaseStatus::Open : $case->status])->touch();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reply sent.')]);

        return back();
    }

    /**
     * The devotee closes their own open case once the problem is solved. It can be reopened later.
     */
    public function resolve(Request $request, string $locale, SupportCase $case): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwnsCase($user, $case);

        if (in_array($case->status, [CaseStatus::Resolved, CaseStatus::Closed], true)) {
            return back()->withErrors(['resolve' => __('This case is already :status.', ['status' => mb_strtolower(__($case->status->label()))])]);
        }

        DB::transaction(function () use ($case, $user): void {
            $case->update(['status' => CaseStatus::Resolved, 'resolved_at' => now()]);
            $case->messages()->create([
                'author_id' => $user->id,
                'author_type' => 'user',
                'body' => __('I marked this case as resolved.'),
                'is_internal' => false,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Case marked as resolved. You can reopen it if you need more help.')]);

        return back();
    }

    /**
     * Reopen a resolved case.
     */
    public function reopen(Request $request, string $locale, SupportCase $case): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwnsCase($user, $case);

        $validated = $request->validate(['body' => ['nullable', 'string', 'max:5000']]);

        if ($case->status !== CaseStatus::Resolved) {
            return back()->withErrors(['reopen' => __('Only resolved cases can be reopened. For a closed case, open a new one.')]);
        }

        DB::transaction(function () use ($case, $user, $validated): void {
            $case->update(['status' => CaseStatus::Open, 'resolved_at' => null, 'due_at' => now()->addDay()]);
            $case->messages()->create([
                'author_id' => $user->id,
                'author_type' => 'user',
                'body' => filled($validated['body'] ?? null) ? $validated['body'] : __('I reopened this case.'),
                'is_internal' => false,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Case reopened. Our team will follow up.')]);

        return back();
    }

    /**
     * The devotee's cases narrowed by status filter and a reference or subject search.
     *
     * @return HasMany<SupportCase, User>
     */
    private function filtered(User $user, ?string $status, ?string $search): HasMany
    {
        $finished = [CaseStatus::Resolved, CaseStatus::Closed];

        return $user->supportCases()
            ->when($status === 'open', fn (Builder $query) => $query->whereNotIn('status', $finished))
            ->when($status === 'awaiting', fn (Builder $query) => $query->where('status', CaseStatus::AwaitingUser))
            ->when($status === 'closed', fn (Builder $query) => $query->whereIn('status', $finished))
            ->when($search, function (Builder $query, string $term): void {
                $like = '%'.str_replace(['%', '_'], '', $term).'%';

                $query->where(fn (Builder $match) => $match->where('reference', 'like', $like)->orWhere('subject', 'like', $like));
            });
    }

    /**
     * 404 unless the case belongs to the user.
     */
    private function ensureOwnsCase(User $user, SupportCase $case): void
    {
        abort_unless($case->user_id === $user->id, 404);
    }

    /**
     * List projection.
     *
     * @return array<string, mixed>
     */
    private function summary(SupportCase $case): array
    {
        return [
            'id' => $case->id,
            'reference' => $case->reference,
            'subject' => $case->subject,
            'category' => $case->category->value,
            'category_label' => __($case->category->label()),
            'status' => $case->status->value,
            'status_label' => __($case->status->label()),
            'booking_reference' => $case->booking?->reference,
            'created_at' => $case->created_at?->toIso8601String(),
            'updated_at' => $case->updated_at?->toIso8601String(),
        ];
    }
}
