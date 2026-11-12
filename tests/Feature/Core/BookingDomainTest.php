<?php

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use App\Services\Bookings\BookingRequestService;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Bookings\CapacityService;
use App\Services\Bookings\QuoteService;
use App\Services\Payments\PaymentService;

function offerReadyBooking(?AvailabilitySlot $slot = null): Booking
{
    $provider = $slot?->provider ?? Provider::factory()->create();
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create();
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    app(QuoteService::class)->issue($booking, [
        'provider_id' => $provider->id,
        'slot_id' => $slot?->id,
        'starts_at' => now()->addDays(7)->toDateTimeString(),
        'base_minor' => 350000,
        'materials_minor' => 50000,
    ], $operator);

    return $booking->refresh();
}

test('a request is submitted once per submission key', function () {
    $user = User::factory()->create();
    $service = Service::factory()->create(['lead_time_hours' => 24]);
    $draft = [
        'mode' => 'online',
        'preferred_date' => now()->addDays(5)->toDateString(),
        'preferred_window' => 'morning',
        'contact_name' => 'Ananya',
        'intake' => ['purpose' => 'Gratitude'],
    ];

    $first = app(BookingRequestService::class)->submit($user, $service, $draft, 'key-123');
    $second = app(BookingRequestService::class)->submit($user, $service, $draft, 'key-123');

    expect($second->id)->toBe($first->id)
        ->and($first->status)->toBe(BookingStatus::Submitted)
        ->and(Booking::count())->toBe(1);
});

test('a request inside the lead time is refused', function () {
    $service = Service::factory()->create(['lead_time_hours' => 72]);

    app(BookingRequestService::class)->submit(User::factory()->create(), $service, [
        'mode' => 'home',
        'preferred_date' => now()->addDay()->toDateString(),
        'preferred_window' => 'morning',
        'contact_name' => 'Ravi',
        'intake' => [],
    ], 'key-lead');
})->throws(DomainRuleException::class);

test('stale versions cannot overwrite a newer booking state', function () {
    $booking = Booking::factory()->status(BookingStatus::Submitted)->create();

    app(BookingWorkflow::class)->transition($booking, BookingStatus::UnderReview, null, null, [], $booking->version);
    app(BookingWorkflow::class)->transition($booking, BookingStatus::Rejected, null, null, [], 1);
})->throws(DomainRuleException::class, 'changed while you were working');

test('invalid transitions are rejected', function () {
    $booking = Booking::factory()->status(BookingStatus::Submitted)->create();

    app(BookingWorkflow::class)->transition($booking, BookingStatus::Completed);
})->throws(DomainRuleException::class);

test('issuing a new offer supersedes the previous one and totals are itemised', function () {
    $booking = offerReadyBooking();

    expect($booking->status)->toBe(BookingStatus::OfferIssued)
        ->and($booking->openQuote()->total_minor)->toBe(400000);

    app(QuoteService::class)->issue($booking, [
        'provider_id' => $booking->openQuote()->provider_id,
        'starts_at' => now()->addDays(8)->toDateTimeString(),
        'base_minor' => 300000,
    ], User::factory()->staff(Role::BookingOperator)->create());

    expect($booking->quotes()->where('status', QuoteStatus::Superseded)->count())->toBe(1)
        ->and($booking->openQuote()->version)->toBe(2);
});

test('only one of two bookings can capture the same single-capacity slot', function () {
    $slot = AvailabilitySlot::factory()->create(['capacity' => 1]);
    $first = offerReadyBooking($slot);
    $second = offerReadyBooking($slot);

    foreach ([$first, $second] as $booking) {
        app(QuoteService::class)->accept($booking, $booking->openQuote(), $booking->user);
    }

    app(PaymentService::class)->startCheckout($first->refresh(), $first->user);

    expect(fn () => app(PaymentService::class)->startCheckout($second->refresh(), $second->user))
        ->toThrow(DomainRuleException::class);

    $attempt = $first->payments()->first();
    app(PaymentService::class)->handleEvent('evt_1', 'payment.captured', ['order_id' => $attempt->gateway_order_id, 'payment_id' => 'pay_1'], true);

    expect($first->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($slot->holds()->where('status', HoldStatus::Committed)->count())->toBe(1);
});

test('payment events are idempotent and unsigned events have no effect', function () {
    $booking = offerReadyBooking();
    app(QuoteService::class)->accept($booking, $booking->openQuote(), $booking->user);
    app(PaymentService::class)->startCheckout($booking->refresh(), $booking->user);
    $attempt = $booking->payments()->first();

    app(PaymentService::class)->handleEvent('evt_forged', 'payment.captured', ['order_id' => $attempt->gateway_order_id], false);
    expect($attempt->refresh()->status)->toBe(PaymentStatus::Pending)
        ->and($booking->refresh()->status)->toBe(BookingStatus::AwaitingPayment);

    app(PaymentService::class)->handleEvent('evt_ok', 'payment.captured', ['order_id' => $attempt->gateway_order_id], true);
    app(PaymentService::class)->handleEvent('evt_ok', 'payment.captured', ['order_id' => $attempt->gateway_order_id], true);

    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->events()->where('to_status', BookingStatus::Confirmed)->count())->toBe(1);
});

test('a late capture after the slot was taken becomes paid needs resolution', function () {
    $slot = AvailabilitySlot::factory()->create(['capacity' => 1]);
    $late = offerReadyBooking($slot);
    app(QuoteService::class)->accept($late, $late->openQuote(), $late->user);
    app(PaymentService::class)->startCheckout($late->refresh(), $late->user);
    $lateAttempt = $late->payments()->first();

    $lateAttempt->hold->update(['expires_at' => now()->subMinute()]);

    $winner = offerReadyBooking($slot);
    app(QuoteService::class)->accept($winner, $winner->openQuote(), $winner->user);
    app(PaymentService::class)->startCheckout($winner->refresh(), $winner->user);
    app(PaymentService::class)->handleEvent('evt_w', 'payment.captured', ['order_id' => $winner->payments()->first()->gateway_order_id], true);

    app(PaymentService::class)->handleEvent('evt_l', 'payment.captured', ['order_id' => $lateAttempt->gateway_order_id], true);

    expect($winner->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($late->refresh()->status)->toBe(BookingStatus::PaidNeedsResolution)
        ->and($late->cases()->where('priority', 'urgent')->exists())->toBeTrue();
});

test('capacity holds release when payment fails', function () {
    $slot = AvailabilitySlot::factory()->create();
    $booking = offerReadyBooking($slot);
    app(QuoteService::class)->accept($booking, $booking->openQuote(), $booking->user);
    app(PaymentService::class)->startCheckout($booking->refresh(), $booking->user);

    app(PaymentService::class)->handleEvent('evt_f', 'payment.failed', ['order_id' => $booking->payments()->first()->gateway_order_id, 'reason' => 'Declined'], true);

    expect($slot->refresh()->hasCapacity())->toBeTrue()
        ->and($booking->refresh()->status)->toBe(BookingStatus::AwaitingPayment);
});

test('an expired offer cannot be paid', function () {
    $booking = offerReadyBooking();
    app(QuoteService::class)->accept($booking, $booking->openQuote(), $booking->user);
    $booking->refresh()->acceptedQuote->update(['expires_at' => now()->subMinute()]);

    expect(fn () => app(PaymentService::class)->startCheckout($booking->refresh(), $booking->user))
        ->toThrow(DomainRuleException::class);

    expect($booking->refresh()->status)->toBe(BookingStatus::UnderReview)
        ->and($booking->payments()->count())->toBe(0);
});

test('capacity overlap detection', function () {
    $slot = AvailabilitySlot::factory()->create();

    expect(app(CapacityService::class)->overlaps($slot->provider_id, $slot->starts_at->addMinutes(30)->toDateTimeString(), $slot->ends_at->addHour()->toDateTimeString()))->toBeTrue()
        ->and(app(CapacityService::class)->overlaps($slot->provider_id, $slot->ends_at->addHour()->toDateTimeString(), $slot->ends_at->addHours(2)->toDateTimeString()))->toBeFalse();
});
