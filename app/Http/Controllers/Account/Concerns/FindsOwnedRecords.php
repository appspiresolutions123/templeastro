<?php

namespace App\Http\Controllers\Account\Concerns;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;

/**
 * Devotee records are only reachable by their owner. Anything else is a plain 404
 * so record existence never leaks (REQ 05, AC 01).
 */
trait FindsOwnedRecords
{
    /**
     * Abort with 404 unless the booking belongs to the user and has been submitted.
     */
    protected function ensureOwnsBooking(User $user, Booking $booking): void
    {
        abort_unless($booking->user_id === $user->id && $booking->status !== BookingStatus::Draft, 404);
    }
}
