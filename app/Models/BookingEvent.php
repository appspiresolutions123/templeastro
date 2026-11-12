<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Services\Bookings\TimelineMessages;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['id'])]
#[WithoutTimestamps]
class BookingEvent extends Model
{
    /**
     * Timeline labels for events that do not change the status (English keys, translated on display).
     *
     * @var array<string, string>
     */
    public const TYPE_LABELS = [
        'payment' => 'Payment',
        'refund' => 'Refund',
        'meeting' => 'Meeting',
        'message' => 'Message',
        'reschedule' => 'Reschedule',
        'request' => 'Request',
        'note' => 'Note',
        'offer' => 'Offer',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => BookingStatus::class,
            'to_status' => BookingStatus::class,
            'meta' => 'array',
            'created_at' => 'datetime',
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
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Timeline projection.
     *
     * @return array<string, mixed>
     */
    public function toTimeline(bool $includeInternal = false): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'to_status' => $this->to_status?->value,
            'label' => __($this->to_status?->label() ?? self::TYPE_LABELS[$this->type] ?? ucfirst($this->type)),
            'tone' => $this->to_status?->tone() ?? 'info',
            'message' => app(TimelineMessages::class)->localize($this),
            'visibility' => $this->visibility,
            'actor' => $includeInternal ? $this->actor?->name : ($this->actor_type === 'user' ? __('You') : __('Temple Astro team')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
