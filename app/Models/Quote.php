<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Support\Money;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['id'])]
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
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
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<AvailabilitySlot, $this>
     */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(AvailabilitySlot::class, 'slot_id');
    }

    /**
     * @return BelongsTo<PolicyVersion, $this>
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(PolicyVersion::class, 'policy_version_id');
    }

    /**
     * Whether the offer can still be accepted.
     */
    public function isAcceptable(): bool
    {
        return in_array($this->status, [QuoteStatus::Issued, QuoteStatus::Accepted], true) && $this->expires_at->isFuture();
    }

    /**
     * Itemised projection for review and checkout screens.
     *
     * @return array<string, mixed>
     */
    public function toSummary(): array
    {
        $line = fn (string $label, int $amount) => ['label' => $label, 'amount_minor' => $amount, 'formatted' => Money::format($amount, $this->currency)];

        return [
            'id' => $this->id,
            'version' => $this->version,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'mode' => $this->mode,
            'provider' => $this->provider?->toCard(),
            'lines' => array_values(array_filter([
                $line(__('Service fee'), $this->base_minor),
                $this->materials_minor ? $line(__('Materials (samagri)'), $this->materials_minor) : null,
                $this->travel_minor ? $line(__('Travel'), $this->travel_minor) : null,
                $this->platform_fee_minor ? $line(__('Platform fee'), $this->platform_fee_minor) : null,
                $this->tax_minor ? $line(__('Tax'), $this->tax_minor) : null,
            ])),
            'total_minor' => $this->total_minor,
            'total' => Money::format($this->total_minor, $this->currency),
            'currency' => $this->currency,
            'notes' => $this->notes,
            'expires_at' => $this->expires_at->toIso8601String(),
            'is_expired' => $this->expires_at->isPast(),
            'policy_version_id' => $this->policy_version_id,
        ];
    }
}
