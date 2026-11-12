<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;

require_once __DIR__.'/Support/BookingFixtures.php';

beforeEach(function () {
    $this->withoutVite();
});

test('a first-time devotee sees the empty state', function () {
    $this->actingAs(User::factory()->create())
        ->get('/en/account')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('account/Dashboard')->where('counts.bookings', 0)->has('actionRequired', 0)->has('upcoming', 0));
});

test('action-required bookings come first and other users\' bookings never appear', function () {
    $user = User::factory()->create();
    $offer = Booking::factory()->status(BookingStatus::OfferIssued)->create(['user_id' => $user->id]);
    $paidException = Booking::factory()->status(BookingStatus::PaidNeedsResolution)->create(['user_id' => $user->id]);
    $confirmed = paidBookingFor($user, 96);
    Booking::factory()->status(BookingStatus::OfferIssued)->create();

    $this->actingAs($user)
        ->get('/en/account')
        ->assertInertia(fn ($page) => $page
            ->has('actionRequired', 2)
            ->where('actionRequired', fn ($items) => collect($items)->pluck('id')->sort()->values()->all() === collect([$offer->id, $paidException->id])->sort()->values()->all())
            ->where('nextBooking.id', $confirmed->id)
            ->has('upcoming', 0)
            ->where('counts.action', 2)
            ->where('counts.upcoming', 1));
});
