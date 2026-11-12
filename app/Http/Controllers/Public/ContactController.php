<?php

namespace App\Http\Controllers\Public;

use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\ContactRequest;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\SupportCase;
use App\Services\Public\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H S04 — public contact form. Creates a support case only on explicit, idempotent submission (F12).
 */
class ContactController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('public/Contact', [
            'seo' => Seo::make(__('Contact us'), __('Ask a question, report a problem or request a content correction. Every message receives a reference.')),
            'topics' => collect(CaseCategory::cases())->map(fn (CaseCategory $category): array => ['value' => $category->value, 'label' => __($category->label())])->values(),
            'prefill' => [
                'name' => $user?->name,
                'email' => $user?->email,
                'topic' => $request->query('topic') && CaseCategory::tryFrom((string) $request->query('topic')) ? $request->query('topic') : null,
                'subject' => Str::limit((string) $request->query('about'), 160, ''),
            ],
            'submittedReference' => $request->session()->get('contact_reference'),
        ]);
    }

    public function store(ContactRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $existing = SupportCase::query()->where('submission_key', $validated['submission_key'])->first();

        if ($existing) {
            return to_route('contact')->with('contact_reference', $existing->reference);
        }

        $case = DB::transaction(function () use ($request, $validated): SupportCase {
            $user = $request->user();
            $category = CaseCategory::from($validated['topic']);
            $booking = $this->ownedBooking($validated['booking_reference'] ?? null, $user?->id, $validated['email']);
            $body = $validated['message'];

            if (! empty($validated['booking_reference']) && ! $booking) {
                $body .= "\n\n".__('Booking reference provided: :reference', ['reference' => Str::upper($validated['booking_reference'])]);
            }

            $case = SupportCase::create([
                'user_id' => $user?->id,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'category' => $category,
                'subject' => Str::limit(filled($validated['subject'] ?? null) ? $validated['subject'] : $category->label(), 180),
                'booking_id' => $booking?->id,
                'status' => CaseStatus::Open,
                'priority' => $category === CaseCategory::Urgent ? 'high' : 'normal',
                'source' => 'contact_form',
                'due_at' => $category === CaseCategory::Urgent ? now()->addHours(2) : now()->addDay(),
                'contact_permission' => true,
                'submission_key' => $validated['submission_key'],
            ]);

            $case->messages()->create([
                'author_id' => $user?->id,
                'author_type' => 'user',
                'body' => $body,
                'is_internal' => false,
            ]);

            Consent::record($user, 'contact_reply', null, $case);

            return $case;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Message received. Your reference is :reference.', ['reference' => $case->reference])]);

        return to_route('contact')->with('contact_reference', $case->reference);
    }

    /**
     * Link a booking only when it belongs to the signed-in user or the same contact email.
     */
    private function ownedBooking(?string $reference, ?int $userId, string $email): ?Booking
    {
        if (blank($reference)) {
            return null;
        }

        return Booking::query()
            ->where('reference', Str::upper(trim($reference)))
            ->where(fn ($query) => $query
                ->when($userId, fn ($q) => $q->where('user_id', $userId))
                ->orWhereHas('user', fn ($q) => $q->where('email', $email)))
            ->first();
    }
}
