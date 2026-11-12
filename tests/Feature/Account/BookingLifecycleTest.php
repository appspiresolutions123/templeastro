<?php

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\QuoteStatus;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Quote;
use App\Models\User;

require_once __DIR__.'/Support/BookingFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
});

/**
 * Move a paid booking into "reschedule requested" with an issued proposal on a new slot.
 *
 * @return array{0: Booking, 1: Quote, 2: AvailabilitySlot}
 */
function bookingWithProposal(User $user): array
{
    $booking = paidBookingFor($user, 120);
    $booking->update(['status' => BookingStatus::RescheduleRequested]);

    $start = now()->addDays(8)->startOfHour();
    $slot = AvailabilitySlot::factory()->create(['provider_id' => $booking->assigned_provider_id, 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(2)]);
    $proposal = Quote::factory()->create([
        'booking_id' => $booking->id,
        'version' => 2,
        'provider_id' => $booking->assigned_provider_id,
        'slot_id' => $slot->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHours(2),
        'status' => QuoteStatus::Issued,
        'expires_at' => now()->addDay(),
    ]);

    return [$booking->fresh(), $proposal, $slot];
}

test('a confirmed booking more than 24 hours away can request a new time and keeps the original', function () {
    $booking = paidBookingFor($this->user, 96);
    $originalStart = $booking->scheduled_start->toIso8601String();

    $this->actingAs($this->user)
        ->post("/en/account/bookings/{$booking->id}/reschedule", [
            'preferred_date' => now('Asia/Kolkata')->addDays(10)->toDateString(),
            'preferred_window' => 'evening',
            'note' => 'Family travelling',
            'confirm' => true,
            'version' => $booking->version,
        ])
        ->assertRedirect("/en/account/bookings/{$booking->id}");

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::RescheduleRequested)
        ->and($booking->scheduled_start->toIso8601String())->toBe($originalStart)
        ->and($booking->holds()->where('status', HoldStatus::Committed)->count())->toBe(1);
});

test('reschedule requests close 24 hours before the appointment', function () {
    $booking = paidBookingFor($this->user, 20);

    $this->actingAs($this->user)
        ->get("/en/account/bookings/{$booking->id}/reschedule")
        ->assertInertia(fn ($page) => $page->component('account/bookings/Reschedule')->where('eligible', false));

    $this->post("/en/account/bookings/{$booking->id}/reschedule", [
        'preferred_date' => now('Asia/Kolkata')->addDays(10)->toDateString(),
        'preferred_window' => 'morning',
        'confirm' => true,
        'version' => $booking->version,
    ])->assertSessionHas('error_code', 'NOT_RESCHEDULABLE');

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

test('only confirmed bookings can request a new time', function () {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create(['user_id' => $this->user->id])->fresh();

    $this->actingAs($this->user)->post("/en/account/bookings/{$booking->id}/reschedule", [
        'preferred_date' => now('Asia/Kolkata')->addDays(10)->toDateString(),
        'preferred_window' => 'morning',
        'confirm' => true,
        'version' => $booking->version,
    ])->assertSessionHas('error_code', 'INVALID_TRANSITION');

    expect($booking->fresh()->status)->toBe(BookingStatus::UnderReview);
});

test('accepting a proposed time moves the booking and releases the original slot', function () {
    [$booking, $proposal, $slot] = bookingWithProposal($this->user);
    $originalSlotId = $booking->slot_id;

    $this->actingAs($this->user)
        ->get("/en/account/bookings/{$booking->id}")
        ->assertInertia(fn ($page) => $page->where('rescheduleProposal.id', $proposal->id)->where('booking.needs_action', true));

    $this->post("/en/account/bookings/{$booking->id}/reschedule/accept", ['quote_id' => $proposal->id])
        ->assertRedirect("/en/account/bookings/{$booking->id}");

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->accepted_quote_id)->toBe($proposal->id)
        ->and($booking->scheduled_start->equalTo($proposal->starts_at))->toBeTrue()
        ->and($booking->holds()->where('availability_slot_id', $originalSlotId)->value('status'))->toBe(HoldStatus::Released)
        ->and($booking->holds()->where('availability_slot_id', $slot->id)->value('status'))->toBe(HoldStatus::Committed);
});

test('when the proposed time is taken the original appointment is kept and the devotee is told', function () {
    [$booking, $proposal, $slot] = bookingWithProposal($this->user);
    $originalStart = $booking->scheduled_start->toIso8601String();
    $originalQuote = $booking->accepted_quote_id;

    $slot->holds()->create(['booking_id' => Booking::factory()->create()->id, 'status' => HoldStatus::Committed]);

    $this->actingAs($this->user)
        ->from("/en/account/bookings/{$booking->id}")
        ->post("/en/account/bookings/{$booking->id}/reschedule/accept", ['quote_id' => $proposal->id])
        ->assertRedirect("/en/account/bookings/{$booking->id}")
        ->assertSessionHas('error_code', 'SLOT_UNAVAILABLE');

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->scheduled_start->toIso8601String())->toBe($originalStart)
        ->and($booking->accepted_quote_id)->toBe($originalQuote)
        ->and($booking->holds()->where('status', HoldStatus::Committed)->count())->toBe(1)
        ->and($proposal->fresh()->status)->toBe(QuoteStatus::Expired);
});

test('a proposal from another booking cannot be accepted', function () {
    [$booking] = bookingWithProposal($this->user);
    $foreign = Quote::factory()->create(['status' => QuoteStatus::Issued]);

    $this->actingAs($this->user)
        ->post("/en/account/bookings/{$booking->id}/reschedule/accept", ['quote_id' => $foreign->id])
        ->assertNotFound();
});

test('meeting access appears only inside the window before the start', function () {
    $booking = paidBookingFor($this->user, 5, ['mode' => 'online', 'meeting_url' => 'https://meet.example/abc', 'meeting_instructions' => 'Join 5 minutes early']);

    $this->actingAs($this->user)
        ->get("/en/account/bookings/{$booking->id}")
        ->assertInertia(fn ($page) => $page->where('meeting.state', 'not_yet')->where('meeting.url', null))
        ->assertDontSee('https://meet.example/abc');

    $this->travel(4)->hours();

    $this->get("/en/account/bookings/{$booking->id}")
        ->assertInertia(fn ($page) => $page->where('meeting.state', 'open')->where('meeting.url', 'https://meet.example/abc')->where('meeting.instructions', 'Join 5 minutes early'));

    $this->travel(4)->hours();

    $this->get("/en/account/bookings/{$booking->id}")
        ->assertInertia(fn ($page) => $page->where('meeting.state', 'ended')->where('meeting.url', null));
});

test('replying to a clarification request returns the booking to review with a public message', function () {
    $booking = Booking::factory()->status(BookingStatus::AwaitingClarification)->create([
        'user_id' => $this->user->id,
        'clarification_request' => 'Which direction does the main door face?',
    ])->fresh();

    $this->actingAs($this->user)
        ->post("/en/account/bookings/{$booking->id}/clarification", ['message' => 'It faces east.', 'version' => $booking->version])
        ->assertRedirect("/en/account/bookings/{$booking->id}");

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::UnderReview)
        ->and($booking->events()->where('type', 'message')->where('visibility', 'public')->value('message'))->toBe('It faces east.');
});

test('a clarification reply is refused when no detail is awaited', function () {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create(['user_id' => $this->user->id])->fresh();

    $this->actingAs($this->user)
        ->post("/en/account/bookings/{$booking->id}/clarification", ['message' => 'Hello', 'version' => $booking->version])
        ->assertSessionHas('error_code', 'INVALID_TRANSITION');

    expect($booking->events()->where('type', 'message')->exists())->toBeFalse();
});

test('the booking list groups by tab and domain', function () {
    paidBookingFor($this->user, 96);
    Booking::factory()->status(BookingStatus::OfferIssued)->create(['user_id' => $this->user->id]);
    Booking::factory()->status(BookingStatus::Completed)->create(['user_id' => $this->user->id]);
    Booking::factory()->status(BookingStatus::Draft)->create(['user_id' => $this->user->id]);
    Booking::factory()->status(BookingStatus::Confirmed)->create();

    $this->actingAs($this->user)
        ->get('/en/account/bookings')
        ->assertInertia(fn ($page) => $page
            ->component('account/bookings/Index')
            ->where('counts.upcoming', 2)
            ->where('counts.action', 1)
            ->where('counts.past', 1)
            ->has('bookings.data', 2));

    $this->get('/en/account/bookings?tab=action')
        ->assertInertia(fn ($page) => $page->has('bookings.data', 1)->where('bookings.data.0.next_action.kind', 'checkout'));
});

test('the receipt exists only after a captured payment', function () {
    $paid = paidBookingFor($this->user, 96);
    $unpaid = Booking::factory()->status(BookingStatus::OfferIssued)->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)
        ->get("/en/account/bookings/{$paid->id}/receipt")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('account/bookings/Receipt')->where('merchant.name', 'Temple Astro (demo)')->where('payment.amount_minor', 350000));

    $this->get("/en/account/bookings/{$unpaid->id}/receipt")->assertNotFound();
});
