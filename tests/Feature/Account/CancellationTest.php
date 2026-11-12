<?php

use App\Enums\BookingStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\User;

require_once __DIR__.'/Support/BookingFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
});

/**
 * Valid cancellation form for a booking and the estimate shown to the devotee.
 *
 * @return array<string, mixed>
 */
function cancelPayload(Booking $booking, int $refundMinor, string $mode = 'cancel'): array
{
    return [
        'reason' => 'change_of_plans',
        'confirm' => true,
        'version' => $booking->version,
        'expected_refund_minor' => $refundMinor,
        'expected_mode' => $mode,
    ];
}

test('the estimate follows the accepted policy tiers', function (int $hoursAhead, int $percent, int $refund) {
    $booking = paidBookingFor($this->user, $hoursAhead);

    $this->actingAs($this->user)
        ->get("/en/account/bookings/{$booking->id}/cancel")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('account/bookings/Cancel')
            ->where('estimate.eligible', true)
            ->where('estimate.mode', 'cancel')
            ->where('estimate.percent', $percent)
            ->where('estimate.refund_minor', $refund)
            ->where('estimate.captured_minor', 350000));
})->with([
    '72 hours or more' => [80, 100, 350000],
    'between 24 and 72 hours' => [48, 50, 175000],
    'under 24 hours' => [10, 0, 0],
]);

test('cancelling a paid booking creates one refund request within the captured amount', function () {
    $booking = paidBookingFor($this->user, 80);

    $this->actingAs($this->user)
        ->post("/en/account/bookings/{$booking->id}/cancel", cancelPayload($booking, 350000))
        ->assertRedirect("/en/account/bookings/{$booking->id}");

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->cancelled_by)->toBe('user')
        ->and($booking->refunds()->count())->toBe(1)
        ->and($booking->refunds()->first()->amount_minor)->toBe(350000)
        ->and($booking->refunds()->first()->status)->toBe(RefundStatus::Requested)
        ->and($booking->refundableBalance())->toBe(0);
});

test('cancelling inside the final window creates no refund', function () {
    $booking = paidBookingFor($this->user, 10);

    $this->actingAs($this->user)->post("/en/account/bookings/{$booking->id}/cancel", cancelPayload($booking, 0));

    expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->refunds()->count())->toBe(0);
});

test('withdrawing an unpaid request costs nothing and creates no refund', function () {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create(['user_id' => $this->user->id])->fresh();

    $this->actingAs($this->user)
        ->get("/en/account/bookings/{$booking->id}/cancel")
        ->assertInertia(fn ($page) => $page->where('estimate.mode', 'withdraw')->where('estimate.refund_minor', 0));

    $this->post("/en/account/bookings/{$booking->id}/cancel", cancelPayload($booking, 0, 'withdraw'))
        ->assertRedirect("/en/account/bookings/{$booking->id}");

    expect($booking->fresh()->status)->toBe(BookingStatus::Withdrawn)
        ->and($booking->refunds()->count())->toBe(0);
});

test('a stale version is refused and the booking is unchanged', function () {
    $booking = paidBookingFor($this->user, 80);
    $payload = cancelPayload($booking, 350000);
    $booking->increment('version');

    $this->actingAs($this->user)
        ->from("/en/account/bookings/{$booking->id}/cancel")
        ->post("/en/account/bookings/{$booking->id}/cancel", $payload)
        ->assertRedirect("/en/account/bookings/{$booking->id}/cancel")
        ->assertSessionHasErrors('domain')
        ->assertSessionHas('error_code', 'VERSION_CONFLICT');

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->refunds()->count())->toBe(0);
});

test('a changed estimate must be reviewed before cancelling', function () {
    $booking = paidBookingFor($this->user, 80);
    $payload = cancelPayload($booking, 350000);

    $this->travel(10)->hours();

    $this->actingAs($this->user)
        ->post("/en/account/bookings/{$booking->id}/cancel", $payload)
        ->assertSessionHas('error_code', 'ESTIMATE_CHANGED');

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

test('explicit confirmation is required', function () {
    $booking = paidBookingFor($this->user, 80);

    $this->actingAs($this->user)
        ->post("/en/account/bookings/{$booking->id}/cancel", [...cancelPayload($booking, 350000), 'confirm' => false])
        ->assertSessionHasErrors('confirm');

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

test('a booking whose time has passed cannot be cancelled online', function () {
    $booking = paidBookingFor($this->user, 1);
    $this->travel(2)->hours();

    $this->actingAs($this->user)
        ->post("/en/account/bookings/{$booking->id}/cancel", cancelPayload($booking, 0))
        ->assertSessionHas('error_code', 'NOT_CANCELLABLE');

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});
