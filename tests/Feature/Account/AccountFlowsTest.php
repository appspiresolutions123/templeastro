<?php

use App\Enums\BookingStatus;
use App\Enums\QuoteStatus;
use App\Models\Booking;
use App\Models\Participant;
use App\Models\Quote;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
});

test('saving a family member from an add link returns to the plain list so the form does not reopen', function () {
    $this->actingAs($this->user)
        ->from('/en/account/participants?new=1')
        ->post('/en/account/participants', [
            'display_name' => 'Lakshmi',
            'relation' => 'Parent',
            'birth_date' => '1960-02-14',
            'birth_time_certainty' => 'unknown',
            'permission' => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/en/account/participants');

    $participant = Participant::sole();

    $this->actingAs($this->user)
        ->from("/en/account/participants?edit={$participant->id}")
        ->put("/en/account/participants/{$participant->id}", [
            'display_name' => 'Lakshmi Devi',
            'birth_time_certainty' => 'unknown',
            'permission' => true,
        ])
        ->assertRedirect('/en/account/participants');

    expect($participant->refresh()->display_name)->toBe('Lakshmi Devi');
});

test('a devotee can decline an offer by withdrawing the request at no cost', function () {
    $booking = Booking::factory()->status(BookingStatus::OfferIssued)->create(['user_id' => $this->user->id]);
    Quote::factory()->create(['booking_id' => $booking->id, 'status' => QuoteStatus::Issued, 'expires_at' => now()->addDays(2)]);
    $booking->refresh();

    $this->actingAs($this->user)->get("/en/account/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('actions.can_cancel', true)
            ->where('actions.cancel_mode', 'withdraw'));

    $this->post("/en/account/bookings/{$booking->id}/cancel", [
        'reason' => 'change_of_plans',
        'confirm' => true,
        'version' => $booking->version,
        'expected_refund_minor' => 0,
        'expected_mode' => 'withdraw',
    ])->assertRedirect("/en/account/bookings/{$booking->id}");

    expect($booking->fresh()->status)->toBe(BookingStatus::Withdrawn)
        ->and($booking->refunds()->count())->toBe(0);
});
