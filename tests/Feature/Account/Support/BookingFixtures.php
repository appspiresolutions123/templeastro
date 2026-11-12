<?php

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\QuoteStatus;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\User;

if (! function_exists('paidBookingFor')) {
    /**
     * A confirmed, paid booking starting the given number of hours from now.
     *
     * @param  array<string, mixed>  $attributes
     */
    function paidBookingFor(User $user, int $hoursAhead = 96, array $attributes = []): Booking
    {
        $start = now()->addHours($hoursAhead)->startOfMinute();
        $slot = AvailabilitySlot::factory()->create(['starts_at' => $start, 'ends_at' => $start->copy()->addHours(2)]);

        $booking = Booking::factory()->status(BookingStatus::Confirmed)->create([
            'user_id' => $user->id,
            'scheduled_start' => $start,
            'scheduled_end' => $start->copy()->addHours(2),
            'assigned_provider_id' => $slot->provider_id,
            'slot_id' => $slot->id,
            'confirmed_at' => now(),
            ...$attributes,
        ]);

        $quote = Quote::factory()->create([
            'booking_id' => $booking->id,
            'provider_id' => $slot->provider_id,
            'slot_id' => $slot->id,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours(2),
            'base_minor' => 350000,
            'total_minor' => 350000,
            'status' => QuoteStatus::Accepted,
            'accepted_at' => now(),
            'policy_version_id' => $booking->policy_version_id,
        ]);

        $booking->update(['accepted_quote_id' => $quote->id]);
        $slot->holds()->create(['booking_id' => $booking->id, 'status' => HoldStatus::Committed]);

        PaymentAttempt::factory()->captured()->create([
            'booking_id' => $booking->id,
            'quote_id' => $quote->id,
            'amount_minor' => 350000,
        ]);

        return $booking->fresh();
    }
}
