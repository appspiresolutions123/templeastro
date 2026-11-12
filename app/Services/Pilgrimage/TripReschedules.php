<?php

namespace App\Services\Pilgrimage;

use App\Enums\BookingStatus;
use App\Enums\ServiceDomain;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimageTrip;
use App\Models\Quote;
use App\Models\User;
use App\Services\Bookings\RescheduleService;
use Illuminate\Support\Facades\DB;

/**
 * Trip reschedules move the party to another departure of the same package at the accepted price.
 * The devotee asks for a departure, the Temple Astro team proposes one (an expiring quote through
 * RescheduleService), and accepting it moves the seats atomically (TripSeats::moveForReschedule).
 */
class TripReschedules
{
    /**
     * Create a new service instance.
     */
    public function __construct(private RescheduleService $reschedules, private TripSeats $seats) {}

    /**
     * The trip behind a pilgrimage booking, if any.
     */
    public function tripFor(Booking $booking): ?PilgrimageTrip
    {
        if ($booking->domain !== ServiceDomain::Pilgrimage) {
            return null;
        }

        return PilgrimageTrip::query()->with(['departure.departureCity', 'requestedDeparture.departureCity', 'proposedDeparture.departureCity'])->where('booking_id', $booking->id)->first();
    }

    /**
     * Other open, future departures of the same package, flagged when they fit the party.
     *
     * @return list<array<string, mixed>>
     */
    public function choices(PilgrimageTrip $trip): array
    {
        return PilgrimageDeparture::query()
            ->with(['departureCity', 'package'])
            ->where('pilgrimage_package_id', $trip->pilgrimage_package_id)
            ->whereKeyNot($trip->pilgrimage_departure_id)
            ->where('status', 'open')
            ->where('starts_on', '>', now('Asia/Kolkata')->toDateString())
            ->orderBy('starts_on')
            ->limit(24)
            ->get()
            ->map(fn (PilgrimageDeparture $departure) => [...$departure->toSummary(), 'fits' => $departure->seats_left >= $trip->seats()])
            ->values()
            ->all();
    }

    /**
     * The devotee asks to move the trip to another departure. The current seats stay reserved.
     */
    public function request(Booking $booking, User $user, int $departureId, ?string $note, int $expectedVersion): Booking
    {
        $trip = $this->requireTrip($booking);
        $departure = PilgrimageDeparture::query()->find($departureId);
        $this->seats->ensureCanMoveTo($trip, $departure);

        return DB::transaction(function () use ($booking, $user, $trip, $departure, $note, $expectedVersion) {
            $booking = $this->reschedules->request($booking, $user, $departure->starts_on->toDateString(), $this->window($departure), $note, $expectedVersion);
            $trip->forceFill(['requested_departure_id' => $departure->id])->save();

            return $booking;
        });
    }

    /**
     * The team proposes a departure. The devotee accepts it like any reschedule proposal.
     */
    public function propose(Booking $booking, User $operator, int $departureId, ?string $notes): Quote
    {
        $trip = $this->requireTrip($booking);

        if ($booking->status !== BookingStatus::RescheduleRequested) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('No reschedule is pending.'));
        }

        $departure = PilgrimageDeparture::query()->with('departureCity')->find($departureId);
        $this->seats->ensureCanMoveTo($trip, $departure);

        return DB::transaction(function () use ($booking, $operator, $trip, $departure, $notes) {
            $trip->forceFill(['proposed_departure_id' => $departure->id])->save();

            $label = __('New departure: :date from :city.', [
                'date' => $departure->starts_on->format('j M Y'),
                'city' => $departure->departureCity?->translated('name') ?? $departure->boarding_point ?? '',
            ]);

            $quote = $this->reschedules->propose(
                $booking,
                $operator,
                null,
                $departure->startsAt()->setTimezone($booking->timezone ?: 'Asia/Kolkata')->format('Y-m-d H:i'),
                trim($label.' '.$notes),
            );

            AuditEvent::record('pilgrimage.trip_reschedule_proposed', $booking, $notes, [
                'from_departure_id' => $trip->pilgrimage_departure_id,
                'to_departure_id' => $departure->id,
                'quote_id' => $quote->id,
            ], $operator);

            return $quote;
        });
    }

    /**
     * The trip behind a pilgrimage booking (domain error otherwise).
     */
    private function requireTrip(Booking $booking): PilgrimageTrip
    {
        return $this->tripFor($booking) ?? throw DomainRuleException::because('INVALID_TRANSITION', __('This booking is not a pilgrimage trip.'));
    }

    /**
     * Time-of-day window for the departure's reporting time.
     */
    private function window(PilgrimageDeparture $departure): string
    {
        $hour = (int) substr((string) ($departure->reporting_time ?: '06:00'), 0, 2);

        return match (true) {
            $hour < 12 => 'morning',
            $hour < 17 => 'afternoon',
            default => 'evening',
        };
    }
}
