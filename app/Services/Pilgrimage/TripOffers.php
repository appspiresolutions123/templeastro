<?php

namespace App\Services\Pilgrimage;

use App\Enums\BookingStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Booking;
use App\Models\PilgrimageTrip;
use App\Models\Quote;
use App\Models\User;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Bookings\QuoteService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Exact trip offers. The operator (from the partner portal) or the Temple Astro team (from the
 * trips queue) prices the party from the departure fares; QuoteService issues the expiring offer
 * that the devotee accepts and pays through the usual checkout.
 */
class TripOffers
{
    /** Statuses in which a trip offer may be issued or revised. */
    public const OFFERABLE = [BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification, BookingStatus::OfferIssued];

    /**
     * Create a new service instance.
     */
    public function __construct(private QuoteService $quotes, private BookingWorkflow $workflow) {}

    /**
     * Suggested offer from the departure fares (paise).
     *
     * @return array{base_minor: int, tax_minor: int, tax_percent: int, total_minor: int, breakdown: string}
     */
    public function suggestion(PilgrimageTrip $trip): array
    {
        $departure = $trip->departure;
        $currency = $trip->package?->currency ?? 'INR';
        $base = $trip->adults * $departure->adultPrice() + $trip->children * $departure->childPrice();
        $tax = (int) round($base * PilgrimagePackages::TAX_PERCENT / 100);
        $parts = [$trip->adults.' × '.Money::format($departure->adultPrice(), $currency).' (adult)'];

        if ($trip->children > 0) {
            $parts[] = $trip->children.' × '.Money::format($departure->childPrice(), $currency).' (child)';
        }

        return [
            'base_minor' => $base,
            'tax_minor' => $tax,
            'tax_percent' => PilgrimagePackages::TAX_PERCENT,
            'total_minor' => $base + $tax,
            'breakdown' => implode(' + ', $parts),
        ];
    }

    /**
     * Issue an exact offer for the trip.
     *
     * @param  array{base_minor: int, travel_minor?: int, tax_minor?: int, notes?: string|null, expires_in_hours?: int}  $data
     */
    public function issue(Booking $booking, array $data, User $actor): Quote
    {
        $trip = PilgrimageTrip::query()->with(['departure.package', 'operator'])->where('booking_id', $booking->id)->firstOrFail();

        if (! in_array($booking->status, self::OFFERABLE, true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('An offer cannot be sent for a trip that is :status.', ['status' => strtolower($booking->status->label())]));
        }

        if ($trip->departure->status === 'cancelled' || $trip->departure->seats_left < $trip->seats()) {
            throw DomainRuleException::because('SEATS_UNAVAILABLE', __('Not enough seats are left on this departure for the group. Add seats or suggest another date first.'));
        }

        return DB::transaction(function () use ($booking, $trip, $data, $actor) {
            if ($booking->status === BookingStatus::Submitted) {
                $this->workflow->transition($booking, BookingStatus::UnderReview, $actor, __('The trip operator started reviewing your request.'));
            }

            return $this->quotes->issue($booking->refresh(), [
                'provider_id' => $trip->operator_provider_id,
                'starts_at' => $trip->departure->startsAt()->setTimezone($booking->timezone ?: 'Asia/Kolkata')->format('Y-m-d H:i'),
                'mode' => null,
                'base_minor' => (int) $data['base_minor'],
                'travel_minor' => (int) ($data['travel_minor'] ?? 0),
                'tax_minor' => (int) ($data['tax_minor'] ?? 0),
                'notes' => $data['notes'] ?? null,
                'expires_in_hours' => (int) ($data['expires_in_hours'] ?? 48),
            ], $actor);
        });
    }
}
