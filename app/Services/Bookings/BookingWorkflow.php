<?php

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only place booking status changes. Enforces the state machine, optimistic
 * version checks and the event timeline.
 */
class BookingWorkflow
{
    /**
     * Move a booking to a new status.
     *
     * @param  array<string, mixed>  $attributes  Extra attributes saved with the transition.
     */
    public function transition(
        Booking $booking,
        BookingStatus $to,
        ?User $actor = null,
        ?string $message = null,
        array $attributes = [],
        ?int $expectedVersion = null,
        string $visibility = 'public',
    ): Booking {
        return DB::transaction(function () use ($booking, $to, $actor, $message, $attributes, $expectedVersion, $visibility) {
            /** @var Booking $fresh */
            $fresh = Booking::query()->lockForUpdate()->findOrFail($booking->getKey());

            if ($expectedVersion !== null && $fresh->version !== $expectedVersion) {
                throw DomainRuleException::because('VERSION_CONFLICT', __('This booking changed while you were working. Reload to see the latest state.'));
            }

            $from = $fresh->status;

            if (! $from->canTransitionTo($to)) {
                throw DomainRuleException::because('INVALID_TRANSITION', __('This action is no longer available for a booking that is :status.', ['status' => strtolower($from->label())]));
            }

            $fresh->fill($attributes);
            $fresh->status = $to;
            $fresh->version = $fresh->version + 1;
            $fresh->save();

            $this->log($fresh, $from, $to, $actor, $message, $visibility);

            if ($actor?->is_staff) {
                AuditEvent::record('booking.'.$to->value, $fresh, $message, ['from' => $from->value], $actor);
            }

            $booking->setRawAttributes($fresh->getAttributes(), true);

            return $fresh;
        });
    }

    /**
     * Record a status event on the timeline.
     */
    public function log(Booking $booking, ?BookingStatus $from, ?BookingStatus $to, ?User $actor, ?string $message, string $visibility = 'public', string $type = 'status'): BookingEvent
    {
        return $booking->events()->create([
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor?->id,
            'actor_type' => $actor === null ? 'system' : ($actor->is_staff ? 'staff' : 'user'),
            'visibility' => $visibility,
            'message' => $message,
            // Translation keys behind known sentences, so every reader sees them in their language.
            'meta' => app(TimelineMessages::class)->meta($message) ?: null,
            'created_at' => now(),
        ]);
    }

    /**
     * Add a non-status note (internal by default).
     */
    public function note(Booking $booking, User $actor, string $message, string $visibility = 'internal'): BookingEvent
    {
        return $this->log($booking, null, null, $actor, $message, $visibility, 'note');
    }
}
