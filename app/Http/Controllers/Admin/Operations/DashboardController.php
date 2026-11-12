<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\ContentStatus;
use App\Enums\Permission;
use App\Enums\QuoteStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Http\Controllers\Admin\Operations\Concerns\PresentsBookings;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\City;
use App\Models\ContentVersion;
use App\Models\NotificationLog;
use App\Models\PanchangamDay;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Models\Refund;
use App\Models\SupportCase;
use App\Models\Temple;
use App\Models\User;
use App\Services\Content\ContentTypes;
use App\Services\Reports\ActivityFeed;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Role-aware work queue for the operations console (AD S02).
 */
class DashboardController extends Controller
{
    use PresentsBookings;

    /**
     * Number of rows shown in each dashboard list.
     */
    private const LIST_LIMIT = 6;

    /**
     * Timezone used for day boundaries in the console.
     */
    private const TIMEZONE = 'Asia/Kolkata';

    /**
     * Show the dashboard.
     */
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('admin/Dashboard', [
            'greeting' => [
                'name' => $user->name,
                'roles' => collect($user->activeRoles())->map(fn (Role $role) => $role->label())->values()->all(),
            ],
            'generatedAt' => now()->toIso8601String(),
            'bookings' => $user->hasPermission(Permission::ViewBookings) ? $this->bookingQueues($user) : null,
            'refunds' => $user->hasPermission(Permission::ApproveRefunds) || $user->hasPermission(Permission::ViewPayments) ? $this->refundsAwaitingApproval() : null,
            'cases' => $user->hasPermission(Permission::ManageSupport) ? $this->urgentCases() : null,
            'notifications' => $user->hasPermission(Permission::ManageBookings) || $user->hasPermission(Permission::ManageSupport) ? $this->failedNotifications() : null,
            'panchangam' => $user->canEditContentType('panchangam') || $user->hasPermission(Permission::ManageImports) || $user->hasPermission(Permission::ViewBookings) ? $this->missingPanchangam() : null,
            'providers' => $user->hasPermission(Permission::ManageProviders) ? $this->expiringProviders() : null,
            'editorial' => $user->editableContentTypes() !== [] || $user->hasPermission(Permission::ReviewContent) ? $this->editorialWork($user) : null,
            'partnerChanges' => $user->hasPermission(Permission::ReviewPartnerSubmissions) ? $this->partnerChanges() : null,
            'activity' => app(ActivityFeed::class)->recent($user),
            'canViewAudit' => $user->hasPermission(Permission::ViewAudit),
        ]);
    }

    /**
     * Booking work queues and the 14-day request trend.
     *
     * @return array<string, mixed>
     */
    private function bookingQueues(User $user): array
    {
        $with = ['user', 'service', 'city', 'assignedProvider', 'requestedProvider', 'operator', 'acceptedQuote', 'quotes'];

        $newRequests = Booking::query()
            ->whereIn('status', [BookingStatus::Submitted, BookingStatus::UnderReview])
            ->with($with)
            ->orderBy('submitted_at')
            ->get();

        $offersExpiring = Booking::query()
            ->where('status', BookingStatus::OfferIssued)
            ->whereHas('quotes', fn (Builder $q) => $q->where('status', QuoteStatus::Issued)->whereBetween('expires_at', [now(), now()->addHours(24)]))
            ->with($with)
            ->get()
            ->sortBy(fn (Booking $booking) => $this->bookingDueAt($booking))
            ->values();

        $upcoming = Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested])
            ->whereBetween('scheduled_start', [now(), now()->addHours(48)])
            ->with($with)
            ->orderBy('scheduled_start')
            ->get();

        $exceptions = Booking::query()
            ->whereIn('status', [BookingStatus::PaidNeedsResolution, BookingStatus::FulfilmentException, BookingStatus::NoShow])
            ->with($with)
            ->latest('updated_at')
            ->get();

        $awaitingPayment = Booking::query()->where('status', BookingStatus::AwaitingPayment)->count();
        $awaitingClarification = Booking::query()->where('status', BookingStatus::AwaitingClarification)->count();

        $newRows = $newRequests->map(fn (Booking $booking) => $this->bookingRow($booking, $user));

        return [
            'new' => [
                'count' => $newRequests->count(),
                'overdue' => $newRows->where('is_overdue', true)->count(),
                'unassigned' => $newRequests->whereNull('operator_id')->count(),
                'rows' => $newRows->take(self::LIST_LIMIT)->values()->all(),
            ],
            'offers_expiring' => [
                'count' => $offersExpiring->count(),
                'rows' => $offersExpiring->take(self::LIST_LIMIT)->map(fn (Booking $booking) => $this->bookingRow($booking, $user))->values()->all(),
            ],
            'upcoming' => [
                'count' => $upcoming->count(),
                'rows' => $upcoming->take(self::LIST_LIMIT)->map(fn (Booking $booking) => $this->bookingRow($booking, $user))->values()->all(),
            ],
            'exceptions' => [
                'count' => $exceptions->count(),
                'paid_needs_resolution' => $exceptions->where('status', BookingStatus::PaidNeedsResolution)->count(),
                'rows' => $exceptions->take(self::LIST_LIMIT)->map(fn (Booking $booking) => $this->bookingRow($booking, $user))->values()->all(),
            ],
            'awaiting_payment' => $awaitingPayment,
            'awaiting_clarification' => $awaitingClarification,
            'trend' => $this->requestTrend(),
        ];
    }

    /**
     * Requests submitted per IST day over the last 14 days (oldest first).
     *
     * @return list<array{date: string, count: int}>
     */
    private function requestTrend(): array
    {
        $today = now(self::TIMEZONE)->startOfDay();
        $start = $today->copy()->subDays(13);

        $counts = Booking::query()
            ->where('submitted_at', '>=', $start->copy()->utc())
            ->pluck('submitted_at')
            ->countBy(fn (CarbonInterface $submittedAt) => $submittedAt->copy()->setTimezone(self::TIMEZONE)->toDateString());

        return collect(range(0, 13))
            ->map(function (int $offset) use ($start, $counts): array {
                $date = $start->copy()->addDays($offset)->toDateString();

                return ['date' => $date, 'count' => (int) ($counts[$date] ?? 0)];
            })
            ->all();
    }

    /**
     * Refunds awaiting a finance decision.
     *
     * @return array{count: int, total: string, failed: int, rows: list<array<string, mixed>>}
     */
    private function refundsAwaitingApproval(): array
    {
        $query = Refund::query()->where('status', RefundStatus::Requested);

        return [
            'count' => (clone $query)->count(),
            'total' => Money::format((int) (clone $query)->sum('amount_minor')),
            'failed' => Refund::query()->where('status', RefundStatus::Failed)->count(),
            'rows' => $query->with(['booking', 'requester'])->oldest()->limit(self::LIST_LIMIT)->get()
                ->map(fn (Refund $refund) => [
                    'id' => $refund->id,
                    'reference' => $refund->reference,
                    'amount' => Money::format($refund->amount_minor, $refund->currency),
                    'reason' => $refund->reason,
                    'booking_id' => $refund->booking_id,
                    'booking_reference' => $refund->booking?->reference,
                    'requested_by' => $refund->requester?->name ?? 'System',
                    'created_at' => $refund->created_at?->toIso8601String(),
                ])->all(),
        ];
    }

    /**
     * Open urgent support cases.
     *
     * @return array{count: int, rows: list<array<string, mixed>>}
     */
    private function urgentCases(): array
    {
        $query = SupportCase::query()
            ->where('priority', 'urgent')
            ->whereIn('status', [CaseStatus::Open, CaseStatus::InProgress]);

        return [
            'count' => (clone $query)->count(),
            'rows' => $query->with(['assignee', 'booking'])->orderBy('due_at')->limit(self::LIST_LIMIT)->get()
                ->map(fn (SupportCase $case) => [
                    'id' => $case->id,
                    'reference' => $case->reference,
                    'subject' => $case->subject,
                    'category' => $case->category->label(),
                    'status' => $case->status->value,
                    'status_label' => $case->status->label(),
                    'assignee' => $case->assignee?->name,
                    'booking_reference' => $case->booking?->reference,
                    'due_at' => $case->due_at?->toIso8601String(),
                    'is_overdue' => $case->due_at?->isPast() ?? false,
                ])->all(),
        ];
    }

    /**
     * Notifications that failed delivery and need an operator.
     *
     * @return array{count: int, rows: list<array<string, mixed>>}
     */
    private function failedNotifications(): array
    {
        $query = NotificationLog::query()->where('status', 'failed');

        return [
            'count' => (clone $query)->count(),
            'rows' => $query->with('booking')->latest('id')->limit(self::LIST_LIMIT)->get()
                ->map(fn (NotificationLog $log) => [
                    'id' => $log->id,
                    'template' => $log->template,
                    'destination' => $log->destination,
                    'attempts' => $log->attempts,
                    'last_error' => $log->last_error ? mb_substr($log->last_error, 0, 140) : null,
                    'booking_id' => $log->booking_id,
                    'booking_reference' => $log->booking?->reference,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->all(),
        ];
    }

    /**
     * Partner proposals (services, prices, profiles) waiting for an admin.
     *
     * @return array{count: int, oldest_submitted_at: string|null, oldest_hours: int|null}
     */
    private function partnerChanges(): array
    {
        $oldest = PartnerSubmission::query()->pending()->min('created_at');

        return [
            'count' => PartnerSubmission::query()->pending()->count(),
            'oldest_submitted_at' => $oldest ? Carbon::parse($oldest)->toIso8601String() : null,
            'oldest_hours' => $oldest ? (int) Carbon::parse($oldest)->diffInHours(now()) : null,
        ];
    }

    /**
     * Supported cities missing a published Panchangam day in the next 30 days.
     *
     * @return array{total: int, cities: list<array{id: int, name: string, missing: int, first_missing: string|null}>}
     */
    private function missingPanchangam(): array
    {
        $start = now(self::TIMEZONE)->startOfDay();
        $dates = collect(range(0, 29))->map(fn (int $offset) => $start->copy()->addDays($offset)->toDateString());
        $cities = City::query()->where('is_panchangam_supported', true)->orderBy('sort')->orderBy('name')->get();

        $published = PanchangamDay::query()
            ->whereIn('city_id', $cities->pluck('id'))
            ->where('status', 'published')
            ->whereBetween('date', [$dates->first(), $dates->last()])
            ->get(['city_id', 'date'])
            ->groupBy('city_id')
            ->map(fn ($days) => $days->map(fn (PanchangamDay $day) => $day->date->toDateString())->unique()->all());

        $rows = $cities
            ->map(function (City $city) use ($dates, $published): array {
                $missing = $dates->diff($published->get($city->id, []))->values();

                return [
                    'id' => $city->id,
                    'name' => $city->name,
                    'missing' => $missing->count(),
                    'first_missing' => $missing->first(),
                ];
            })
            ->filter(fn (array $row) => $row['missing'] > 0)
            ->values();

        return [
            'total' => $rows->sum('missing'),
            'cities' => $rows->all(),
        ];
    }

    /**
     * Providers whose verification evidence expires within 30 days (or already has).
     *
     * @return array{count: int, rows: list<array<string, mixed>>}
     */
    private function expiringProviders(): array
    {
        $providers = Provider::query()
            ->whereNotNull('verification_expires_at')
            ->where('verification_expires_at', '<=', now()->addDays(30))
            ->whereNotIn('verification_status', ['draft', 'suspended'])
            ->orderBy('verification_expires_at')
            ->get();

        return [
            'count' => $providers->count(),
            'rows' => $providers->take(self::LIST_LIMIT)->map(fn (Provider $provider) => [
                'id' => $provider->id,
                'name' => $provider->name,
                'type_label' => $provider->type->label(),
                'is_published' => $provider->is_published,
                'expires_at' => $provider->verification_expires_at?->toIso8601String(),
                'expired' => $provider->verification_expires_at?->isPast() ?? false,
            ])->values()->all(),
        ];
    }

    /**
     * Editor and reviewer work (AD S02): own drafts, returned and scheduled versions,
     * the review queue and stale temple listings.
     *
     * @return array{mine: array{drafts: int, returned: int, scheduled: int, rows: list<array<string, mixed>>}|null, review: array{count: int, oldest_submitted_at: string|null, oldest_hours: int|null}|null, stale_temples: int}
     */
    private function editorialWork(User $user): array
    {
        $mine = null;

        if ($user->editableContentTypes() !== []) {
            $own = fn () => ContentVersion::query()->where('author_id', $user->id);

            $mine = [
                'drafts' => $own()->where('status', ContentStatus::Draft)->count(),
                'returned' => $own()->where('status', ContentStatus::Returned)->count(),
                'scheduled' => $own()->where('status', ContentStatus::Scheduled)->count(),
                'rows' => $own()
                    ->whereIn('status', [ContentStatus::Returned, ContentStatus::Draft, ContentStatus::Scheduled])
                    ->with('versionable')
                    ->orderByRaw("case status when 'returned' then 0 when 'draft' then 1 else 2 end")
                    ->latest('updated_at')
                    ->limit(self::LIST_LIMIT)
                    ->get()
                    ->map(fn (ContentVersion $version) => $this->versionRow($version))
                    ->values()
                    ->all(),
            ];
        }

        $review = null;

        if ($user->hasPermission(Permission::ReviewContent)) {
            $queue = ContentVersion::query()->where('status', ContentStatus::InReview);
            $oldest = (clone $queue)->whereNotNull('submitted_at')->min('submitted_at');

            $review = [
                'count' => (clone $queue)->count(),
                'oldest_submitted_at' => $oldest ? Carbon::parse($oldest)->toIso8601String() : null,
                'oldest_hours' => $oldest ? (int) Carbon::parse($oldest)->diffInHours(now()) : null,
            ];
        }

        return [
            'mine' => $mine,
            'review' => $review,
            'stale_temples' => Temple::query()
                ->where('status', 'published')
                ->where(fn (Builder $q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<', now()->subDays(90)))
                ->count(),
        ];
    }

    /**
     * Compact row for an editor's own content version.
     *
     * @return array<string, mixed>
     */
    private function versionRow(ContentVersion $version): array
    {
        $subject = $version->versionable;
        $type = $subject ? ContentTypes::keyFor($subject) : null;
        $titleField = $type ? ContentTypes::all()[$type]['title'] : null;

        return [
            'id' => $version->id,
            'type' => $type,
            'type_label' => $type ? ContentTypes::all()[$type]['label'] : 'Content',
            'title' => (string) ($version->data[$titleField] ?? ($titleField ? $subject?->getAttribute($titleField) : null) ?? 'Untitled'),
            'status' => $version->status->value,
            'status_label' => $version->status->label(),
            'review_note' => $version->review_note,
            'scheduled_for' => $version->scheduled_for?->toIso8601String(),
            'updated_at' => $version->updated_at?->toIso8601String(),
            'edit_type' => $type !== null && $type !== 'placement' ? $type : null,
            'edit_id' => $subject?->getKey(),
        ];
    }
}
