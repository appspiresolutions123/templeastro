<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\PaymentEvent;
use App\Models\Quote;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function opsFinBooking(BookingStatus $status): array
{
    $booking = Booking::factory()->status($status)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'status' => 'accepted']);
    $booking->update(['accepted_quote_id' => $quote->id]);

    return [$booking, $quote];
}

test('booking operators cannot open the payment ledger', function () {
    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())
        ->get('/admin/payments')
        ->assertForbidden();
});

test('finance sees ledger totals and the exceptions tab', function () {
    [$healthy, $healthyQuote] = opsFinBooking(BookingStatus::Confirmed);
    PaymentAttempt::factory()->captured()->create(['booking_id' => $healthy->id, 'quote_id' => $healthyQuote->id, 'amount_minor' => 500000]);

    [$late, $lateQuote] = opsFinBooking(BookingStatus::PaidNeedsResolution);
    $lateCapture = PaymentAttempt::factory()->captured()->create(['booking_id' => $late->id, 'quote_id' => $lateQuote->id, 'amount_minor' => 300000]);

    [$waiting, $waitingQuote] = opsFinBooking(BookingStatus::AwaitingPayment);
    $stale = PaymentAttempt::factory()->create(['booking_id' => $waiting->id, 'quote_id' => $waitingQuote->id, 'created_at' => now()->subMinutes(40)]);

    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->get('/admin/payments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/payments/Index')
            ->where('totals.captured_minor', 800000)
            ->where('exceptionCount', 2)
            ->has('payments.data', 3));

    $this->actingAs($finance)->get('/admin/payments?tab=exceptions')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments.data', 2)
            ->where('payments.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$lateCapture->id, $stale->id])->sort()->values()->all()));
});

test('finance can reconcile a pending attempt from a verified gateway event', function () {
    [$booking, $quote] = opsFinBooking(BookingStatus::AwaitingPayment);
    $attempt = PaymentAttempt::factory()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id, 'amount_minor' => $quote->total_minor]);

    PaymentEvent::create([
        'gateway' => 'sandbox',
        'event_id' => 'evt_unprocessed',
        'type' => 'payment.captured',
        'payment_attempt_id' => $attempt->id,
        'payload' => ['order_id' => $attempt->gateway_order_id, 'payment_id' => 'pay_reconciled', 'method' => 'upi'],
        'signature_valid' => true,
    ]);

    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->post("/admin/payments/{$attempt->id}/reconcile")->assertRedirect();

    expect($attempt->refresh()->status)->toBe(PaymentStatus::Captured)
        ->and($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and(AuditEvent::where('action', 'payment.reconciled')->where('actor_id', $finance->id)->exists())->toBeTrue();
});

test('payment detail never exposes editable amounts and hides sensitive payload keys', function () {
    [$booking, $quote] = opsFinBooking(BookingStatus::Confirmed);
    $attempt = PaymentAttempt::factory()->captured()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id]);
    PaymentEvent::create([
        'gateway' => 'sandbox',
        'event_id' => 'evt_card',
        'type' => 'payment.captured',
        'payment_attempt_id' => $attempt->id,
        'payload' => ['order_id' => $attempt->gateway_order_id, 'card_number' => '4111111111111111'],
        'signature_valid' => true,
        'outcome' => 'confirmed',
    ]);

    $this->actingAs(User::factory()->staff(Role::FinanceApprover)->create())
        ->get("/admin/payments/{$attempt->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/payments/Show')
            ->where('payment.is_final', true)
            ->where('events.0.payload', ['order_id' => $attempt->gateway_order_id]));
});
