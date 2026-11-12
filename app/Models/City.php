<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\CityFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Guarded(['id'])]
class City extends Model
{
    /** @use HasFactory<CityFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'postcode_prefixes' => 'array',
            'supported_locales' => 'array',
            'translations' => 'array',
            'is_service_zone' => 'boolean',
            'is_panchangam_supported' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Temple, $this>
     */
    public function temples(): HasMany
    {
        return $this->hasMany(Temple::class);
    }

    /**
     * Limit to cities where paid services are staffed.
     *
     * @param  Builder<City>  $query
     */
    public function scopeServiceZones(Builder $query): void
    {
        $query->where('is_service_zone', true);
    }

    /**
     * Whether a postcode falls inside this city's service zone.
     */
    public function coversPostcode(?string $postcode): bool
    {
        if (! $this->is_service_zone || blank($postcode)) {
            return false;
        }

        foreach ($this->postcode_prefixes ?? [] as $prefix) {
            if (str_starts_with($postcode, (string) $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compact public projection.
     *
     * @return array<string, mixed>
     */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->translated('name'),
            'slug' => $this->slug,
            'state' => $this->translated('state'),
            'state_slug' => $this->state_slug,
            'timezone' => $this->timezone,
            'is_service_zone' => $this->is_service_zone,
            'is_panchangam_supported' => $this->is_panchangam_supported,
        ];
    }
}
