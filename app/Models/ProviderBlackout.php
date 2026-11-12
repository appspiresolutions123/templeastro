<?php

namespace App\Models;

use Database\Factories\ProviderBlackoutFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A range in which a provider takes no work (AD S07). Stored in UTC; entered in the provider timezone.
 */
#[Guarded(['id'])]
class ProviderBlackout extends Model
{
    /** @use HasFactory<ProviderBlackoutFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Slots this blackout blocked.
     *
     * @return HasMany<AvailabilitySlot, $this>
     */
    public function slots(): HasMany
    {
        return $this->hasMany(AvailabilitySlot::class);
    }

    /**
     * Blackouts overlapping a UTC window.
     *
     * @param  Builder<ProviderBlackout>  $query
     */
    public function scopeOverlapping(Builder $query, string $startsAt, string $endsAt): void
    {
        $query->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt);
    }
}
