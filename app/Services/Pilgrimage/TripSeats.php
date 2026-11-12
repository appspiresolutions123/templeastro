<?php

namespace App\Services\Pilgrimage;

use App\Enums\BookingStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimageTrip;
use Illuminate\Support\Facades\DB;

/**
 * Seats follow the booking lifecycle (registered as Booking model listeners):
 * accepting an offer needs enough seats, payment confirmation takes the seats, a
 * cancellation after confirmation gives them back, and an accepted reschedule moves them to
 * another departure of the same package.
 */
class TripSeats
{
    /**
     * Before the devotee accepts an offer (→ awaiting payment), make sure seats remain.
     */
    public function guardAcceptance(Booking $booking): void
    {
        $trip = PilgrimageTrip::query()->with('departure')->where('booking_id', $booking->id)->first();

        if ($trip === null || $trip->seats_committed_at !== null) {
            return;
        }

        $departure = $trip->departure;

        if ($departure === null || $departure->status === 'cancelled' || $departure->seats_left < $trip->seats()) {
            throw DomainRuleException::because('SEATS_UNAVAILABLE', __('Not enough seats are left on this departure for your group. Our team will contact you with another date. You have not been charged.'));
        }
    }

    /**
     * Take the party's seats when payment confirms the trip.
     */
    public function commit(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $trip = PilgrimageTrip::query()->lockForUpdate()->where('booking_id', $booking->id)->first();

            if ($trip === null || $trip->seats_committed_at !== null) {
                return;
            }

            /** @var PilgrimageDeparture $departure */
            $departure = PilgrimageDeparture::query()->lockForUpdate()->findOrFail($trip->pilgrimage_departure_id);
            $short = max(0, $trip->seats() - $departure->seats_left);

            $departure->forceFill(['seats_left' => max(0, $departure->seats_left - $trip->seats()), 'version' => $departure->version + 1])->save();
            $trip->forceFill(['seats_committed_at' => now(), 'seats_released_at' => null])->save();

            AuditEvent::record('pilgrimage.seats_committed', $departure, null, ['booking_id' => $booking->id, 'seats' => $trip->seats(), 'short' => $short]);

            if ($short > 0) {
                $booking->events()->create([
                    'type' => 'note',
                    'actor_type' => 'system',
                    'visibility' => 'internal',
                    'message' => "Departure oversold by {$short} seat(s) at confirmation. Coordinate with the operator to add seats or move the group.",
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Give committed seats back after a cancellation.
     */
    public function release(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $trip = PilgrimageTrip::query()->lockForUpdate()->where('booking_id', $booking->id)->first();

            if ($trip === null || $trip->seats_committed_at === null || $trip->seats_released_at !== null) {
                return;
            }

            /** @var PilgrimageDeparture $departure */
            $departure = PilgrimageDeparture::query()->lockForUpdate()->findOrFail($trip->pilgrimage_departure_id);
            $departure->forceFill([
                'seats_left' => min($departure->seats_total, $departure->seats_left + $trip->seats()),
                'version' => $departure->version + 1,
            ])->save();
            $trip->forceFill(['seats_released_at' => now()])->save();

            AuditEvent::record('pilgrimage.seats_released', $departure, null, ['booking_id' => $booking->id, 'seats' => $trip->seats()]);
        });
    }

    /**
     * Refuse a target departure that cannot take the party: another package, the current
     * departure, not open, already started, or short of seats.
     */
    public function ensureCanMoveTo(PilgrimageTrip $trip, ?PilgrimageDeparture $departure): void
    {
        if ($departure === null || $departure->pilgrimage_package_id !== $trip->pilgrimage_package_id) {
            throw DomainRuleException::because('DEPARTURE_UNAVAILABLE', __('Choose another departure of the same pilgrimage.'));
        }

        if ($departure->id === $trip->pilgrimage_departure_id) {
            throw DomainRuleException::because('SAME_DEPARTURE', __('The trip is already on this departure. Choose a different date.'));
        }

        if ($departure->status !== 'open' || $departure->starts_on->toDateString() <= now('Asia/Kolkata')->toDateString()) {
            throw DomainRuleException::because('DEPARTURE_UNAVAILABLE', __('That departure is no longer open. Choose another date.'));
        }

        if ($departure->seats_left < $trip->seats()) {
            throw DomainRuleException::because('SEATS_UNAVAILABLE', __('Not enough seats are left on that departure for the group. Choose another date.'));
        }
    }

    /**
     * Move the party to the departure in the accepted reschedule proposal. Seats are released on
     * the old departure and taken on the new one in the same transaction; any failure leaves both
     * departures and the trip unchanged.
     */
    public function moveForReschedule(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $trip = PilgrimageTrip::query()->lockForUpdate()->where('booking_id', $booking->id)->first();

            if ($trip === null || $trip->proposed_departure_id === null || $trip->proposed_departure_id === $trip->pilgrimage_departure_id) {
                return;
            }

            $departures = PilgrimageDeparture::query()
                ->lockForUpdate()
                ->whereIn('id', [$trip->pilgrimage_departure_id, $trip->proposed_departure_id])
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            /** @var PilgrimageDeparture $from */
            $from = $departures->get($trip->pilgrimage_departure_id);
            $to = $departures->get($trip->proposed_departure_id);

            try {
                $this->ensureCanMoveTo($trip, $to);
            } catch (DomainRuleException) {
                throw DomainRuleException::because('SEATS_UNAVAILABLE', __('The proposed departure can no longer take your group.'));
            }

            $seats = $trip->seats();
            $holdsSeats = $trip->seats_committed_at !== null && $trip->seats_released_at === null;

            if ($holdsSeats) {
                $from->forceFill(['seats_left' => min($from->seats_total, $from->seats_left + $seats), 'version' => $from->version + 1])->save();
                $to->forceFill(['seats_left' => $to->seats_left - $seats, 'version' => $to->version + 1])->save();
            }

            $trip->forceFill([
                'pilgrimage_departure_id' => $to->id,
                'requested_departure_id' => null,
                'proposed_departure_id' => null,
            ])->save();

            AuditEvent::record('pilgrimage.trip_rescheduled', $booking, null, [
                'from_departure_id' => $from->id,
                'to_departure_id' => $to->id,
                'from_date' => $from->starts_on->toDateString(),
                'to_date' => $to->starts_on->toDateString(),
                'seats' => $seats,
                'seats_moved' => $holdsSeats,
            ]);

            if ($trip->pooja_booking_id !== null) {
                $booking->events()->create([
                    'type' => 'note',
                    'actor_type' => 'system',
                    'visibility' => 'internal',
                    'message' => "Trip moved from {$from->starts_on->toDateString()} to {$to->starts_on->toDateString()}. The linked pooja was not moved; reschedule it separately if needed.",
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Forget a pending reschedule (requested or proposed departure).
     */
    public function clearPendingMove(Booking $booking): void
    {
        PilgrimageTrip::query()
            ->where('booking_id', $booking->id)
            ->where(fn ($q) => $q->whereNotNull('requested_departure_id')->orWhereNotNull('proposed_departure_id'))
            ->update(['requested_departure_id' => null, 'proposed_departure_id' => null]);
    }

    /**
     * React to a booking status change.
     */
    public function handleStatusChange(Booking $booking): void
    {
        match ($booking->status) {
            BookingStatus::Confirmed => $this->commit($booking),
            BookingStatus::Cancelled => $this->release($booking),
            default => null,
        };

        if (in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Cancelled], true)) {
            $this->clearPendingMove($booking);
        }
    }
}
