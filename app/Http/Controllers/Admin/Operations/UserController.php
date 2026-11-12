<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\AccessPurpose;
use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\Permission;
use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\PresentsBookings;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Users\ChangeUserStatusRequest;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\PrivacyRequest;
use App\Models\Review;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Editorial\AccessGrants;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Masked account lookup, account status and privacy queue (AD S18).
 */
class UserController extends Controller
{
    use FlashesToasts, PaginatesLists, PresentsBookings, StreamsCsv;

    /**
     * Column sorts offered by the account list (`key` ascending, `-key` descending).
     *
     * @var array<string, string>
     */
    private const SORTS = ['joined' => 'created_at', 'last_login' => 'last_login_at', 'name' => 'name'];

    /**
     * Masked lookup by exact email or reference, recent accounts, or the privacy queue.
     */
    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $filters = $this->filters($request);
        $lookup = $filters['q'] !== '' ? $this->lookup($filters['q']) : null;
        $query = $this->accountQuery($filters, $lookup);

        if (! $this->applySort($query, $filters['sort'], self::SORTS)) {
            $query->latest();
        }

        $users = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (User $user) => $this->userRow($user, $viewer));

        $privacy = $filters['tab'] === 'privacy'
            ? PrivacyRequest::query()
                ->with(['user', 'handler:id,name'])
                ->when(PrivacyRequestStatus::tryFrom($filters['privacy_status']), fn (Builder $q, PrivacyRequestStatus $s) => $q->where('status', $s))
                ->when(PrivacyRequestType::tryFrom($filters['privacy_type']), fn (Builder $q, PrivacyRequestType $t) => $q->where('type', $t))
                ->orderByRaw("case status when 'requested' then 0 when 'verifying' then 1 when 'processing' then 2 else 3 end")
                ->latest()
                ->orderByDesc('id')
                ->paginate($this->perPage($request))
                ->withQueryString()
                ->through(fn (PrivacyRequest $privacyRequest) => $this->privacyRow($privacyRequest, $viewer))
            : null;

        return Inertia::render('admin/users/Index', [
            'filters' => $filters,
            'users' => $users,
            'lookupMatched' => $lookup === null ? null : count($lookup) > 0,
            'privacyRequests' => $privacy,
            'openPrivacyCount' => PrivacyRequest::query()->whereIn('status', [PrivacyRequestStatus::Requested, PrivacyRequestStatus::Verifying, PrivacyRequestStatus::Processing])->count(),
            'retentionCategories' => $this->retentionCategories(),
            'can' => ['processPrivacy' => $viewer->hasPermission(Permission::ProcessPrivacy)],
        ]);
    }

    /**
     * Audited CSV of the filtered account list. Contact details are always masked and names are
     * shortened to first name and initial; the stated purpose is recorded.
     */
    public function export(Request $request): StreamedResponse
    {
        $purpose = $request->validate(['purpose' => ['required', 'string', 'min:5', 'max:255']])['purpose'];
        $filters = $this->filters($request);
        $lookup = $filters['q'] !== '' ? $this->lookup($filters['q']) : null;
        $query = $this->accountQuery($filters, $lookup);

        if (! $this->applySort($query, $filters['sort'], self::SORTS)) {
            $query->latest();
        }

        AuditEvent::record('users.exported', null, $purpose, [
            'filters' => array_filter(Arr::except($filters, ['tab', 'privacy_status', 'privacy_type', 'q'])) + ['lookup' => $filters['q'] !== ''],
            'rows' => (clone $query)->count(),
        ], $request->user());

        return $this->streamCsv('accounts-'.now()->format('Ymd-His').'.csv', [
            'account_id', 'type', 'name', 'email_masked', 'status', 'bookings', 'support_cases', 'joined_ist', 'last_sign_in_ist',
        ], function (callable $write) use ($query): void {
            $ist = fn (?CarbonInterface $at): ?string => $at?->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i');

            $query->orderByDesc('id')->chunk(500, function ($users) use ($write, $ist): void {
                foreach ($users as $user) {
                    $write([
                        $user->id,
                        $user->is_staff ? 'staff' : 'devotee',
                        Review::publicAuthor($user->name),
                        $user->maskedEmail(),
                        $user->status,
                        (int) $user->bookings_count,
                        (int) $user->support_cases_count,
                        $ist($user->created_at),
                        $ist($user->last_login_at),
                    ]);
                }
            });
        });
    }

    /**
     * Validated list filters from the query string.
     *
     * @return array{tab: string, q: string, type: string, status: string, last_login: string, sort: string, privacy_status: string, privacy_type: string}
     */
    private function filters(Request $request): array
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';

        return [
            'tab' => $text('tab') === 'privacy' ? 'privacy' : 'accounts',
            'q' => mb_substr($text('q'), 0, 120),
            'type' => in_array($text('type'), ['devotee', 'staff'], true) ? $text('type') : 'devotee',
            'status' => in_array($text('status'), ['active', 'suspended', 'deleted'], true) ? $text('status') : '',
            'last_login' => in_array($text('last_login'), ['7d', '30d', 'dormant', 'never'], true) ? $text('last_login') : '',
            'sort' => $this->sortValue($request, array_keys(self::SORTS)),
            'privacy_status' => PrivacyRequestStatus::tryFrom($text('privacy_status')) ? $text('privacy_status') : '',
            'privacy_type' => PrivacyRequestType::tryFrom($text('privacy_type')) ? $text('privacy_type') : '',
        ];
    }

    /**
     * Account list query: an exact lookup, or the type, status and last sign-in filters.
     *
     * @param  array<string, string>  $filters
     * @param  list<int>|null  $lookup
     * @return Builder<User>
     */
    private function accountQuery(array $filters, ?array $lookup): Builder
    {
        return User::query()
            ->withCount(['bookings', 'supportCases'])
            ->when($lookup !== null, fn (Builder $q) => $q->whereKey($lookup ?: [0]))
            ->when($lookup === null, fn (Builder $q) => $q
                ->where('is_staff', $filters['type'] === 'staff')
                ->when($filters['status'] !== '', fn (Builder $s) => $s->where('status', $filters['status']))
                ->when($filters['last_login'] === '7d', fn (Builder $s) => $s->where('last_login_at', '>=', now()->subDays(7)))
                ->when($filters['last_login'] === '30d', fn (Builder $s) => $s->where('last_login_at', '>=', now()->subDays(30)))
                ->when($filters['last_login'] === 'dormant', fn (Builder $s) => $s->where('last_login_at', '<', now()->subDays(90)))
                ->when($filters['last_login'] === 'never', fn (Builder $s) => $s->whereNull('last_login_at')));
    }

    /**
     * Account detail. Access is recorded with its purpose.
     */
    public function show(Request $request, User $user): Response
    {
        $viewer = $request->user();
        $user->load('city');

        $canUnmask = $viewer->hasPermission(Permission::ViewSensitiveIntake) || $viewer->hasPermission(Permission::ViewContactDetails);
        $purpose = AccessPurpose::tryFrom($request->string('purpose')->toString());
        $unmasked = $canUnmask && $purpose !== null;

        AuditEvent::record('user.viewed', $user, $purpose?->label() ?? __('Masked lookup (no purpose given)'), [
            'purpose' => $purpose?->value,
            'contact_unmasked' => $unmasked,
        ], $viewer);

        $bookings = $user->bookings()
            ->submitted()
            ->with(['service', 'city', 'assignedProvider', 'requestedProvider', 'operator', 'user'])
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Booking $booking) => $this->bookingRow($booking, $unmasked ? $viewer : null));

        $statusCounts = $user->bookings()->submitted()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $group = fn (array $statuses) => (int) collect($statuses)->sum(fn (BookingStatus $s) => $statusCounts[$s->value] ?? 0);
        $terminal = collect(BookingStatus::cases())->filter->isTerminal()->values()->all();

        $roles = $user->is_staff
            ? $user->roleGrants()->effective()->get()->map(fn ($grant) => [
                'role' => $grant->role->value,
                'label' => $grant->role->label(),
                'expires_at' => $grant->expires_at?->toIso8601String(),
            ])->values()
            : collect();

        return Inertia::render('admin/users/Show', [
            'account' => array_merge($this->userRow($user, $viewer), [
                'email' => $unmasked ? $user->email : $user->maskedEmail(),
                'phone' => $user->phone ? ($unmasked ? $user->phone : $this->maskPhone($user->phone)) : null,
                'locale' => $user->preferred_locale,
                'city' => $user->city?->name,
                'marketing_opt_in' => $user->marketing_opt_in,
                'service_notices' => $user->service_notices,
                'terms_accepted_at' => $user->terms_accepted_at?->toIso8601String(),
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                'roles' => $roles,
                'sessions_count' => DB::table('sessions')->where('user_id', $user->id)->count(),
            ]),
            'bookings' => $bookings,
            'bookingCounts' => [
                'total' => (int) $statusCounts->sum(),
                'active' => (int) $statusCounts->sum() - $group($terminal) - (int) ($statusCounts[BookingStatus::PaidNeedsResolution->value] ?? 0) - (int) ($statusCounts[BookingStatus::FulfilmentException->value] ?? 0),
                'exceptions' => $group([BookingStatus::PaidNeedsResolution, BookingStatus::FulfilmentException, BookingStatus::NoShow]),
                'completed' => $group([BookingStatus::Completed]),
                'closed' => $group([BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Withdrawn, BookingStatus::Expired]),
            ],
            'cases' => $user->supportCases()->with('assignee:id,name')->latest()->limit(10)->get()->map(fn (SupportCase $case) => [
                'id' => $case->id,
                'reference' => $case->reference,
                'subject' => $case->subject,
                'category_label' => $case->category->label(),
                'status' => $case->status->value,
                'status_label' => $case->status === CaseStatus::AwaitingUser ? 'Awaiting requester' : $case->status->label(),
                'priority' => $case->priority,
                'assignee' => $case->assignee?->name,
                'updated_at' => $case->updated_at?->toIso8601String(),
            ]),
            'privacyRequests' => $user->privacyRequests()->with('handler:id,name')->latest()->get()->map(fn (PrivacyRequest $p) => $this->privacyRow($p, $viewer, $unmasked)),
            'consents' => Consent::query()->where('user_id', $user->id)->latest('id')->limit(10)->get()->map(fn (Consent $consent) => [
                'id' => $consent->id,
                'purpose' => Str::headline($consent->purpose),
                'granted' => $consent->granted,
                'policy_version_id' => $consent->policy_version_id,
                'created_at' => $consent->created_at?->toIso8601String(),
            ]),
            'retentionCategories' => $this->retentionCategories(),
            'contactAccess' => [
                'can_unmask' => $canUnmask,
                'unmasked' => $unmasked,
                'purpose' => $purpose?->value,
                'purpose_label' => $purpose?->label(),
                'purposes' => AccessPurpose::options(),
            ],
            'can' => [
                'manageAccess' => $viewer->hasPermission(Permission::ManageAccess),
                'processPrivacy' => $viewer->hasPermission(Permission::ProcessPrivacy),
                'viewBookings' => $viewer->hasPermission(Permission::ViewBookings),
                'manageSupport' => $viewer->hasPermission(Permission::ManageSupport),
                'isSelf' => $viewer->is($user),
            ],
        ]);
    }

    /**
     * Suspend an account and end its sessions.
     */
    public function suspend(ChangeUserStatusRequest $request, User $user, AccessGrants $grants): RedirectResponse
    {
        $this->ensureCanChange($request->user(), $user, $grants, __('You cannot suspend your own account.'));

        if ($user->status !== 'active') {
            return $this->backWithToast(__('Only active accounts can be suspended.'), 'info');
        }

        $user->forceFill(['status' => 'suspended'])->save();
        $revoked = DB::table('sessions')->where('user_id', $user->id)->delete();

        AuditEvent::record('user.suspended', $user, $request->validated('reason'), ['sessions_revoked' => $revoked], $request->user());

        return $this->backWithToast(__('Account suspended and :count session(s) ended.', ['count' => $revoked]));
    }

    /**
     * Reactivate a suspended account.
     */
    public function reactivate(ChangeUserStatusRequest $request, User $user, AccessGrants $grants): RedirectResponse
    {
        $this->ensureCanChange($request->user(), $user, $grants, __('You cannot reactivate your own account.'));

        if ($user->status !== 'suspended') {
            return $this->backWithToast(__('Only suspended accounts can be reactivated.'), 'info');
        }

        $user->forceFill(['status' => 'active'])->save();
        AuditEvent::record('user.reactivated', $user, $request->validated('reason'), [], $request->user());

        return $this->backWithToast(__('Account reactivated.'));
    }

    /**
     * End every active session for the account.
     */
    public function revokeSessions(Request $request, User $user, AccessGrants $grants): RedirectResponse
    {
        $this->ensureCanChange($request->user(), $user, $grants, __('Sign out of your own sessions from your security settings.'));

        $revoked = DB::table('sessions')->where('user_id', $user->id)->delete();
        AuditEvent::record('user.sessions_revoked', $user, null, ['count' => $revoked], $request->user());

        return $this->backWithToast(__(':count session(s) ended.', ['count' => $revoked]));
    }

    /**
     * Nobody changes their own account here, and only super admins change admins or super admins.
     */
    private function ensureCanChange(User $actor, User $target, AccessGrants $grants, string $selfMessage): void
    {
        if ($actor->is($target)) {
            throw DomainRuleException::because('SELF_APPROVAL', $selfMessage);
        }

        $grants->ensureCanActOn($target, $actor);
    }

    /**
     * Resolve an exact email or a TA-/SC-/PR- reference to user ids. Never fuzzy-matches.
     *
     * @return list<int>
     */
    private function lookup(string $query): array
    {
        $upper = strtoupper($query);

        $id = match (true) {
            str_contains($query, '@') => User::query()->whereRaw('lower(email) = ?', [mb_strtolower($query)])->value('id'),
            str_starts_with($upper, 'TA-') => Booking::query()->where('reference', $upper)->value('user_id'),
            str_starts_with($upper, 'SC-') => SupportCase::query()->where('reference', $upper)->value('user_id'),
            str_starts_with($upper, 'PR-') => PrivacyRequest::query()->where('reference', $upper)->value('user_id'),
            default => null,
        };

        return $id ? [(int) $id] : [];
    }

    /**
     * Account row projection with masked contact data.
     *
     * @return array<string, mixed>
     */
    private function userRow(User $user, User $viewer): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => ($viewer->hasPermission(Permission::ViewSensitiveIntake) || $viewer->hasPermission(Permission::ViewContactDetails)) ? $user->email : $user->maskedEmail(),
            'is_staff' => $user->is_staff,
            'status' => $user->status,
            'bookings_count' => $user->bookings_count ?? null,
            'cases_count' => $user->support_cases_count ?? null,
            'created_at' => $user->created_at?->toIso8601String(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }

    /**
     * Privacy request row.
     *
     * @return array<string, mixed>
     */
    private function privacyRow(PrivacyRequest $request, User $viewer, ?bool $unmask = null): array
    {
        $unmask ??= $viewer->hasPermission(Permission::ViewSensitiveIntake) || $viewer->hasPermission(Permission::ViewContactDetails);

        return [
            'id' => $request->id,
            'reference' => $request->reference,
            'type' => $request->type->value,
            'type_label' => match ($request->type) {
                PrivacyRequestType::Export => 'Data export',
                PrivacyRequestType::Deletion => 'Deletion',
                PrivacyRequestType::ConsentWithdrawal => 'Consent withdrawal',
            },
            'status' => $request->status->value,
            'status_label' => Str::headline($request->status->value),
            'user_id' => $request->user_id,
            'user_name' => $request->user?->name,
            'user_email' => $request->user ? ($unmask ? $request->user->email : $request->user->maskedEmail()) : null,
            'scope_note' => $request->scope_note,
            'notes' => $request->notes,
            'handler' => $request->handler?->name,
            'retained_categories' => $request->retained_categories ?? [],
            'verified_at' => $request->verified_at?->toIso8601String(),
            'completed_at' => $request->completed_at?->toIso8601String(),
            'export_ready' => $request->export_path !== null && $request->export_expires_at?->isFuture(),
            'export_expires_at' => $request->export_expires_at?->toIso8601String(),
            'created_at' => $request->created_at?->toIso8601String(),
        ];
    }

    /**
     * Retention categories offered when completing a privacy request.
     *
     * @return list<array{value: string, label: string}>
     */
    private function retentionCategories(): array
    {
        return [
            ['value' => 'bookings', 'label' => 'Booking records (service history)'],
            ['value' => 'payments_refunds', 'label' => 'Payments and refunds (finance obligations)'],
            ['value' => 'support_cases', 'label' => 'Support cases (open disputes)'],
            ['value' => 'audit_log', 'label' => 'Audit log (security)'],
            ['value' => 'consents', 'label' => 'Consent records'],
        ];
    }

    /**
     * Mask a phone number, keeping the last two digits.
     */
    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        return '••••••'.substr($digits, -2);
    }
}
