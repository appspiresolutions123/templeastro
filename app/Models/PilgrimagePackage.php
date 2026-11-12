<?php

namespace App\Models;

use App\Enums\VerificationStatus;
use App\Models\Concerns\HasTranslations;
use App\Support\Money;
use Database\Factories\PilgrimagePackageFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A pilgrimage tour run by a verified tour operator: temples visited in order, a day-by-day
 * itinerary, inclusions and prices per adult and child. Packages never include darshan or seva
 * tickets; those are booked on the temple's official channel and the operator only assists.
 */
#[Guarded(['id'])]
class PilgrimagePackage extends Model
{
    /** @use HasFactory<PilgrimagePackageFactory> */
    use HasFactory, HasTranslations;

    /** Lifecycle statuses. */
    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published', 'paused' => 'Paused', 'archived' => 'Archived'];

    /** How pilgrims travel. */
    public const TRANSPORT_MODES = [
        'bus' => 'AC coach',
        'train' => 'Train',
        'flight' => 'Flight',
        'car' => 'Private car',
        'mixed' => 'Train and road',
    ];

    /** Where pilgrims stay. */
    public const STAY_CATEGORIES = [
        'dharmashala' => 'Choultry / dharmashala',
        'budget' => 'Budget hotel',
        'standard' => 'Standard hotel',
        'premium' => 'Premium hotel',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'departure_city_ids' => 'array',
            'itinerary' => 'array',
            'inclusions' => 'array',
            'exclusions' => 'array',
            'translations' => 'array',
            'elderly_friendly' => 'boolean',
            'price_adult_minor' => 'integer',
            'price_child_minor' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Tour operator running the package.
     *
     * @return BelongsTo<Provider, $this>
     */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id');
    }

    /**
     * Unlisted booking product the request → offer → pay engine books against.
     *
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Temples visited, in itinerary order.
     *
     * @return BelongsToMany<Temple, $this>
     */
    public function temples(): BelongsToMany
    {
        return $this->belongsToMany(Temple::class, 'pilgrimage_package_temple')->withPivot('sort')->orderByPivot('sort');
    }

    /**
     * @return HasMany<PilgrimageDeparture, $this>
     */
    public function departures(): HasMany
    {
        return $this->hasMany(PilgrimageDeparture::class)->orderBy('starts_on');
    }

    /**
     * @return HasMany<PilgrimageTrip, $this>
     */
    public function trips(): HasMany
    {
        return $this->hasMany(PilgrimageTrip::class);
    }

    /**
     * Packages devotees can see: published, run by an approved and published operator whose
     * licence, tax and insurance details an admin verified.
     *
     * @param  Builder<PilgrimagePackage>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', 'published')
            ->whereHas('operator', fn (Builder $q) => $q->bookable()
                ->whereHas('operatorProfile', fn (Builder $p) => $p->whereNotNull('verified_at')));
    }

    /**
     * Whether the operator may have this package published right now.
     */
    public function operatorReady(): bool
    {
        $operator = $this->operator;

        return $operator !== null
            && $operator->isBookable()
            && $operator->verification_status === VerificationStatus::Approved
            && (bool) $operator->operatorProfile?->isVerified();
    }

    /**
     * Whether devotees can see and request this package.
     */
    public function isVisible(): bool
    {
        return $this->status === 'published' && $this->operatorReady();
    }

    /**
     * Departure cities.
     *
     * @return Collection<int, City>
     */
    public function departureCities(): Collection
    {
        $ids = array_map('intval', $this->departure_city_ids ?? []);

        return $ids === [] ? collect() : City::query()->whereIn('id', $ids)->orderBy('name')->get();
    }

    /**
     * Itinerary days in the current locale (approved Telugu text when present).
     *
     * @return list<array{day: int, title: string, details: string}>
     */
    public function localizedItinerary(): array
    {
        $telugu = app()->getLocale() === 'te' && $this->hasApprovedTranslation('te');

        return collect($this->itinerary ?? [])
            ->filter(fn ($day) => is_array($day))
            ->values()
            ->map(fn (array $day, int $index) => [
                'day' => $index + 1,
                'title' => (string) (($telugu && filled($day['te_title'] ?? null)) ? $day['te_title'] : ($day['title'] ?? '')),
                'details' => (string) (($telugu && filled($day['te_details'] ?? null)) ? $day['te_details'] : ($day['details'] ?? '')),
            ])
            ->all();
    }

    /**
     * Duration label such as "2N / 3D".
     */
    public function durationLabel(): string
    {
        return __(':nightsN / :daysD', ['nights' => $this->duration_nights, 'days' => $this->duration_days]);
    }

    /**
     * Public card projection.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        $upcoming = $this->relationLoaded('departures')
            ? $this->departures->filter(fn (PilgrimageDeparture $d) => $d->isOpen())->values()
            : $this->departures()->open()->get();
        $from = $upcoming->map(fn (PilgrimageDeparture $d) => $d->adultPrice())->push($this->price_adult_minor)->min();
        $next = $upcoming->first();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->translated('title'),
            'summary' => $this->translated('summary'),
            'duration_days' => $this->duration_days,
            'duration_nights' => $this->duration_nights,
            'duration_label' => $this->durationLabel(),
            'departure_cities' => $this->departureCities()->map(fn (City $city) => (string) $city->translated('name'))->values()->all(),
            'temples' => ($this->relationLoaded('temples') ? $this->temples : $this->temples()->get())
                ->map(fn (Temple $temple) => ['name' => (string) $temple->translated('name'), 'slug' => $temple->slug])->values()->all(),
            'transport_mode' => $this->transport_mode,
            'transport_label' => isset(self::TRANSPORT_MODES[$this->transport_mode ?? '']) ? __(self::TRANSPORT_MODES[$this->transport_mode]) : null,
            'stay_label' => isset(self::STAY_CATEGORIES[$this->stay_category ?? '']) ? __(self::STAY_CATEGORIES[$this->stay_category]) : null,
            'elderly_friendly' => $this->elderly_friendly,
            'price_from_minor' => $from,
            'price_from' => Money::format((int) $from, $this->currency),
            'next_departure' => $next?->starts_on->toDateString(),
            'open_departures' => $upcoming->count(),
            'seats_left' => (int) $upcoming->sum('seats_left'),
            'image_url' => $this->cover_image_path ? asset($this->cover_image_path) : null,
            'operator' => $this->operator ? [
                'name' => (string) $this->operator->translated('name'),
                'verified' => $this->operatorReady(),
            ] : null,
        ];
    }
}
