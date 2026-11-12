<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function reconPayment(bool $captured = true, int $amount = 500000): PaymentAttempt
{
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'total_minor' => $amount]);
    $factory = PaymentAttempt::factory();

    return ($captured ? $factory->captured() : $factory)->create(['booking_id' => $booking->id, 'quote_id' => $quote->id, 'amount_minor' => $amount]);
}

test('finance marks a captured payment reconciled with a settlement reference', function () {
    $payment = reconPayment();
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->post("/admin/payments/{$payment->id}/mark-reconciled", ['settlement_reference' => ''])
        ->assertSessionHasErrors('settlement_reference');

    $this->actingAs($finance)->post("/admin/payments/{$payment->id}/mark-reconciled", [
        'settlement_reference' => 'SETL-2026-11-04',
        'note' => 'Matched to Razorpay settlement',
    ])->assertSessionHasNoErrors();

    $payment->refresh();
    expect($payment->reconciled_at)->not->toBeNull()
        ->and($payment->reconciled_by)->toBe($finance->id)
        ->and($payment->settlement_reference)->toBe('SETL-2026-11-04')
        ->and(AuditEvent::where('action', 'payment.marked_reconciled')->where('actor_id', $finance->id)->exists())->toBeTrue();

    $this->actingAs($finance)->post("/admin/payments/{$payment->id}/mark-reconciled", ['settlement_reference' => 'AGAIN'])
        ->assertSessionHasErrors('domain');
});

test('only captured payments can be reconciled', function () {
    $payment = reconPayment(captured: false);

    $this->actingAs(User::factory()->staff(Role::FinanceApprover)->create())
        ->post("/admin/payments/{$payment->id}/mark-reconciled", ['settlement_reference' => 'SETL-1'])
        ->assertSessionHasErrors('domain');

    expect($payment->refresh()->reconciled_at)->toBeNull();
});

test('admins with ledger access but no finance role cannot mark reconciliation', function () {
    $payment = reconPayment();

    $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->post("/admin/payments/{$payment->id}/mark-reconciled", ['settlement_reference' => 'SETL-1'])
        ->assertForbidden();

    $this->actingAs(User::factory()->staff(Role::SuperAdmin)->create())
        ->post("/admin/payments/{$payment->id}/mark-reconciled", ['settlement_reference' => 'SETL-1'])
        ->assertSessionHasNoErrors();

    expect($payment->refresh()->reconciled_at)->not->toBeNull();
});

test('the ledger filters by reconciliation', function () {
    $done = reconPayment();
    $done->forceFill(['reconciled_at' => now(), 'settlement_reference' => 'S1'])->save();
    $open = reconPayment();
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->get('/admin/payments?reconciled=yes')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.reconciled', 'yes')
            ->where('canReconcile', true)
            ->has('payments.data', 1)
            ->where('payments.data.0.id', $done->id)
            ->where('payments.data.0.reconciled', true));

    $this->actingAs($finance)->get('/admin/payments?reconciled=no')
        ->assertInertia(fn (Assert $page) => $page->has('payments.data', 1)->where('payments.data.0.id', $open->id));
});

test('the payments export streams safe columns only and is audited', function () {
    $payment = reconPayment();
    $payment->forceFill(['gateway_payment_id' => '+cmd|calc'])->save();
    $customer = $payment->booking->user;
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->get('/admin/payments/export')->assertSessionHasErrors('purpose');

    $response = $this->actingAs($finance)->get('/admin/payments/export?status=captured&purpose=Settlement+review');
    $response->assertOk();
    $csv = $response->streamedContent();
    $lines = array_values(array_filter(explode("\n", $csv)));

    expect($lines[0])->toBe('reference,booking_reference,amount,currency,status,method,gateway,gateway_order_id,gateway_payment_id,captured_at,reconciled,reconciled_at,settlement_reference')
        ->and($csv)->toContain($payment->id)
        ->and($csv)->toContain($payment->booking->reference)
        ->and($csv)->toContain('5000.00')
        ->and($csv)->toContain("'+cmd|calc")
        ->and($csv)->not->toContain($customer->email)
        ->and($csv)->not->toContain($customer->name)
        ->and(AuditEvent::where('action', 'payments.exported')->where('reason', 'Settlement review')->exists())->toBeTrue();
});

test('booking operators cannot export the ledger', function () {
    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())
        ->get('/admin/payments/export?purpose=Looking+around')
        ->assertForbidden();
});
