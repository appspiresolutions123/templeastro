<?php

namespace App\Services\Pilgrimage;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\PilgrimageTrip;
use App\Models\Quote;
use Illuminate\Support\Str;

/**
 * Trip projections for the devotee account, the operator portal (least data) and the admin
 * trips queue. Operators never see payments, email or other operators' trips; traveller names
 * appear only once the trip is confirmed and the phone only around the departure.
 */
class TripPresenter
{
    /** Hours before departure when the operator sees the lead traveller's phone. */
    public const PHONE_WINDOW_HOURS = 72;

    /**
     * Create a new presenter instance.
     */
    public function __construct(private TripOffers $offers, private TripReschedules $reschedules) {}

    /**
     * Trip panel for the owner's booking page: the trip with its linked pooja, or the trip a
     * pooja belongs to. Null for unrelated bookings.
     *
     * @return array<string, mixed>|null
     */
    public function forOwner(Booking $booking): ?array
    {
        $trip = PilgrimageTrip::query()
            ->with(['package.temples', 'departure.departureCity', 'operator', 'poojaBooking.service', 'poojaTemple', 'booking'])
            ->where('booking_id', $booking->id)
            ->orWhere('pooja_booking_id', $booking->id)
            ->first();

        if ($trip === null || $trip->booking?->user_id !== $booking->user_id) {
            return null;
        }

        $package = $trip->package;
        $isTrip = $trip->booking_id === $booking->id;
        $linked = $isTrip ? $trip->poojaBooking : $trip->booking;

        return [
            'role' => $isTrip ? 'trip' : 'pooja',
            'package' => [
                'title' => (string) $package->translated('title'),
                'slug' => $package->slug,
                'duration_label' => $package->durationLabel(),
                'image_url' => $package->cover_image_path ? asset($package->cover_image_path) : null,
                'temples' => $package->temples->map(fn ($temple) => ['name' => (string) $temple->translated('name'), 'slug' => $temple->slug])->values()->all(),
            ],
            'departure' => $trip->departure->toSummary(),
            'operator' => $trip->operator ? (string) $trip->operator->translated('name') : null,
            'adults' => $trip->adults,
            'children' => $trip->children,
            'seniors' => $trip->seniors,
            'needs' => $trip->needLabels(),
            'pooja_temple' => $trip->poojaTemple?->translated('name'),
            'reschedule' => $isTrip ? $this->rescheduleState($trip, false) : null,
            'linked' => $linked ? [
                'id' => $linked->id,
                'reference' => $linked->reference,
                'title' => $isTrip ? (string) $linked->service?->translated('title') : (string) $package->translated('title'),
                'status_label' => __($linked->status->label()),
                'tone' => $linked->status->tone(),
                'preferred_date' => $linked->preferred_date?->toDateString(),
            ] : null,
        ];
    }

    /**
     * Pending move to another departure: what the devotee asked for, what was proposed and (for
     * the team) the departures to choose from. Null when no reschedule is pending.
     *
     * @return array<string, mixed>|null
     */
    private function rescheduleState(PilgrimageTrip $trip, bool $withChoices): ?array
    {
        $booking = $trip->booking;

        if ($booking?->status !== BookingStatus::RescheduleRequested) {
            return null;
        }

        $trip->loadMissing(['requestedDeparture.departureCity', 'proposedDeparture.departureCity']);

        return [
            'requested_departure' => $trip->requestedDeparture?->toSummary(),
            'proposed_departure' => $trip->proposedDeparture?->toSummary(),
            'note' => $booking->clarification_request,
            'can_propose' => $withChoices && $booking->accepted_quote_id !== null,
            'choices' => $withChoices ? $this->reschedules->choices($trip) : [],
        ];
    }

    /**
     * Operator list row.
     *
     * @return array<string, mixed>
     */
    public function operatorRow(PilgrimageTrip $trip): array
    {
        $booking = $trip->booking;

        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'package' => (string) $trip->package?->translated('title'),
            'departure' => $trip->departure?->starts_on->toDateString(),
            'boarding_city' => $trip->departure?->departureCity?->translated('name'),
            'adults' => $trip->adults,
            'children' => $trip->children,
            'seniors' => $trip->seniors,
            'seats' => $trip->seats(),
            'needs' => $trip->needLabels(),
            'status' => $booking->status->value,
            'status_label' => __($booking->status->label()),
            'tone' => $booking->status->tone(),
            'confirmed' => $booking->status->isConfirmedBooking() || $booking->status === BookingStatus::Completed,
            'acknowledged' => $booking->provider_acknowledged_at !== null,
            'needs_offer' => in_array($booking->status, [BookingStatus::Submitted, BookingStatus::UnderReview], true),
            'has_pooja' => $trip->pooja_booking_id !== null,
            'submitted_at' => $booking->submitted_at?->toIso8601String(),
        ];
    }

    /**
     * Operator detail with the least data needed to run the trip.
     *
     * @return array<string, mixed>
     */
    public function operatorDetail(PilgrimageTrip $trip): array
    {
        $booking = $trip->booking;
        $confirmed = $booking->status->isConfirmedBooking() || $booking->status === BookingStatus::Completed;
        $quote = $booking->quotes()->first();

        return [
            ...$this->operatorRow($trip),
            'departure_detail' => $trip->departure?->toSummary(),
            'notes' => $booking->intake['notes'] ?? null,
            'details_shared' => $confirmed,
            'contact_first_name' => $confirmed ? $this->firstName($booking->contact_name) : null,
            'contact_phone' => $confirmed && $this->phoneVisible($trip) ? $booking->contact_phone : null,
            'phone_hidden_reason' => $confirmed && ! $this->phoneVisible($trip) ? __('The lead traveller\'s phone is shown from 72 hours before departure.') : null,
            'travellers' => $confirmed ? $this->travellers($booking) : [],
            'pooja_note' => $trip->pooja_booking_id ? __('The group also booked a pooja at :temple. Temple Astro arranges it with a priest; please allow time for it in the itinerary.', ['temple' => $trip->poojaTemple?->translated('name') ?? '']) : null,
            'latest_offer' => $quote ? $this->offerSummary($quote) : null,
            'can_offer' => in_array($booking->status, TripOffers::OFFERABLE, true),
            'can_acknowledge' => $booking->provider_acknowledged_at === null && in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::InProgress], true),
            'acknowledged_at' => $booking->provider_acknowledged_at?->toIso8601String(),
            'suggestion' => $this->offers->suggestion($trip),
        ];
    }

    /**
     * Admin queue row.
     *
     * @return array<string, mixed>
     */
    public function adminRow(PilgrimageTrip $trip): array
    {
        $booking = $trip->booking;

        return [
            ...$this->operatorRow($trip),
            'customer' => $booking->user?->name,
            'operator' => $trip->operator?->name,
            'operator_id' => $trip->operator_provider_id,
            'staff' => $booking->operator?->name,
            'pooja' => $trip->poojaBooking ? [
                'id' => $trip->poojaBooking->id,
                'reference' => $trip->poojaBooking->reference,
                'status_label' => $trip->poojaBooking->status->label(),
                'tone' => $trip->poojaBooking->status->tone(),
            ] : null,
            'version' => $booking->version,
        ];
    }

    /**
     * Admin detail.
     *
     * @return array<string, mixed>
     */
    public function adminDetail(PilgrimageTrip $trip): array
    {
        $booking = $trip->booking;
        $pooja = $trip->poojaBooking;

        return [
            ...$this->adminRow($trip),
            'departure_detail' => $trip->departure?->toSummary(),
            'package_id' => $trip->pilgrimage_package_id,
            'notes' => $booking->intake['notes'] ?? null,
            'contact_name' => $booking->contact_name,
            'contact_phone_masked' => $booking->contact_phone ? Str::mask((string) $booking->contact_phone, '•', 2, max(0, strlen((string) $booking->contact_phone) - 4)) : null,
            'traveller_count' => count($booking->participants ?? []),
            'quotes' => $booking->quotes()->get()->map(fn (Quote $quote) => $this->offerSummary($quote))->values()->all(),
            'pooja_detail' => $pooja ? [
                'id' => $pooja->id,
                'reference' => $pooja->reference,
                'service' => $pooja->service?->title,
                'temple' => $trip->poojaTemple?->name,
                'preferred_date' => $pooja->preferred_date?->toDateString(),
                'status_label' => $pooja->status->label(),
                'tone' => $pooja->status->tone(),
                'provider' => $pooja->assignedProvider?->name ?? $pooja->requestedProvider?->name,
            ] : null,
            'timeline' => $booking->events()->latest('id')->limit(15)->get()->map(fn ($event) => [
                'id' => $event->id,
                'message' => $event->message,
                'to_status' => $event->to_status,
                'visibility' => $event->visibility,
                'created_at' => $event->created_at?->toIso8601String(),
            ])->values()->all(),
            'can_offer' => in_array($booking->status, TripOffers::OFFERABLE, true),
            'can_review' => $booking->status === BookingStatus::Submitted,
            'can_reject' => $booking->status->canTransitionTo(BookingStatus::Rejected),
            'suggestion' => $this->offers->suggestion($trip),
            'reschedule' => $this->rescheduleState($trip, true),
        ];
    }

    /**
     * Offer lines for display.
     *
     * @return array<string, mixed>
     */
    private function offerSummary(Quote $quote): array
    {
        $summary = $quote->toSummary();

        return [
            'version' => $summary['version'],
            'status' => $summary['status'],
            'total' => $summary['total'],
            'lines' => $summary['lines'],
            'expires_at' => $summary['expires_at'],
            'is_expired' => $summary['is_expired'],
            'notes' => $summary['notes'],
        ];
    }

    /**
     * Phone is shared from 72 hours before departure until the trip ends.
     */
    private function phoneVisible(PilgrimageTrip $trip): bool
    {
        $start = $trip->departure?->startsAt();

        if ($start === null) {
            return false;
        }

        $end = $start->addDays(max(1, (int) $trip->package?->duration_days));

        return now()->between($start->subHours(self::PHONE_WINDOW_HOURS), $end);
    }

    /**
     * Traveller names and ages.
     *
     * @return list<array{name: string, age: int|null}>
     */
    private function travellers(Booking $booking): array
    {
        return collect($booking->participants ?? [])
            ->filter(fn ($traveller) => is_array($traveller) && filled($traveller['name'] ?? null))
            ->map(fn (array $traveller) => ['name' => (string) $traveller['name'], 'age' => isset($traveller['age']) ? (int) $traveller['age'] : null])
            ->values()->all();
    }

    /**
     * First name only.
     */
    private function firstName(?string $name): ?string
    {
        $first = Str::of((string) $name)->trim()->explode(' ')->first();

        return filled($first) ? (string) $first : null;
    }
}
