<?php

namespace App\Models;

use App\Enums\HoldStatus;
use App\Enums\SlotStatus;
use Database\Factories\AvailabilitySlotFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Guarded(['id'])]
class AvailabilitySlot extends Model
{
    /** @use HasFactory<AvailabilitySlotFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SlotStatus::class,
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
     * Blackout that blocked this slot, if any.
     *
     * @return BelongsTo<ProviderBlackout, $this>
     */
    public function blackout(): BelongsTo
    {
        return $this->belongsTo(ProviderBlackout::class, 'provider_blackout_id');
    }

    /**
     * @return HasMany<SlotHold, $this>
     */
    public function holds(): HasMany
    {
        return $this->hasMany(SlotHold::class);
    }

    /**
     * Number of places taken by committed or live holds.
     */
    public function usedCapacity(): int
    {
        return $this->holds()
            ->where(fn ($q) => $q->where('status', HoldStatus::Committed)
                ->orWhere(fn ($q) => $q->where('status', HoldStatus::Active)->where('expires_at', '>', now())))
            ->count();
    }

    /**
     * Whether a new hold can be placed.
     */
    public function hasCapacity(): bool
    {
        return $this->status === SlotStatus::Open && $this->usedCapacity() < $this->capacity;
    }
}
