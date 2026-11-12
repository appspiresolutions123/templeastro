<?php

namespace App\Models;

use App\Enums\ProviderType;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasTranslations;
use Database\Factories\ProviderFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Guarded(['id'])]
#[Hidden(['evidence_notes', 'private_notes', 'contact_email', 'contact_phone'])]
class Provider extends Model
{
    /** @use HasFactory<ProviderFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ProviderType::class,
            'verification_status' => VerificationStatus::class,
            'languages' => 'array',
            'specializations' => 'array',
            'traditions' => 'array',
            'credentials' => 'array',
            'service_city_ids' => 'array',
            'delivery_modes' => 'array',
            'translations' => 'array',
            'verified_at' => 'datetime',
            'verification_expires_at' => 'datetime',
            'consent_recorded_at' => 'datetime',
            'submitted_at' => 'datetime',
            'is_published' => 'boolean',
            'portal_enabled' => 'boolean',
        ];
    }

    /**
     * Partner portal login for this provider.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Services this provider created through the partner portal.
     *
     * @return HasMany<Service, $this>
     */
    public function ownedServices(): HasMany
    {
        return $this->hasMany(Service::class, 'owner_provider_id');
    }

    /**
     * @return HasMany<PartnerSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(PartnerSubmission::class);
    }

    /**
     * Licence, tax and insurance details of a tour operator.
     *
     * @return HasOne<TourOperatorProfile, $this>
     */
    public function operatorProfile(): HasOne
    {
        return $this->hasOne(TourOperatorProfile::class);
    }

    /**
     * Pilgrimage packages run by a tour operator.
     *
     * @return HasMany<PilgrimagePackage, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(PilgrimagePackage::class);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsToMany<Service, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)->withPivot('price_minor')->withTimestamps();
    }

    /**
     * @return HasMany<AvailabilitySlot, $this>
     */
    public function slots(): HasMany
    {
        return $this->hasMany(AvailabilitySlot::class);
    }

    /**
     * @return HasMany<ProviderBlackout, $this>
     */
    public function blackouts(): HasMany
    {
        return $this->hasMany(ProviderBlackout::class);
    }

    /**
     * Staff member who submitted the record for verification (maker).
     *
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Approved, published providers that can take new requests.
     *
     * @param  Builder<Provider>  $query
     */
    public function scopeBookable(Builder $query): void
    {
        $query->where('is_published', true)
            ->where('verification_status', VerificationStatus::Approved)
            ->where(fn (Builder $q) => $q->whereNull('verification_expires_at')->orWhere('verification_expires_at', '>', now()));
    }

    /**
     * Whether the provider can accept new assignments.
     */
    public function isBookable(): bool
    {
        return $this->is_published
            && $this->verification_status === VerificationStatus::Approved
            && ($this->verification_expires_at === null || $this->verification_expires_at->isFuture());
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
            'type' => $this->type->value,
            'type_label' => __($this->type->label()),
            'name' => $this->translated('name'),
            'slug' => $this->slug,
            'headline' => $this->translated('headline'),
            'languages' => array_map(fn ($language) => __((string) $language), $this->languages ?? []),
            'specializations' => $this->translated('specializations') ?? [],
            'traditions' => $this->translated('traditions') ?? [],
            'experience_years' => $this->experience_years,
            'city' => $this->city?->translated('name'),
            'delivery_modes' => $this->delivery_modes ?? [],
            'photo_url' => $this->photo_path ? asset($this->photo_path) : null,
            'accent' => $this->accent,
            'initials' => collect(explode(' ', $this->name))->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode(''),
            'verified' => $this->isBookable(),
            'verification_scope' => $this->translated('verification_scope'),
            'verified_at' => $this->verified_at?->toDateString(),
        ];
    }
}
