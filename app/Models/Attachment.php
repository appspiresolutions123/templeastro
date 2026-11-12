<?php

namespace App\Models;

use App\Enums\ScanStatus;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['id'])]
#[Hidden(['path', 'disk'])]
class Attachment extends Model
{
    use HasUlids;

    public const ALLOWED_MIMES = ['application/pdf', 'image/jpeg', 'image/png'];

    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_PER_BOOKING = 5;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scan_status' => ScanStatus::class,
            'visible_to_owner' => 'boolean',
            'retention_expires_at' => 'datetime',
            'removed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the file may be shared or downloaded.
     */
    public function isAvailable(): bool
    {
        return $this->scan_status === ScanStatus::Clean && $this->removed_at === null;
    }

    /**
     * Safe projection (no storage path).
     *
     * @return array<string, mixed>
     */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'scan_status' => $this->scan_status->value,
            'rejected_reason' => $this->rejected_reason,
            'removed' => $this->removed_at !== null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
