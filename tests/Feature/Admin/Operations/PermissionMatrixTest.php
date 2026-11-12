<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(fn () => $this->withoutVite());

/**
 * Which operations screens each role may open (server-side, not just hidden links).
 *
 * @return array<string, list<string>>
 */
function opsMatrixAllowedScreens(): array
{
    return [
        Role::SupportAgent->value => ['/admin', '/admin/bookings', '/admin/refunds', '/admin/support', '/admin/users'],
        Role::BookingOperator->value => ['/admin', '/admin/bookings', '/admin/providers', '/admin/availability', '/admin/refunds', '/admin/support'],
        Role::FinanceApprover->value => ['/admin', '/admin/bookings', '/admin/payments', '/admin/refunds'],
        Role::ContentEditor->value => ['/admin'],
        Role::Admin->value => ['/admin', '/admin/bookings', '/admin/providers', '/admin/availability', '/admin/services', '/admin/payments', '/admin/refunds', '/admin/support', '/admin/users'],
    ];
}

test('each role reaches only the operations screens its permissions allow', function (Role $role) {
    $user = User::factory()->staff($role)->create();
    $allowed = opsMatrixAllowedScreens()[$role->value];

    foreach (['/admin', '/admin/bookings', '/admin/providers', '/admin/availability', '/admin/services', '/admin/payments', '/admin/refunds', '/admin/support', '/admin/users'] as $screen) {
        $response = $this->actingAs($user)->get($screen);

        in_array($screen, $allowed, true)
            ? $response->assertOk()
            : $response->assertForbidden();
    }
})->with([
    'support agent' => [Role::SupportAgent],
    'booking operator' => [Role::BookingOperator],
    'finance approver' => [Role::FinanceApprover],
    'content editor' => [Role::ContentEditor],
    'admin' => [Role::Admin],
]);

test('non-staff accounts are forbidden on every operations screen', function () {
    $devotee = User::factory()->create();

    foreach (['/admin', '/admin/bookings', '/admin/providers', '/admin/availability', '/admin/services', '/admin/payments', '/admin/refunds', '/admin/support', '/admin/users'] as $screen) {
        $this->actingAs($devotee)->get($screen)->assertForbidden();
    }
});

test('an editor cannot open a booking or its intake', function () {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create();

    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())
        ->get("/admin/bookings/{$booking->id}")
        ->assertForbidden();
});

test('refund approval is limited to finance approvers', function (Role $role) {
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id]);
    $payment = PaymentAttempt::factory()->captured()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id]);
    $refund = $booking->refunds()->create([
        'payment_attempt_id' => $payment->id,
        'amount_minor' => 10000,
        'currency' => 'INR',
        'reason' => 'goodwill',
        'status' => 'requested',
        'idempotency_key' => (string) Str::ulid(),
    ]);

    $this->actingAs(User::factory()->staff($role)->create())
        ->post("/admin/refunds/{$refund->id}/approve")
        ->assertForbidden();

    expect(Refund::find($refund->id)->status->value)->toBe('requested');
})->with([
    'support agent' => [Role::SupportAgent],
    'booking operator' => [Role::BookingOperator],
    'content reviewer' => [Role::ContentReviewer],
]);

test('only catalog managers can change services', function (Role $role) {
    $service = Service::factory()->create();

    $this->actingAs(User::factory()->staff($role)->create())
        ->post("/admin/services/{$service->id}/status", ['status' => 'paused', 'reason' => 'Testing'])
        ->assertForbidden();

    expect($service->fresh()->status)->toBe('published');
})->with([
    'support agent' => [Role::SupportAgent],
    'booking operator' => [Role::BookingOperator],
    'finance approver' => [Role::FinanceApprover],
]);

test('operators cannot reconcile or otherwise act on gateway payments', function () {
    $booking = Booking::factory()->status(BookingStatus::AwaitingPayment)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id]);
    $payment = PaymentAttempt::factory()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id]);

    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())
        ->post("/admin/payments/{$payment->id}/reconcile")
        ->assertForbidden();
});

test('support agents and finance cannot issue offers', function (Role $role) {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create();

    $this->actingAs(User::factory()->staff($role)->create())
        ->post("/admin/bookings/{$booking->id}/offer", ['version' => $booking->version])
        ->assertForbidden();

    expect($booking->fresh()->status)->toBe(BookingStatus::UnderReview);
})->with([
    'support agent' => [Role::SupportAgent],
    'finance approver' => [Role::FinanceApprover],
]);
