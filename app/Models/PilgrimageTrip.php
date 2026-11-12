<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trip details behind a pilgrimage booking: which departure, how many travellers, care needs
 * and an optional pooja at the destination temple. The pooja is its own linked booking because
 * a different provider (a priest) fulfils it under its own offer, payment and cancellation terms.
 */
#[Guarded(['id'])]
class PilgrimageTrip extends Model
{
    /** Care needs a devotee can flag. */
    public const NEEDS = [
        'senior_care' => 'Senior citizens travelling',
        'wheelchair' => 'Wheelchair or walking support',
        'satvik_food' => 'Satvik food only',
        'medical' => 'Medical condition to note',
    ];

    /**
     * Where a pooja added to a trip is performed. Both are on site at the destination.
     *
     * @var array<string, string>
     */
    public const POOJA_VENUES = [
        'temple' => 'At or near the temple',
        'stay' => 'Where you stay near the temple',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'needs' => 'array',
            'adults' => 'integer',
            'children' => 'integer',
            'seniors' => 'integer',
            'seats_committed_at' => 'datetime',
            'seats_released_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<PilgrimagePackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(PilgrimagePackage::class, 'pilgrimage_package_id');
    }

    /**
     * @return BelongsTo<PilgrimageDeparture, $this>
     */
    public function departure(): BelongsTo
    {
        return $this->belongsTo(PilgrimageDeparture::class, 'pilgrimage_departure_id');
    }

    /**
     * Departure the devotee asked to move to (pending reschedule request).
     *
     * @return BelongsTo<PilgrimageDeparture, $this>
     */
    public function requestedDeparture(): BelongsTo
    {
        return $this->belongsTo(PilgrimageDeparture::class, 'requested_departure_id');
    }

    /**
     * Departure in the pending reschedule proposal.
     *
     * @return BelongsTo<PilgrimageDeparture, $this>
     */
    public function proposedDeparture(): BelongsTo
    {
        return $this->belongsTo(PilgrimageDeparture::class, 'proposed_departure_id');
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'operator_provider_id');
    }

    /**
     * Linked pooja booking at the destination temple.
     *
     * @return BelongsTo<Booking, $this>
     */
    public function poojaBooking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'pooja_booking_id');
    }

    /**
     * @return BelongsTo<Temple, $this>
     */
    public function poojaTemple(): BelongsTo
    {
        return $this->belongsTo(Temple::class, 'pooja_temple_id');
    }

    /**
     * Seats the party needs (seniors are counted among the adults).
     */
    public function seats(): int
    {
        return $this->adults + $this->children;
    }

    /**
     * Labelled care needs.
     *
     * @return list<string>
     */
    public function needLabels(): array
    {
        return collect($this->needs ?? [])
            ->filter(fn ($need) => is_string($need) && isset(self::NEEDS[$need]))
            ->map(fn (string $need) => __(self::NEEDS[$need]))
            ->values()->all();
    }
}
