<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Provider;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bookings\QuoteService;
use App\Services\Payments\SandboxGateway;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Setting::create(['group' => 'feature', 'key' => 'feature.paid_checkout', 'value' => true]);
});

/**
 * A booking owned by a fresh devotee with an issued exact offer.
 */
function bookingWithOffer(?AvailabilitySlot $slot = null, int $base = 350000): Booking
{
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create();

    app(QuoteService::class)->issue($booking, [
        'provider_id' => $slot?->provider_id ?? Provider::factory()->create()->id,
        'slot_id' => $slot?->id,
        'starts_at' => now()->addDays(7)->toDateTimeString(),
        'base_minor' => $base,
        'materials_minor' => 50000,
    ], User::factory()->staff(Role::BookingOperator)->create());

    return $booking->refresh();
}

function acceptAndPay(Booking $booking): TestResponse
{
    return test()->actingAs($booking->user)->post("/en/checkout/{$booking->id}", [
        'quote_id' => $booking->openQuote()?->id ?? $booking->accepted_quote_id,
        'accept' => true,
    ]);
}

function sandboxEvent(string $eventId, string $type, PaymentAttempt $attempt, ?string $signature = null): TestResponse
{
    $raw = (string) json_encode(['event_id' => $eventId, 'type' => $type, 'payload' => ['order_id' => $attempt->gateway_order_id, 'payment_id' => 'pay_'.$eventId, 'method' => 'upi']]);

    return test()->call('POST', '/webhooks/payments/sandbox', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SANDBOX_SIGNATURE' => $signature ?? SandboxGateway::sign($raw),
    ], $raw);
}

test('checkout pages are private to the booking owner', function () {
    $booking = bookingWithOffer();
    $stranger = User::factory()->create();

    $this->get("/en/checkout/{$booking->id}")->assertRedirect();

    $this->actingAs($stranger)->get("/en/checkout/{$booking->id}")->assertNotFound();
    $this->actingAs($stranger)->get("/en/checkout/{$booking->id}/return")->assertNotFound();
    $this->actingAs($stranger)->post("/en/checkout/{$booking->id}", ['quote_id' => $booking->openQuote()->id, 'accept' => true])->assertNotFound();

    expect($booking->refresh()->status)->toBe(BookingStatus::OfferIssued);
});

test('the owner sees the itemised offer with its policy', function () {
    $booking = bookingWithOffer();

    $this->actingAs($booking->user)->get("/en/checkout/{$booking->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('booking/Checkout')
            ->where('state', 'offer')
            ->where('quote.total_minor', 400000)
            ->has('quote.lines', 2)
            ->where('paidCheckoutEnabled', true));
});

test('accepting the offer starts one hosted checkout and redirects to the gateway', function () {
    $booking = bookingWithOffer();

    acceptAndPay($booking)->assertRedirectContains('/sandbox-gateway/order_');

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::AwaitingPayment)
        ->and($booking->payments()->count())->toBe(1)
        ->and($booking->payments()->first()->amount_minor)->toBe(400000);

    $this->get("/en/checkout/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('state', 'pending'));

    acceptAndPay($booking->refresh())->assertRedirectContains('/sandbox-gateway/');

    expect($booking->payments()->count())->toBe(1);
});

test('acceptance is required and a stale offer cannot be paid', function () {
    $booking = bookingWithOffer();

    $this->actingAs($booking->user)->post("/en/checkout/{$booking->id}", ['quote_id' => $booking->openQuote()->id])
        ->assertSessionHasErrors('accept');

    $this->actingAs($booking->user)->post("/en/checkout/{$booking->id}", ['quote_id' => 999999, 'accept' => true])
        ->assertSessionHasErrors('domain');

    expect($booking->refresh()->status)->toBe(BookingStatus::OfferIssued)
        ->and($booking->payments()->count())->toBe(0);
});

test('paid checkout can be switched off without charging anyone', function () {
    Setting::where('key', 'feature.paid_checkout')->first()->update(['value' => false]);
    $booking = bookingWithOffer();

    $this->actingAs($booking->user)->get("/en/checkout/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('paidCheckoutEnabled', false));

    acceptAndPay($booking)->assertSessionHasErrors('domain');

    expect($booking->refresh()->payments()->count())->toBe(0)
        ->and($booking->status)->toBe(BookingStatus::OfferIssued);
});

test('the return page never confirms without a verified capture', function () {
    $booking = bookingWithOffer();
    acceptAndPay($booking);

    $this->get("/en/checkout/{$booking->id}/return?status=success&paid=1")
        ->assertInertia(fn (Assert $page) => $page->component('booking/CheckoutReturn')->where('state', 'pending')
            ->where('booking.receipt_url', null)
            ->where('booking.calendar_url', null));

    expect($booking->refresh()->status)->toBe(BookingStatus::AwaitingPayment);
});

test('a signed capture confirms once; replays and forged events are ignored', function () {
    $booking = bookingWithOffer();
    acceptAndPay($booking);
    $attempt = $booking->payments()->first();

    sandboxEvent('evt_forged', 'payment.captured', $attempt, 'not-a-signature')->assertStatus(400);
    expect($booking->refresh()->status)->toBe(BookingStatus::AwaitingPayment);

    sandboxEvent('evt_capture', 'payment.captured', $attempt)->assertOk()->assertJson(['outcome' => 'confirmed']);
    sandboxEvent('evt_capture', 'payment.captured', $attempt)->assertOk();

    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->events()->where('to_status', BookingStatus::Confirmed)->count())->toBe(1);

    $this->actingAs($booking->user)->get("/en/checkout/{$booking->id}/return")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'success')
            ->where('booking.receipt_url', route('account.bookings.receipt', ['booking' => $booking->id]))
            ->where('booking.calendar_url', route('account.bookings.calendar', ['booking' => $booking->id])));

    $this->get("/en/checkout/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('state', 'paid'));
});

test('a failed payment can be retried while the offer is valid', function () {
    $booking = bookingWithOffer();
    acceptAndPay($booking);

    sandboxEvent('evt_fail', 'payment.failed', $booking->payments()->first())->assertOk();

    $this->actingAs($booking->user)->get("/en/checkout/{$booking->id}/return")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'failed')->where('canRetry', true));

    acceptAndPay($booking->refresh())->assertRedirectContains('/sandbox-gateway/');

    expect($booking->payments()->count())->toBe(2);
});

test('only one of two devotees competing for a single-capacity slot can confirm', function () {
    $slot = AvailabilitySlot::factory()->create(['capacity' => 1]);
    $first = bookingWithOffer($slot);
    $second = bookingWithOffer($slot);

    acceptAndPay($first)->assertRedirectContains('/sandbox-gateway/');
    acceptAndPay($second)->assertSessionHasErrors('domain');

    expect($second->refresh()->payments()->count())->toBe(0);

    sandboxEvent('evt_first', 'payment.captured', $first->payments()->first())->assertOk();

    expect($first->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($second->refresh()->status)->not->toBe(BookingStatus::Confirmed);
});

test('a late capture after the hold expired and the slot was taken needs resolution and blocks further payment', function () {
    $slot = AvailabilitySlot::factory()->create(['capacity' => 1]);
    $late = bookingWithOffer($slot);
    acceptAndPay($late);
    $lateAttempt = $late->payments()->first();

    $this->travel(11)->minutes();

    $winner = bookingWithOffer($slot);
    acceptAndPay($winner)->assertRedirectContains('/sandbox-gateway/');
    sandboxEvent('evt_winner', 'payment.captured', $winner->payments()->first())->assertOk();

    sandboxEvent('evt_late', 'payment.captured', $lateAttempt)->assertOk()->assertJson(['outcome' => 'paid_needs_resolution']);

    expect($winner->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($late->refresh()->status)->toBe(BookingStatus::PaidNeedsResolution);

    $this->actingAs($late->user)->get("/en/checkout/{$late->id}/return")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'needs_resolution'));

    $this->get("/en/checkout/{$late->id}")->assertInertia(fn (Assert $page) => $page->where('state', 'needs_resolution'));

    acceptAndPay($late)->assertSessionHasErrors('domain');

    expect($late->payments()->count())->toBe(1)
        ->and($lateAttempt->refresh()->status)->toBe(PaymentStatus::Captured);
});

test('the accepted amount stays fixed when the service price changes later', function () {
    $booking = bookingWithOffer();
    acceptAndPay($booking);

    $booking->service->update(['price_minor' => 990000]);
    $booking->payments()->first()->update(['status' => PaymentStatus::Failed]);

    $this->actingAs($booking->user)->get("/en/checkout/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'awaiting_payment')->where('quote.total_minor', 400000));

    acceptAndPay($booking->refresh());

    expect($booking->payments()->first()->amount_minor)->toBe(400000);
});
