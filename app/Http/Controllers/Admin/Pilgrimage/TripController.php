<?php

namespace App\Http\Controllers\Admin\Pilgrimage;

use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Enums\ProviderType;
use App\Enums\QuoteStatus;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pilgrimage\TripOfferRequest;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\PilgrimageTrip;
use App\Models\Provider;
use App\Models\User;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Notifications\Notifier;
use App\Services\Pilgrimage\TripOffers;
use App\Services\Pilgrimage\TripPresenter;
use App\Services\Pilgrimage\TripReschedules;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trips queue (permission pilgrimage.trips): pilgrimage bookings with their linked poojas,
 * staff assignment, exact offers from departure fares and rejection. Everything else
 * (payments, refunds, cancellations) stays on the shared booking page.
 */
class TripController extends Controller
{
    use FlashesToasts, PaginatesLists;

    /** Queue groups. */
    private const GROUPS = [
        'new' => 'Needs an offer',
        'offered' => 'Offer with devotee',
        'confirmed' => 'Confirmed',
        'closed' => 'Closed',
    ];

    /**
     * Create a new controller instance.
     */
    public function __construct(private TripPresenter $presenter, private BookingWorkflow $workflow) {}

    /**
     * Queue with shareable filters, sorting and rows per page. Unknown filter values are
     * dropped rather than rejected so shared links keep working.
     */
    public function index(Request $request): Response
    {
        $string = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $month = $string('month');

        $filters = [
            'group' => array_key_exists($string('group'), self::GROUPS) ? $string('group') : '',
            'operator' => ctype_digit($string('operator')) ? $string('operator') : '',
            'package' => ctype_digit($string('package')) ? $string('package') : '',
            'month' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : '',
            'assignee' => in_array($string('assignee'), ['me', 'unassigned'], true) ? $string('assignee') : '',
            'sort' => $this->sortValue($request, ['departure', 'submitted', 'reference']),
            'q' => mb_substr($string('q'), 0, 40),
        ];
        $userId = $request->user()->id;

        $query = PilgrimageTrip::query()
            ->with(['booking.user', 'booking.operator', 'package', 'departure.departureCity', 'operator', 'poojaBooking'])
            ->whereHas('booking', fn (Builder $q) => $this->applyGroup($q->where('status', '!=', BookingStatus::Draft), $filters['group'] ?: null))
            ->when($filters['operator'], fn (Builder $q, string $id) => $q->where('operator_provider_id', (int) $id))
            ->when($filters['package'], fn (Builder $q, string $id) => $q->where('pilgrimage_package_id', (int) $id))
            ->when($filters['month'], function (Builder $q, string $month): void {
                $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
                $q->whereHas('departure', fn (Builder $d) => $d->whereBetween('starts_on', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]));
            })
            ->when($filters['assignee'] === 'me', fn (Builder $q) => $q->whereHas('booking', fn (Builder $b) => $b->where('operator_id', $userId)))
            ->when($filters['assignee'] === 'unassigned', fn (Builder $q) => $q->whereHas('booking', fn (Builder $b) => $b->whereNull('operator_id')))
            ->when($filters['q'], fn (Builder $q, string $term) => $q->whereHas('booking', fn (Builder $b) => $b->where('reference', 'like', '%'.strtoupper($term).'%')));

        $this->applySort($query, $filters['sort'], [
            'departure' => fn (Builder $q, string $direction) => $q->orderBy(
                PilgrimageDeparture::query()->select('starts_on')->whereColumn('pilgrimage_departures.id', 'pilgrimage_trips.pilgrimage_departure_id'),
                $direction,
            ),
            'submitted' => fn (Builder $q, string $direction) => $q->orderBy(
                Booking::query()->select('submitted_at')->whereColumn('bookings.id', 'pilgrimage_trips.booking_id'),
                $direction,
            ),
            'reference' => fn (Builder $q, string $direction) => $q->orderBy(
                Booking::query()->select('reference')->whereColumn('bookings.id', 'pilgrimage_trips.booking_id'),
                $direction,
            ),
        ]);

        $trips = $query->latest('pilgrimage_trips.id')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (PilgrimageTrip $trip) => $this->presenter->adminRow($trip));

        $active = fn (Builder $q) => $q->where('status', '!=', BookingStatus::Draft)
            ->whereNotIn('status', array_filter(BookingStatus::cases(), fn (BookingStatus $s) => $s->isTerminal()));

        return Inertia::render('admin/pilgrimages/Trips', [
            'trips' => $trips,
            'filters' => $filters,
            'options' => [
                'groups' => collect(self::GROUPS)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
                'operators' => Provider::query()->where('type', ProviderType::TourOperator)->orderBy('name')->get(['id', 'name'])->map(fn (Provider $p) => ['value' => (string) $p->id, 'label' => $p->name])->values(),
                'packages' => PilgrimagePackage::query()->orderBy('title')->get(['id', 'title'])->map(fn (PilgrimagePackage $p) => ['value' => (string) $p->id, 'label' => $p->title])->values(),
            ],
            'counts' => [
                ...collect(array_keys(self::GROUPS))->mapWithKeys(fn (string $group) => [
                    $group => PilgrimageTrip::query()->whereHas('booking', fn (Builder $q) => $this->applyGroup($q, $group))->count(),
                ])->all(),
                'mine' => PilgrimageTrip::query()->whereHas('booking', fn (Builder $q) => $active($q)->where('operator_id', $userId))->count(),
                'unassigned' => PilgrimageTrip::query()->whereHas('booking', fn (Builder $q) => $active($q)->whereNull('operator_id'))->count(),
            ],
            'canManageBookings' => $request->user()->hasPermission(Permission::ManageBookings),
        ]);
    }

    /**
     * One trip with its linked pooja and quick actions.
     */
    public function show(Request $request, Booking $booking): Response
    {
        $trip = $this->trip($booking);

        return Inertia::render('admin/pilgrimages/TripShow', [
            'trip' => $this->presenter->adminDetail($trip),
            'staff' => User::query()->where('is_staff', true)->where('status', 'active')->orderBy('name')->get()
                ->filter(fn (User $user) => $user->hasPermission(Permission::ManageTrips))
                ->map(fn (User $user) => ['value' => (string) $user->id, 'label' => $user->name])->values()->all(),
            'canViewBooking' => $request->user()->hasPermission(Permission::ViewBookings),
        ]);
    }

    /**
     * Assign a staff member to coordinate the trip.
     */
    public function assign(Request $request, Booking $booking): RedirectResponse
    {
        $this->trip($booking);
        $staffId = (int) $request->validate(['staff_id' => ['required', 'integer']])['staff_id'];
        $staff = User::query()->where('is_staff', true)->findOrFail($staffId);
        abort_unless($staff->hasPermission(Permission::ManageTrips), 422);

        $booking->forceFill(['operator_id' => $staff->id, 'version' => $booking->version + 1])->save();
        $this->workflow->note($booking, $request->user(), "Trip assigned to {$staff->name}.");
        AuditEvent::record('booking.assigned', $booking, null, ['operator_id' => $staff->id, 'queue' => 'trips'], $request->user());

        return $this->backWithToast("Assigned to {$staff->name}.");
    }

    /**
     * Start reviewing a new trip request.
     */
    public function review(Request $request, Booking $booking): RedirectResponse
    {
        $this->trip($booking);
        $this->workflow->transition($booking, BookingStatus::UnderReview, $request->user(), __('Our team started reviewing your trip request.'), [
            'operator_id' => $booking->operator_id ?? $request->user()->id,
        ]);

        return $this->backWithToast('Review started.');
    }

    /**
     * Send the exact trip offer.
     */
    public function offer(TripOfferRequest $request, Booking $booking, TripOffers $offers): RedirectResponse
    {
        $this->trip($booking);
        $quote = $offers->issue($booking, $request->offer(), $request->user());

        if ($booking->refresh()->operator_id === null) {
            $booking->forceFill(['operator_id' => $request->user()->id])->save();
        }

        return $this->backWithToast("Offer v{$quote->version} for ".Money::format($quote->total_minor).' sent to the devotee.');
    }

    /**
     * Decline the trip request with a reason the devotee sees.
     */
    public function reject(Request $request, Booking $booking, Notifier $notifier): RedirectResponse
    {
        $this->trip($booking);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'alternatives' => ['nullable', 'string', 'max:2000'],
        ]);

        $message = trim(__('We could not arrange this trip: :reason', ['reason' => $data['reason']])
            .(filled($data['alternatives'] ?? null) ? ' '.__('Alternatives: :alternatives', ['alternatives' => $data['alternatives']]) : '')
            .' '.__('You have not been charged.'));

        DB::transaction(function () use ($request, $booking, $message): void {
            $this->workflow->transition($booking, BookingStatus::Rejected, $request->user(), $message);
            $booking->quotes()->where('status', QuoteStatus::Issued)->update(['status' => QuoteStatus::Superseded]);
        });

        $notifier->bookingNotice($booking, 'request_rejected');

        return $this->backWithToast('Trip request closed and the devotee was notified.');
    }

    /**
     * Propose another departure of the same package for a pending reschedule request.
     */
    public function reschedule(Request $request, Booking $booking, TripReschedules $reschedules): RedirectResponse
    {
        $this->trip($booking);
        $data = $request->validate([
            'departure_id' => ['required', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $reschedules->propose($booking, $request->user(), (int) $data['departure_id'], $data['notes'] ?? null);

        return $this->backWithToast('New departure proposed. The current seats stay reserved until the devotee accepts.');
    }

    /**
     * The trip behind a booking (404 for non-trip bookings).
     */
    private function trip(Booking $booking): PilgrimageTrip
    {
        return PilgrimageTrip::query()
            ->with(['booking.user', 'booking.operator', 'package', 'departure.departureCity', 'departure.package', 'operator', 'poojaBooking.service', 'poojaBooking.assignedProvider', 'poojaBooking.requestedProvider', 'poojaTemple'])
            ->where('booking_id', $booking->id)
            ->firstOrFail();
    }

    /**
     * Narrow a booking query to a queue group.
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    private function applyGroup(Builder $query, ?string $group): Builder
    {
        return match ($group) {
            'new' => $query->whereIn('status', [BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification]),
            'offered' => $query->whereIn('status', [BookingStatus::OfferIssued, BookingStatus::AwaitingPayment]),
            'confirmed' => $query->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested, BookingStatus::PaidNeedsResolution]),
            'closed' => $query->whereIn('status', array_filter(BookingStatus::cases(), fn (BookingStatus $s) => $s->isTerminal())),
            default => $query,
        };
    }
}
