<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMode;
use App\Enums\HoldStatus;
use App\Enums\Permission;
use App\Enums\ServiceDomain;
use App\Enums\SlotStatus;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\PresentsBookings;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Bookings\CompleteBookingRequest;
use App\Http\Requests\Admin\Operations\Bookings\ExportBookingsRequest;
use App\Http\Requests\Admin\Operations\Bookings\RecordProviderAcceptanceRequest;
use App\Http\Requests\Admin\Operations\Bookings\RequestRefundRequest;
use App\Http\Requests\Admin\Operations\Bookings\ResendNotificationRequest;
use App\Http\Requests\Admin\Operations\Bookings\RevealIntakeRequest;
use App\Models\Attachment;
use App\Models\AuditEvent;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\City;
use App\Models\NotificationLog;
use App\Models\PaymentAttempt;
use App\Models\PilgrimageTrip;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Bookings\AttachmentService;
use App\Services\Bookings\QuoteService;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Booking queue and detail (AD S03–S04).
 */
class BookingController extends Controller
{
    use PaginatesLists, PresentsBookings, StreamsCsv;

    /**
     * Sort keys accepted by the queue (column headers use `key` / `-key`).
     *
     * @var list<string>
     */
    private const SORTS = ['due', 'newest', 'scheduled', 'submitted', 'updated', 'reference'];

    /**
     * Status groups used by the queue filter.
     *
     * @var array<string, array{label: string, statuses: list<BookingStatus>}>
     */
    private const GROUP_LABELS = [
        'new' => 'New & in review',
        'offers' => 'Offers & payment',
        'upcoming' => 'Confirmed & upcoming',
        'exceptions' => 'Exceptions',
        'closed' => 'Closed',
    ];

    /**
     * Statuses in each queue group.
     *
     * @return array<string, list<BookingStatus>>
     */
    private function groups(): array
    {
        return [
            'new' => [BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification],
            'offers' => [BookingStatus::OfferIssued, BookingStatus::AwaitingPayment],
            'upcoming' => [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested],
            'exceptions' => [BookingStatus::PaidNeedsResolution, BookingStatus::FulfilmentException, BookingStatus::NoShow],
            'closed' => [BookingStatus::Completed, BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Withdrawn, BookingStatus::Expired],
        ];
    }

    /**
     * Booking queue with shareable filters.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $this->queueFilters($request);

        $bookings = $this->sortedQuery($this->filteredQuery($filters, $user), $filters)
            ->with(['user', 'service', 'city', 'assignedProvider', 'requestedProvider', 'operator', 'acceptedQuote', 'quotes' => fn ($q) => $q->where('status', 'issued')])
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (Booking $booking) => $this->bookingRow($booking, $user));

        return Inertia::render('admin/bookings/Index', [
            'bookings' => $bookings,
            'filters' => $filters,
            'queueEmpty' => ! Booking::query()->submitted()->exists(),
            'canExport' => $user->hasPermission(Permission::ManageBookings),
            'quickViews' => $this->quickViewCounts($user),
            'options' => [
                'domains' => collect(ServiceDomain::cases())->map(fn (ServiceDomain $d) => ['value' => $d->value, 'label' => $d->label()])->all(),
                'cities' => City::query()->orderBy('sort')->orderBy('name')->get(['id', 'name'])->map(fn (City $c) => ['value' => (string) $c->id, 'label' => $c->name])->all(),
                'groups' => collect(self::GROUP_LABELS)->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values()->all(),
                'statuses' => collect(BookingStatus::cases())->reject(fn (BookingStatus $s) => $s === BookingStatus::Draft)
                    ->map(fn (BookingStatus $s) => ['value' => $s->value, 'label' => $s->label()])->values()->all(),
                'assignees' => [
                    ['value' => 'me', 'label' => 'Assigned to me'],
                    ['value' => 'unassigned', 'label' => 'Unassigned'],
                    ...collect($this->operators())->map(fn (array $operator) => ['value' => (string) $operator['value'], 'label' => $operator['label']])->all(),
                ],
                'sorts' => [
                    ['value' => 'due', 'label' => 'Due soonest'],
                    ['value' => 'newest', 'label' => 'Newest first'],
                    ['value' => 'scheduled', 'label' => 'Scheduled / preferred date'],
                ],
            ],
        ]);
    }

    /**
     * Streamed CSV of the filtered queue for operations reporting. Purpose is audited and the
     * file holds no devotee names, emails, phone numbers or intake answers.
     */
    public function export(ExportBookingsRequest $request): StreamedResponse
    {
        $user = $request->user();
        $filters = $this->queueFilters($request);
        $query = $this->sortedQuery($this->filteredQuery($filters, $user), $filters);

        AuditEvent::record('bookings.exported', null, $request->validated('purpose'), [
            'filters' => array_filter($filters),
            'rows' => (clone $query)->count(),
        ], $user);

        return $this->streamCsv('bookings-'.now()->format('Ymd-His').'.csv', [
            'reference', 'domain', 'service', 'status', 'city', 'mode', 'provider', 'assignee',
            'preferred_date', 'scheduled_start_ist', 'submitted_at_ist', 'updated_at_ist',
        ], function (callable $write) use ($query): void {
            $ist = fn (?CarbonInterface $at): ?string => $at?->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i');

            $query->with(['service:id,title', 'city:id,name', 'assignedProvider:id,name', 'requestedProvider:id,name', 'operator:id,name'])
                ->chunk(500, function ($bookings) use ($write, $ist): void {
                    foreach ($bookings as $booking) {
                        $write([
                            $booking->reference,
                            $booking->domain->label(),
                            $booking->service?->title,
                            $booking->status->label(),
                            $booking->city?->name,
                            $booking->mode,
                            ($booking->assignedProvider ?? $booking->requestedProvider)?->name,
                            $booking->operator?->name,
                            $booking->preferred_date?->toDateString(),
                            $ist($booking->scheduled_start),
                            $ist($booking->submitted_at),
                            $ist($booking->updated_at),
                        ]);
                    }
                });
        });
    }

    /**
     * Validated, shareable queue filters from the query string.
     *
     * @return array<string, string>
     */
    private function queueFilters(Request $request): array
    {
        return [
            'domain' => in_array($request->query('domain'), array_column(ServiceDomain::cases(), 'value'), true) ? (string) $request->query('domain') : '',
            'city' => is_string($request->query('city')) && ctype_digit($request->query('city')) ? $request->query('city') : '',
            'group' => array_key_exists((string) $request->query('group'), $this->groups()) ? (string) $request->query('group') : '',
            'status' => BookingStatus::tryFrom((string) $request->query('status')) && $request->query('status') !== 'draft' ? (string) $request->query('status') : '',
            'due' => in_array($request->query('due'), ['overdue', 'today', '48h'], true) ? (string) $request->query('due') : '',
            'assignee' => $this->assigneeFilter((string) $request->query('assignee')),
            'sort' => $this->sortValue($request, self::SORTS),
            'date_from' => $this->dateFilter($request->query('date_from')),
            'date_to' => $this->dateFilter($request->query('date_to')),
            'q' => Str::limit(trim((string) $request->query('q')), 80, ''),
        ];
    }

    /**
     * Order the queue by the chosen sort, or by the default for the status group.
     *
     * @param  Builder<Booking>  $query
     * @param  array<string, string>  $filters
     * @return Builder<Booking>
     */
    private function sortedQuery(Builder $query, array $filters): Builder
    {
        $direction = str_starts_with($filters['sort'], '-') ? 'desc' : 'asc';

        match (ltrim($filters['sort'], '-') !== '' ? ltrim($filters['sort'], '-') : $filters['group']) {
            'due' => $query->orderByRaw($this->dueOrderSql($direction))->orderBy('submitted_at', $direction),
            'newest' => $query->orderByDesc('submitted_at'),
            'submitted' => $query->orderBy('submitted_at', $direction),
            'updated' => $query->orderBy('updated_at', $direction),
            'reference' => $query->orderBy('reference', $direction),
            'scheduled' => $query->orderByRaw('scheduled_start is null')->orderBy('scheduled_start', $direction)->orderBy('preferred_date', $direction),
            'new' => $query->orderBy('submitted_at'),
            'upcoming' => $query->orderBy('scheduled_start'),
            default => $query->orderByDesc('updated_at'),
        };

        return $query->orderBy('id');
    }

    /**
     * Booking detail with intake, history and the actions available to this viewer.
     */
    public function show(Request $request, Booking $booking, AttachmentService $attachments, QuoteService $quotes): Response
    {
        abort_if($booking->status === BookingStatus::Draft, 404);

        $user = $request->user();
        $canReveal = $user->hasPermission(Permission::ViewSensitiveIntake);
        $reveal = $canReveal ? $this->activeReveal($request, $booking) : null;
        $sensitive = $reveal !== null;

        $booking->load([
            'user', 'service', 'city', 'policy', 'operator', 'requestedProvider.city', 'assignedProvider.city', 'acceptanceRecorder:id,name',
            'quotes.provider.city', 'events.actor', 'payments', 'refunds.requester', 'refunds.approver', 'attachments', 'cases.assignee',
        ]);

        $issuers = User::query()->whereIn('id', $booking->quotes->pluck('issued_by')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('admin/bookings/Show', [
            'booking' => [
                ...$this->bookingRow($booking, $user),
                'service_id' => $booking->service_id,
                'service_slug' => $booking->service?->slug,
                'pricing_type' => $booking->service?->pricing_type->value,
                'service_price' => $booking->service?->price_minor !== null ? Money::format($booking->service->price_minor) : null,
                'service_price_minor' => $booking->service?->price_minor,
                'duration_minutes' => $booking->service?->duration_minutes,
                'delivery_modes' => $booking->service?->delivery_modes ?? [],
                'mode_label' => $booking->mode ? (DeliveryMode::tryFrom($booking->mode)?->label() ?? $booking->mode) : null,
                'postcode' => $booking->postcode,
                'language' => $booking->language,
                'contact_name' => $booking->contact_name,
                'contact_phone' => $booking->contact_phone ? ($sensitive ? $booking->contact_phone : $this->maskPhone($booking->contact_phone)) : null,
                'customer_id' => $booking->user_id,
                'scheduled_end' => $booking->scheduled_end?->toIso8601String(),
                'confirmed_at' => $booking->confirmed_at?->toIso8601String(),
                'completed_at' => $booking->completed_at?->toIso8601String(),
                'cancelled_at' => $booking->cancelled_at?->toIso8601String(),
                'cancellation_reason' => $booking->cancellation_reason,
                'cancelled_by' => $booking->cancelled_by,
                'exception_reason' => $booking->exception_reason,
                'clarification_request' => $booking->clarification_request,
                'meeting_url' => $sensitive ? $booking->meeting_url : null,
                'meeting_set' => filled($booking->meeting_url) || filled($booking->meeting_instructions),
                'meeting_instructions' => $booking->meeting_instructions,
                'policy' => $booking->policy ? ['id' => $booking->policy->id, 'title' => $booking->policy->title, 'version' => $booking->policy->version] : null,
                'participant_consent_at' => $booking->participant_consent_at?->toIso8601String(),
                'refundable_balance_minor' => $booking->refundableBalance(),
                'refundable_balance' => Money::format($booking->refundableBalance()),
                'requested_provider' => $booking->requestedProvider ? $this->providerSummary($booking->requestedProvider) : null,
                'assigned_provider' => $booking->assignedProvider ? $this->providerSummary($booking->assignedProvider) : null,
                'slot_id' => $booking->slot_id,
                'provider_acceptance' => $this->providerAcceptance($booking),
                'provider_acknowledged_at' => $booking->provider_acknowledged_at?->toIso8601String(),
                'completion_evidence' => $this->completionEvidence($booking),
            ],
            'sensitive' => $sensitive,
            'canReveal' => $canReveal && ! $sensitive,
            'reveal' => $reveal,
            'accessPurposes' => collect(RevealIntakeRequest::PURPOSES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'evidenceMethods' => collect(CompleteBookingRequest::EVIDENCE_METHODS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'confirmationChannels' => collect(RecordProviderAcceptanceRequest::CHANNELS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'answers' => $this->intakeAnswers($booking, $sensitive),
            'intake' => $this->intakeRows(Arr::except($booking->intake ?? [], ['answers']), $sensitive),
            'participants' => collect($booking->participants ?? [])->map(fn ($p) => $this->intakeRows(is_array($p) ? $p : [], $sensitive, ['name', 'display_name']))->values()->all(),
            'address' => $sensitive ? $booking->address : null,
            'addressOnFile' => filled($booking->address),
            'attachments' => $booking->attachments->map(fn (Attachment $a) => [
                ...$a->toSummary(),
                'url' => $sensitive ? $attachments->temporaryUrl($a) : null,
            ])->values()->all(),
            'timeline' => $booking->events->sortByDesc('id')->map(fn (BookingEvent $e) => $e->toTimeline(true))->values()->all(),
            'quotes' => $booking->quotes->map(fn (Quote $q) => [
                ...$q->toSummary(),
                'issued_by' => $issuers[$q->issued_by] ?? null,
                'accepted_at' => $q->accepted_at?->toIso8601String(),
                'created_at' => $q->created_at?->toIso8601String(),
                'is_accepted_quote' => $q->id === $booking->accepted_quote_id,
            ])->values()->all(),
            'payments' => $booking->payments->map(fn (PaymentAttempt $p) => $p->toSummary())->values()->all(),
            'refunds' => $booking->refunds->map(fn (Refund $r) => [
                ...$r->toSummary(),
                'requested_by' => $r->requester?->name,
                'approved_by' => $r->approver?->name,
            ])->values()->all(),
            'cases' => $booking->cases->sortByDesc('created_at')->map(fn (SupportCase $c) => [
                'id' => $c->id,
                'reference' => $c->reference,
                'subject' => $c->subject,
                'category' => $c->category->label(),
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'priority' => $c->priority,
                'assignee' => $c->assignee?->name,
                'due_at' => $c->due_at?->toIso8601String(),
                'created_at' => $c->created_at?->toIso8601String(),
            ])->values()->all(),
            'notifications' => NotificationLog::query()->where('booking_id', $booking->id)->latest('id')->limit(50)->get()
                ->map(fn (NotificationLog $log) => [
                    'id' => $log->id,
                    'template' => $log->template,
                    'template_version' => $log->template_version,
                    'channel' => $log->channel,
                    'destination' => $log->destination,
                    'status' => $log->status,
                    'attempts' => $log->attempts,
                    'last_error' => $log->last_error,
                    'sent_at' => $log->sent_at?->toIso8601String(),
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->values()->all(),
            'actions' => $this->availableActions($booking, $user),
            'offerOptions' => fn () => $user->hasPermission(Permission::ManageBookings) ? $this->offerOptions($booking, $quotes) : null,
            'operators' => fn () => $user->hasPermission(Permission::ManageBookings) ? $this->operators() : [],
            'refundReasons' => collect(RequestRefundRequest::REASONS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'notificationTemplates' => collect(ResendNotificationRequest::TEMPLATES)->map(fn (string $t) => ['value' => $t, 'label' => Str::headline($t)])->values()->all(),
            'linkedTrip' => $this->linkedTrip($booking, $user),
            'links' => [
                'payments' => $user->hasPermission(Permission::ViewPayments),
                'refunds' => $user->hasPermission(Permission::ViewPayments) || $user->hasPermission(Permission::RequestRefunds),
                'support' => $user->hasPermission(Permission::ManageSupport),
                'users' => $user->hasPermission(Permission::ViewUsers),
            ],
            'conflict' => $request->session()->get('error_code') === 'VERSION_CONFLICT',
        ]);
    }

    /**
     * The pilgrimage trip a pooja belongs to (or the pooja a trip includes), so staff assigning a
     * priest see the group, temple and day without leaving the booking.
     *
     * @return array{role: string, id: string, reference: string, status_label: string, tone: string, package: string|null, temple: string|null, departure: string|null, group: string, href: string}|null
     */
    private function linkedTrip(Booking $booking, User $user): ?array
    {
        $trip = PilgrimageTrip::query()
            ->with(['booking', 'poojaBooking', 'package', 'departure', 'poojaTemple'])
            ->where('booking_id', $booking->id)
            ->orWhere('pooja_booking_id', $booking->id)
            ->first();

        if ($trip === null || $trip->pooja_booking_id === null) {
            return null;
        }

        $isPooja = $trip->pooja_booking_id === $booking->id;
        $other = $isPooja ? $trip->booking : $trip->poojaBooking;

        if ($other === null) {
            return null;
        }

        return [
            'role' => $isPooja ? 'pooja' : 'trip',
            'id' => $other->id,
            'reference' => $other->reference,
            'status_label' => $other->status->label(),
            'tone' => $other->status->tone(),
            'package' => $trip->package?->title,
            'temple' => $trip->poojaTemple?->name,
            'departure' => $trip->departure?->starts_on?->toDateString(),
            'group' => trim($trip->adults.' adult'.($trip->adults === 1 ? '' : 's').($trip->children > 0 ? ', '.$trip->children.' child'.($trip->children === 1 ? '' : 'ren') : '')),
            'href' => $isPooja && $user->hasPermission(Permission::ManageTrips) ? '/admin/trips/'.$other->id : '/admin/bookings/'.$other->id,
        ];
    }

    /**
     * Apply queue filters.
     *
     * @param  array{domain: string, city: string, group: string, status: string, due: string, assignee: string, sort: string, date_from: string, date_to: string, q: string}  $filters
     * @return Builder<Booking>
     */
    private function filteredQuery(array $filters, User $user): Builder
    {
        $query = Booking::query()->submitted();

        if ($filters['domain'] !== '') {
            $query->where('domain', $filters['domain']);
        }

        if ($filters['city'] !== '') {
            $query->where('city_id', (int) $filters['city']);
        }

        if ($filters['group'] !== '') {
            $query->whereIn('status', $this->groups()[$filters['group']]);
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['assignee'] === 'me') {
            $query->where('operator_id', $user->id);
        } elseif ($filters['assignee'] === 'unassigned') {
            $query->whereNull('operator_id');
        } elseif ($filters['assignee'] !== '') {
            $query->where('operator_id', (int) $filters['assignee']);
        }

        if ($filters['date_from'] !== '' || $filters['date_to'] !== '') {
            $this->applyDateRange($query, $filters['date_from'], $filters['date_to']);
        }

        if ($filters['q'] !== '') {
            $term = $filters['q'];

            if (str_contains($term, '@')) {
                $query->whereHas('user', fn (Builder $q) => $q->where('email', Str::lower($term)));
            } else {
                $query->where('reference', 'like', '%'.Str::upper($term).'%');
            }
        }

        if ($filters['due'] !== '') {
            $now = now();
            [$from, $to] = match ($filters['due']) {
                'overdue' => [null, $now],
                'today' => [$now->copy()->setTimezone('Asia/Kolkata')->startOfDay()->utc(), $now->copy()->setTimezone('Asia/Kolkata')->endOfDay()->utc()],
                default => [null, $now->copy()->addHours(48)],
            };

            $this->applyDueWindow($query, $from, $to);
        }

        return $query;
    }

    /**
     * Assignee filter: "me", "unassigned" or a staff user id.
     */
    private function assigneeFilter(string $value): string
    {
        if (in_array($value, ['me', 'unassigned'], true)) {
            return $value;
        }

        return ctype_digit($value) && User::query()->whereKey((int) $value)->where('is_staff', true)->exists() ? $value : '';
    }

    /**
     * A Y-m-d date from the query string, or empty.
     */
    private function dateFilter(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : '';
    }

    /**
     * Bookings whose scheduled date (IST) — or preferred date when not yet scheduled — falls in the range.
     *
     * @param  Builder<Booking>  $query
     */
    private function applyDateRange(Builder $query, string $from, string $to): void
    {
        $start = $from !== '' ? Carbon::parse($from, 'Asia/Kolkata')->startOfDay() : null;
        $end = $to !== '' ? Carbon::parse($to, 'Asia/Kolkata')->endOfDay() : null;

        $query->where(function (Builder $w) use ($from, $to, $start, $end): void {
            $w->where(function (Builder $q) use ($start, $end): void {
                $q->whereNotNull('scheduled_start');

                if ($start !== null) {
                    $q->where('scheduled_start', '>=', $start->copy()->utc());
                }

                if ($end !== null) {
                    $q->where('scheduled_start', '<=', $end->copy()->utc());
                }
            })->orWhere(function (Builder $q) use ($from, $to): void {
                $q->whereNull('scheduled_start')->whereNotNull('preferred_date');

                if ($from !== '') {
                    $q->whereDate('preferred_date', '>=', $from);
                }

                if ($to !== '') {
                    $q->whereDate('preferred_date', '<=', $to);
                }
            });
        });
    }

    /**
     * SQL ordering bookings by when the next operator action is due (approximation of bookingDueAt).
     */
    private function dueOrderSql(string $direction = 'asc'): string
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        return "case
            when status in ('submitted', 'under_review') then submitted_at
            when status in ('confirmed', 'in_progress', 'reschedule_requested', 'cancellation_requested') then scheduled_start
            when status in ('offer_issued', 'awaiting_payment') then (select min(expires_at) from quotes where quotes.booking_id = bookings.id and quotes.status in ('issued', 'accepted'))
            else null end is null, case
            when status in ('submitted', 'under_review') then submitted_at
            when status in ('confirmed', 'in_progress', 'reschedule_requested', 'cancellation_requested') then scheduled_start
            when status in ('offer_issued', 'awaiting_payment') then (select min(expires_at) from quotes where quotes.booking_id = bookings.id and quotes.status in ('issued', 'accepted'))
            else null end {$direction}";
    }

    /**
     * Restrict to bookings whose next action falls in a window (see PresentsBookings::bookingDueAt).
     *
     * @param  Builder<Booking>  $query
     */
    private function applyDueWindow(Builder $query, ?CarbonInterface $from, CarbonInterface $to): void
    {
        $range = function (Builder $q, string $column, ?CarbonInterface $start, CarbonInterface $end): void {
            $q->whereNotNull($column)->where($column, '<=', $end);

            if ($start !== null) {
                $q->where($column, '>=', $start);
            }
        };

        $query->where(function (Builder $w) use ($from, $to, $range): void {
            $w->where(function (Builder $q) use ($from, $to, $range): void {
                $q->whereIn('status', [BookingStatus::Submitted, BookingStatus::UnderReview]);
                $range($q, 'submitted_at', $from?->copy()->subHours(24), $to->copy()->subHours(24));
            })->orWhere(function (Builder $q) use ($from, $to, $range): void {
                $q->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested]);
                $range($q, 'scheduled_start', $from, $to);
            })->orWhere(function (Builder $q) use ($from, $to, $range): void {
                $q->whereIn('status', [BookingStatus::OfferIssued, BookingStatus::AwaitingPayment])
                    ->whereHas('quotes', function (Builder $quote) use ($from, $to, $range): void {
                        $quote->whereIn('status', ['issued', 'accepted']);
                        $range($quote, 'expires_at', $from, $to);
                    });
            });
        });
    }

    /**
     * Counts for the saved quick views.
     *
     * @return array<string, int>
     */
    private function quickViewCounts(User $user): array
    {
        $base = fn () => Booking::query()->submitted();

        return [
            'mine' => $base()->where('operator_id', $user->id)->whereNotIn('status', $this->groups()['closed'])->count(),
            'unassigned' => $base()->whereNull('operator_id')->whereIn('status', $this->groups()['new'])->count(),
            'due48' => tap($base(), fn (Builder $q) => $this->applyDueWindow($q, null, now()->addHours(48)))->count(),
            'exceptions' => $base()->whereIn('status', $this->groups()['exceptions'])->count(),
            'payment' => $base()->where('status', BookingStatus::AwaitingPayment)->count(),
        ];
    }

    /**
     * What the viewer may do now. The server re-checks every action.
     *
     * @return array<string, bool>
     */
    private function availableActions(Booking $booking, User $user): array
    {
        $manage = $user->hasPermission(Permission::ManageBookings);
        $status = $booking->status;
        $in = fn (BookingStatus ...$states): bool => in_array($status, $states, true);
        $remoteMode = in_array($booking->mode, [DeliveryMode::Online->value, DeliveryMode::Phone->value], true);

        return [
            'assign' => $manage && ! $status->isTerminal(),
            'start_review' => $manage && $in(BookingStatus::Submitted),
            'clarify' => $manage && $in(BookingStatus::Submitted, BookingStatus::UnderReview),
            'offer' => $manage && $in(BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification, BookingStatus::OfferIssued),
            'reject' => $manage && $in(BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification, BookingStatus::OfferIssued),
            'meeting' => $manage && $remoteMode && $in(BookingStatus::Confirmed, BookingStatus::InProgress),
            'provider_acceptance' => $manage && $in(BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification, BookingStatus::OfferIssued),
            'provider_acknowledgement' => $manage && $booking->assigned_provider_id !== null && $booking->provider_acknowledged_at === null
                && $in(BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested),
            'start' => $manage && $in(BookingStatus::Confirmed),
            'complete' => $manage && $in(BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::FulfilmentException)
                && $booking->scheduled_start !== null && $booking->scheduled_start->isPast(),
            'no_show' => $manage && $in(BookingStatus::Confirmed, BookingStatus::InProgress),
            'provider_cancel' => $manage && $in(BookingStatus::Confirmed, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested, BookingStatus::FulfilmentException),
            'reschedule' => $manage && $in(BookingStatus::RescheduleRequested) && $booking->accepted_quote_id !== null && $booking->domain !== ServiceDomain::Pilgrimage,
            'resolve' => $manage && $in(BookingStatus::PaidNeedsResolution),
            'refund' => $user->hasPermission(Permission::RequestRefunds) && $booking->refundableBalance() > 0,
            'note' => $user->hasPermission(Permission::ViewBookings),
            'resend' => $manage,
        ];
    }

    /**
     * Providers linked to the service who can take new assignments, with their open slots.
     *
     * @return array{providers: list<array<string, mixed>>, service_price_minor: int|null, fee_defaults: array{platform_fee_minor: int, materials_minor: int, tax_percent: float}}
     */
    private function offerOptions(Booking $booking, QuoteService $quotes): array
    {
        $servesCity = fn (Provider $provider): bool => $booking->city_id !== null
            && ($provider->city_id === $booking->city_id || in_array($booking->city_id, array_map('intval', $provider->service_city_ids ?? []), true));

        // The requested provider first, then those who serve the booking's city.
        $providers = $booking->service->providers()->bookable()->with('city')->orderBy('name')->get()
            ->sortBy(fn (Provider $provider) => [$provider->id === $booking->requested_provider_id ? 0 : 1, $servesCity($provider) ? 0 : 1])
            ->values();

        $slots = AvailabilitySlot::query()
            ->whereIn('provider_id', $providers->pluck('id'))
            ->where('starts_at', '>', now())
            ->where('starts_at', '<', now()->addDays(45))
            ->orderBy('starts_at')
            ->withCount(['holds as used_count' => fn (Builder $q) => $q->where(fn (Builder $h) => $h->where('status', HoldStatus::Committed)
                ->orWhere(fn (Builder $a) => $a->where('status', HoldStatus::Active)->where('expires_at', '>', now())))])
            ->get()
            ->groupBy('provider_id');

        return [
            'service_price_minor' => $booking->service->price_minor,
            'fee_defaults' => $quotes->defaultsFor($booking->service),
            'providers' => $providers->map(fn (Provider $provider) => [
                'id' => $provider->id,
                'name' => $provider->name,
                'type_label' => $provider->type->label(),
                'city' => $provider->city?->name,
                'languages' => $provider->languages ?? [],
                'delivery_modes' => $provider->delivery_modes ?? [],
                'timezone' => $provider->timezone,
                'price_minor' => $provider->pivot?->price_minor,
                'requested' => $provider->id === $booking->requested_provider_id,
                'serves_city' => $servesCity($provider),
                'slots' => ($slots[$provider->id] ?? collect())->take(80)->map(fn (AvailabilitySlot $slot) => [
                    'id' => $slot->id,
                    'starts_at' => $slot->starts_at->toIso8601String(),
                    'ends_at' => $slot->ends_at->toIso8601String(),
                    'timezone' => $slot->timezone,
                    'mode' => $slot->mode,
                    'capacity' => $slot->capacity,
                    'used' => (int) $slot->used_count,
                    'blocked' => $slot->status === SlotStatus::Blocked,
                    'available' => $slot->status === SlotStatus::Open && (int) $slot->used_count < $slot->capacity,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * Staff who can be assigned bookings.
     *
     * @return list<array{value: int, label: string}>
     */
    private function operators(): array
    {
        return User::query()->where('is_staff', true)->where('status', 'active')->orderBy('name')->get()
            ->filter(fn (User $u) => $u->hasPermission(Permission::ManageBookings))
            ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])
            ->values()->all();
    }

    /**
     * Provider projection for operations (no private contact or evidence fields).
     *
     * @return array{id: int, name: string, type_label: string, city: string|null, bookable: bool, verification: string}
     */
    private function providerSummary(Provider $provider): array
    {
        return [
            'id' => $provider->id,
            'name' => $provider->name,
            'type_label' => $provider->type->label(),
            'city' => $provider->city?->name,
            'bookable' => $provider->isBookable(),
            'verification' => $provider->verification_status->label(),
        ];
    }

    /**
     * Turn intake key/values into display rows, masking values for viewers without bookings.sensitive.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $visibleKeys  Keys shown even when masked (e.g. participant display names).
     * @return list<array{key: string, label: string, value: string|null, masked: bool}>
     */
    private function intakeRows(array $data, bool $sensitive, array $visibleKeys = []): array
    {
        return collect($data)->map(function ($value, $key) use ($sensitive, $visibleKeys) {
            $display = match (true) {
                is_bool($value) => $value ? 'Yes' : 'No',
                is_array($value) => implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $value)),
                $value === null || $value === '' => null,
                default => (string) $value,
            };
            $masked = ! $sensitive && ! in_array($key, $visibleKeys, true) && $display !== null;

            return [
                'key' => (string) $key,
                'label' => Str::headline((string) $key),
                'value' => $masked ? '••••••' : $display,
                'masked' => $masked,
            ];
        })->values()->all();
    }

    /**
     * The unexpired intake reveal for this booking, if the viewer stated a purpose.
     *
     * @return array{purpose: string, label: string, expires_at: string}|null
     */
    private function activeReveal(Request $request, Booking $booking): ?array
    {
        $grant = $request->session()->get(BookingActionController::revealKey($booking));

        if (! is_array($grant) || (int) ($grant['expires_at'] ?? 0) <= now()->getTimestamp()) {
            return null;
        }

        return [
            'purpose' => (string) $grant['purpose'],
            'label' => (string) $grant['label'],
            'expires_at' => Carbon::createFromTimestamp((int) $grant['expires_at'])->toIso8601String(),
        ];
    }

    /**
     * Who recorded the provider's acceptance and for which provider.
     *
     * @return array{at: string, recorded_by: string|null, provider_id: int|null, provider: string|null, channel: string|null}|null
     */
    private function providerAcceptance(Booking $booking): ?array
    {
        if ($booking->provider_accepted_at === null) {
            return null;
        }

        $event = $booking->events->where('type', 'provider_accepted')->sortByDesc('id')->first();
        $providerId = isset($event?->meta['provider_id']) ? (int) $event->meta['provider_id'] : null;

        return [
            'at' => $booking->provider_accepted_at->toIso8601String(),
            'recorded_by' => $booking->acceptanceRecorder?->name,
            'provider_id' => $providerId,
            'provider' => $providerId ? Provider::query()->whereKey($providerId)->value('name') : null,
            'channel' => $event?->meta['channel'] ?? null,
        ];
    }

    /**
     * Completion evidence with readable labels.
     *
     * @return array{method: string, method_label: string, note: string|null, recorded_by: string|null, recorded_at: string|null}|null
     */
    private function completionEvidence(Booking $booking): ?array
    {
        $evidence = $booking->completion_evidence;

        if (! is_array($evidence) || ! isset($evidence['method'])) {
            return null;
        }

        return [
            'method' => (string) $evidence['method'],
            'method_label' => CompleteBookingRequest::EVIDENCE_METHODS[$evidence['method']] ?? Str::headline((string) $evidence['method']),
            'note' => $evidence['note'] ?? null,
            'recorded_by' => isset($evidence['recorded_by']) ? User::query()->whereKey($evidence['recorded_by'])->value('name') : null,
            'recorded_at' => $evidence['recorded_at'] ?? null,
        ];
    }

    /**
     * Answers to the service's own intake questions, labelled from the service definition.
     *
     * @return list<array{key: string, label: string, value: string|null, masked: bool}>
     */
    private function intakeAnswers(Booking $booking, bool $sensitive): array
    {
        $answers = $booking->intake['answers'] ?? [];

        if (! is_array($answers) || $answers === []) {
            return [];
        }

        $labels = collect($booking->service?->intake_questions ?? [])->pluck('label', 'key');

        return collect($this->intakeRows($answers, $sensitive))
            ->map(fn (array $row) => [...$row, 'label' => (string) ($labels[$row['key']] ?? $row['label'])])
            ->values()
            ->all();
    }

    /**
     * Keep the last two digits of a phone number.
     */
    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        return '•••• ••'.substr($digits, -2);
    }
}
