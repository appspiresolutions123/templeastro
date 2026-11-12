<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\PilgrimageDepartureFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One dated run of a pilgrimage package. Operators change seats and status immediately
 * (audited); confirmed trips take seats and cancellations give them back.
 */
#[Guarded(['id'])]
class PilgrimageDeparture extends Model
{
    /** @use HasFactory<PilgrimageDepartureFactory> */
    use HasFactory, HasTranslations;

    /** Departure statuses. */
    public const STATUSES = ['open' => 'Open', 'closed' => 'Closed for requests', 'cancelled' => 'Cancelled'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'seats_total' => 'integer',
            'seats_left' => 'integer',
            'price_adult_minor' => 'integer',
            'price_child_minor' => 'integer',
            'translations' => 'array',
        ];
    }

    /**
     * @return BelongsTo<PilgrimagePackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(PilgrimagePackage::class, 'pilgrimage_package_id');
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function departureCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'departure_city_id');
    }

    /**
     * @return HasMany<PilgrimageTrip, $this>
     */
    public function trips(): HasMany
    {
        return $this->hasMany(PilgrimageTrip::class);
    }

    /**
     * Open, future departures with seats.
     *
     * @param  Builder<PilgrimageDeparture>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'open')
            ->where('starts_on', '>', now('Asia/Kolkata')->toDateString())
            ->where('seats_left', '>', 0)
            ->orderBy('starts_on');
    }

    /**
     * Whether devotees can request this departure.
     */
    public function isOpen(): bool
    {
        return $this->status === 'open'
            && $this->seats_left > 0
            && $this->starts_on->toDateString() > now('Asia/Kolkata')->toDateString();
    }

    /**
     * Price per adult (departure override or package price).
     */
    public function adultPrice(): int
    {
        return (int) ($this->price_adult_minor ?? $this->package?->price_adult_minor ?? 0);
    }

    /**
     * Price per child (departure override, package child price, or the adult price).
     */
    public function childPrice(): int
    {
        return (int) ($this->price_child_minor ?? $this->package?->price_child_minor ?? $this->adultPrice());
    }

    /**
     * Reporting date and time in UTC.
     */
    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->starts_on->toDateString().' '.($this->reporting_time ?: '06:00'), 'Asia/Kolkata')->utc();
    }

    /**
     * Projection used by public, partner and admin screens.
     *
     * @return array<string, mixed>
     */
    public function toSummary(): array
    {
        $currency = $this->package?->currency ?? 'INR';

        return [
            'id' => $this->id,
            'starts_on' => $this->starts_on->toDateString(),
            'reporting_time' => $this->reporting_time,
            'boarding_point' => $this->translated('boarding_point'),
            'departure_city_id' => $this->departure_city_id,
            'departure_city' => $this->departureCity?->translated('name'),
            'seats_total' => $this->seats_total,
            'seats_left' => $this->seats_left,
            'price_adult_minor' => $this->adultPrice(),
            'price_child_minor' => $this->childPrice(),
            'price_adult' => Money::format($this->adultPrice(), $currency),
            'price_child' => Money::format($this->childPrice(), $currency),
            'has_override' => $this->price_adult_minor !== null || $this->price_child_minor !== null,
            'status' => $this->status,
            'status_label' => __(self::STATUSES[$this->status] ?? ucfirst($this->status)),
            'is_open' => $this->isOpen(),
            'is_past' => $this->starts_on->toDateString() <= now('Asia/Kolkata')->toDateString(),
            'note' => $this->note,
            'version' => $this->version,
        ];
    }
}
