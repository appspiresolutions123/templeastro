<?php

namespace App\Models;

use App\Enums\PricingType;
use App\Enums\ServiceDomain;
use App\Models\Concerns\HasTranslations;
use App\Support\Money;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Guarded(['id'])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'domain' => ServiceDomain::class,
            'pricing_type' => PricingType::class,
            'steps' => 'array',
            'preparation' => 'array',
            'inclusions' => 'array',
            'exclusions' => 'array',
            'materials' => 'array',
            'deliverables' => 'array',
            'delivery_modes' => 'array',
            'languages' => 'array',
            'service_city_ids' => 'array',
            'related_festival_ids' => 'array',
            'related_temple_ids' => 'array',
            'related_article_ids' => 'array',
            'translations' => 'array',
            'intake_questions' => 'array',
            'eligibility' => 'array',
            'tax_percent' => 'decimal:2',
            'platform_fee_minor' => 'integer',
            'materials_fee_minor' => 'integer',
            'accepts_attachments' => 'boolean',
            'requires_birth_details' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ServiceCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /**
     * @return BelongsToMany<Provider, $this>
     */
    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(Provider::class)->withPivot('price_minor')->withTimestamps();
    }

    /**
     * @return BelongsTo<PolicyVersion, $this>
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(PolicyVersion::class, 'policy_version_id');
    }

    /**
     * @return HasMany<ServiceVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ServiceVersion::class);
    }

    /**
     * Published offers.
     *
     * @param  Builder<Service>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    /**
     * Whether new requests may be submitted.
     */
    public function acceptsRequests(): bool
    {
        return $this->status === 'published';
    }

    /**
     * Whether the service is available in a city.
     */
    public function coversCity(?int $cityId): bool
    {
        if (in_array('online', $this->delivery_modes ?? [], true) || in_array('phone', $this->delivery_modes ?? [], true)) {
            return true;
        }

        return $cityId !== null && in_array($cityId, $this->service_city_ids ?? [], true);
    }

    /**
     * Price label shown on cards.
     */
    public function priceLabel(): string
    {
        if ($this->pricing_type === PricingType::Quote || $this->price_minor === null) {
            return $this->price_note ? __($this->price_note) : __('Quote after review');
        }

        return Money::format($this->price_minor, $this->currency);
    }

    /**
     * Public card projection.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'domain' => $this->domain->value,
            'title' => $this->translated('title'),
            'slug' => $this->slug,
            'summary' => $this->translated('summary'),
            'category' => $this->category?->toSummary(),
            'delivery_modes' => $this->delivery_modes,
            'languages' => array_map(fn ($language) => __((string) $language), $this->languages ?? []),
            'duration_minutes' => $this->duration_minutes,
            'pricing_type' => $this->pricing_type->value,
            'price_minor' => $this->price_minor,
            'price_label' => $this->priceLabel(),
            'assignment_model' => $this->assignment_model,
            'accent' => $this->accent,
            'image_url' => $this->image_path ? asset($this->image_path) : null,
            'is_featured' => $this->is_featured,
            'status' => $this->status,
        ];
    }

    /**
     * Immutable snapshot of the commercial terms.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return $this->only([
            'title', 'summary', 'description', 'inclusions', 'exclusions', 'materials', 'deliverables', 'delivery_modes',
            'duration_minutes', 'lead_time_hours', 'pricing_type', 'price_minor', 'currency', 'policy_version_id',
            'assignment_model', 'limitations', 'tax_percent', 'platform_fee_minor', 'materials_fee_minor',
        ]);
    }
}
