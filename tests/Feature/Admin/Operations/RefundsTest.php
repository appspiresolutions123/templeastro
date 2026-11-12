<?php

use App\Enums\BookingStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\User;
use App\Services\Payments\RefundService;

beforeEach(fn () => $this->withoutVite());

function opsFinPaidBooking(int $amount = 400000): Booking
{
    $booking = Booking::factory()->status(BookingStatus::Cancelled)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'total_minor' => $amount, 'base_minor' => $amount]);
    PaymentAttempt::factory()->captured()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id, 'amount_minor' => $amount]);

    return $booking;
}

function opsFinRefund(User $requester, int $amount = 100000, ?string $detail = null): Refund
{
    return app(RefundService::class)->request(opsFinPaidBooking(), $amount, 'provider_cancellation', $requester, $detail);
}

test('a finance approver cannot approve a refund they requested', function () {
    $finance = User::factory()->staff(Role::FinanceApprover, Role::BookingOperator)->create();
    $refund = opsFinRefund($finance);

    $this->actingAs($finance)
        ->from("/admin/refunds/{$refund->id}")
        ->post("/admin/refunds/{$refund->id}/approve")
        ->assertRedirect("/admin/refunds/{$refund->id}")
        ->assertSessionHasErrors('domain');

    expect($refund->refresh()->status)->toBe(RefundStatus::Requested)
        ->and(AuditEvent::where('action', 'refund.self_approval_blocked')->where('actor_id', $finance->id)->exists())->toBeTrue();
});

test('refund requests can never exceed the remaining captured balance', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $booking = opsFinPaidBooking(400000);

    app(RefundService::class)->request($booking, 300000, 'partial', $operator);

    expect(fn () => app(RefundService::class)->request($booking, 150000, 'over', $operator))
        ->toThrow(DomainRuleException::class)
        ->and($booking->refunds()->count())->toBe(1);
});

test('another finance approver approves and the refund succeeds', function () {
    $refund = opsFinRefund(User::factory()->staff(Role::BookingOperator)->create());
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->post("/admin/refunds/{$refund->id}/approve", ['note' => 'Provider cancelled'])->assertRedirect();

    $refund->refresh();
    expect($refund->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->approved_by)->toBe($finance->id)
        ->and($refund->gateway_refund_id)->not->toBeNull();
});

test('rejecting a refund requires a note', function () {
    $refund = opsFinRefund(User::factory()->staff(Role::BookingOperator)->create());
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->post("/admin/refunds/{$refund->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
    expect($refund->refresh()->status)->toBe(RefundStatus::Requested);

    $this->actingAs($finance)->post("/admin/refunds/{$refund->id}/reject", ['note' => 'Duplicate request'])->assertSessionHasNoErrors();
    expect($refund->refresh()->status)->toBe(RefundStatus::Rejected);
});

test('a failed refund is retried with the same record', function () {
    $refund = opsFinRefund(User::factory()->staff(Role::BookingOperator)->create(), 100000, '[simulate-failure]');
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->post("/admin/refunds/{$refund->id}/approve")->assertRedirect();
    expect($refund->refresh()->status)->toBe(RefundStatus::Failed);

    $refund->update(['reason_detail' => 'Gateway issue resolved']);

    $this->actingAs($finance)->post("/admin/refunds/{$refund->id}/retry")->assertRedirect();

    $refund->refresh();
    expect($refund->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->attempts)->toBe(2)
        ->and(Refund::count())->toBe(1)
        ->and(AuditEvent::where('action', 'refund.retried')->exists())->toBeTrue();
});

test('support agents can follow refunds but cannot approve them', function () {
    $refund = opsFinRefund(User::factory()->staff(Role::BookingOperator)->create());
    $support = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($support)->get('/admin/refunds')->assertOk();
    $this->actingAs($support)->get("/admin/refunds/{$refund->id}")->assertOk();
    $this->actingAs($support)->post("/admin/refunds/{$refund->id}/approve")->assertForbidden();

    expect($refund->refresh()->status)->toBe(RefundStatus::Requested);
});

test('content editors cannot see the refund queue', function () {
    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())->get('/admin/refunds')->assertForbidden();
});
