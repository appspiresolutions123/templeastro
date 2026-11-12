<?php

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\PaymentAttempt;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Services\Bookings\QuoteService;
use App\Services\Payments\PaymentService;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => $this->withoutVite());

/**
 * A booking for a service with one linked, bookable provider.
 *
 * @return array{0: Booking, 1: Provider}
 */
function opsBkBooking(BookingStatus $status = BookingStatus::Submitted, ?Service $service = null, array $attributes = []): array
{
    $service ??= Service::factory()->create(['duration_minutes' => 60]);
    $provider = Provider::factory()->create();
    $service->providers()->attach($provider->id);

    $booking = Booking::factory()->status($status)->create(['service_id' => $service->id, ...$attributes]);

    return [$booking->refresh(), $provider];
}

/**
 * Valid offer payload in rupees.
 *
 * @return array<string, mixed>
 */
function opsBkOffer(Booking $booking, Provider $provider, array $overrides = []): array
{
    return [
        'version' => $booking->version,
        'provider_id' => $provider->id,
        'starts_on' => now()->addDays(6)->toDateString(),
        'starts_time' => '07:30',
        'base' => '3500',
        'materials' => '450.50',
        'tax' => '0',
        'expires_in_hours' => 48,
        'notes' => 'Includes samagri.',
        ...$overrides,
    ];
}

/**
 * A confirmed, paid booking with a committed slot hold.
 */
function opsBkConfirmed(int $amount = 400000): Booking
{
    [$booking, $provider] = opsBkBooking(BookingStatus::Confirmed, attributes: [
        'scheduled_start' => now()->addDays(4),
        'scheduled_end' => now()->addDays(4)->addHour(),
        'mode' => 'online',
    ]);
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'provider_id' => $provider->id, 'status' => 'accepted', 'base_minor' => $amount, 'total_minor' => $amount]);
    PaymentAttempt::factory()->captured()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id, 'amount_minor' => $amount]);
    $booking->update(['accepted_quote_id' => $quote->id, 'assigned_provider_id' => $provider->id]);

    return $booking->refresh();
}

test('an operator issues an exact offer that the devotee can accept', function () {
    [$booking, $provider] = opsBkBooking();
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/offer", opsBkOffer($booking, $provider))
        ->assertSessionHasNoErrors();

    $booking->refresh();
    $quote = $booking->openQuote();

    expect($booking->status)->toBe(BookingStatus::OfferIssued)
        ->and($booking->operator_id)->toBe($operator->id)
        ->and($quote->total_minor)->toBe(395050)
        ->and($quote->materials_minor)->toBe(45050)
        ->and($quote->starts_at->setTimezone('Asia/Kolkata')->format('H:i'))->toBe('07:30');

    app(QuoteService::class)->accept($booking, $quote, $booking->user);

    expect($booking->refresh()->status)->toBe(BookingStatus::AwaitingPayment)
        ->and($booking->assigned_provider_id)->toBe($provider->id);
});

test('an offer can use one of the provider\'s open slots but not a full one', function () {
    [$booking, $provider] = opsBkBooking();
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $slot = AvailabilitySlot::factory()->create(['provider_id' => $provider->id, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour(), 'capacity' => 1]);
    $other = Booking::factory()->create();
    $slot->holds()->create(['booking_id' => $other->id, 'status' => HoldStatus::Committed]);

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/offer", opsBkOffer($booking, $provider, ['slot_id' => $slot->id, 'starts_on' => null, 'starts_time' => null]))
        ->assertSessionHasErrors('slot_id');

    expect($booking->refresh()->status)->toBe(BookingStatus::Submitted);
});

test('a quote-required service cannot be checked out before an offer is accepted', function () {
    [$booking] = opsBkBooking(BookingStatus::UnderReview, Service::factory()->quoted()->create());

    expect(fn () => app(PaymentService::class)->startCheckout($booking, $booking->user))
        ->toThrow(DomainRuleException::class, 'Payment is not due');

    expect($booking->payments()->count())->toBe(0);
});

test('a stale version is rejected without changing the booking', function () {
    [$booking, $provider] = opsBkBooking(BookingStatus::UnderReview);
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $staleVersion = $booking->version;

    $booking->update(['version' => $booking->version + 1]);

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/offer", opsBkOffer($booking, $provider, ['version' => $staleVersion]))
        ->assertSessionHasErrors('domain')
        ->assertSessionHas('error_code', 'VERSION_CONFLICT');

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/reject", ['version' => $staleVersion, 'reason' => 'No priest available that week.'])
        ->assertSessionHas('error_code', 'VERSION_CONFLICT');

    expect($booking->refresh()->status)->toBe(BookingStatus::UnderReview)
        ->and($booking->quotes()->count())->toBe(0);
});

test('a suspended or unpublished provider cannot be assigned a new offer', function () {
    [$booking, $provider] = opsBkBooking(BookingStatus::UnderReview);
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider->update(['verification_status' => VerificationStatus::Suspended]);

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/offer", opsBkOffer($booking, $provider))
        ->assertSessionHasErrors('provider_id');

    expect($booking->refresh()->status)->toBe(BookingStatus::UnderReview)
        ->and($booking->quotes()->count())->toBe(0);
});

test('a support agent cannot issue offers or change booking state', function () {
    [$booking, $provider] = opsBkBooking();
    $support = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($support)->post("/admin/bookings/{$booking->id}/offer", opsBkOffer($booking, $provider))->assertForbidden();
    $this->actingAs($support)->post("/admin/bookings/{$booking->id}/review", ['version' => $booking->version])->assertForbidden();
    $this->actingAs($support)->post("/admin/bookings/{$booking->id}/notes", ['body' => 'Called the devotee.'])->assertSessionHasNoErrors();

    expect($booking->refresh()->status)->toBe(BookingStatus::Submitted)
        ->and($booking->events()->where('type', 'note')->where('visibility', 'internal')->count())->toBe(1);
});

test('requesting clarification moves a new request into awaiting clarification', function () {
    [$booking] = opsBkBooking();
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/clarification", ['version' => $booking->version, 'message' => 'Please share the house facing direction.'])
        ->assertSessionHasNoErrors();

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::AwaitingClarification)
        ->and($booking->clarification_request)->toBe('Please share the house facing direction.')
        ->and(NotificationLog::where('booking_id', $booking->id)->where('template', 'clarification_requested')->exists())->toBeTrue();
});

test('provider cancellation requests a full refund and the booking cannot then be completed', function () {
    $booking = opsBkConfirmed(400000);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/provider-cancel", ['version' => $booking->version, 'reason' => 'Priest unwell'])
        ->assertSessionHasNoErrors();

    $booking->refresh();
    $refund = $booking->refunds()->first();

    expect($booking->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->cancelled_by)->toBe('provider')
        ->and($refund->status)->toBe(RefundStatus::Requested)
        ->and($refund->amount_minor)->toBe(400000)
        ->and($refund->requested_by)->toBe($operator->id);

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/complete", ['version' => $booking->version, 'evidence_method' => 'provider_call', 'note' => 'Service delivered.'])
        ->assertSessionHasErrors('domain');

    expect($booking->refresh()->status)->toBe(BookingStatus::Cancelled);
});

test('a provider no-show opens a fulfilment exception instead of completing', function () {
    $booking = opsBkConfirmed();
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/no-show", ['version' => $booking->version, 'party' => 'provider', 'note' => 'Priest did not arrive by 7:30.'])
        ->assertSessionHasNoErrors();

    expect($booking->refresh()->status)->toBe(BookingStatus::FulfilmentException)
        ->and($booking->exception_reason)->toBe('provider_no_show')
        ->and($booking->completed_at)->toBeNull();
});

test('a notification failure leaves the booking confirmed with a failed delivery log', function () {
    $booking = opsBkConfirmed();
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/notifications", ['version' => $booking->version, 'template' => 'booking_confirmed'])
        ->assertSessionHasNoErrors();

    $log = NotificationLog::where('booking_id', $booking->id)->latest('id')->first();

    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($log->status)->toBe('failed')
        ->and($log->last_error)->toContain('smtp down');
});

test('support agents may request a partial refund but never more than the refundable balance', function () {
    $booking = opsBkConfirmed(400000);
    $support = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($support)
        ->post("/admin/bookings/{$booking->id}/refunds", ['version' => $booking->version, 'amount' => '1500', 'reason' => 'goodwill', 'detail' => 'Late start by 40 minutes.'])
        ->assertSessionHasNoErrors();

    expect($booking->refunds()->sole()->amount_minor)->toBe(150000);

    $this->actingAs($support)
        ->post("/admin/bookings/{$booking->id}/refunds", ['version' => $booking->version, 'amount' => '2500.01', 'reason' => 'goodwill', 'detail' => 'Trying to refund too much.'])
        ->assertSessionHas('error_code', 'REFUND_EXCEEDS_BALANCE');

    expect($booking->refunds()->count())->toBe(1)
        ->and($booking->refundableBalance())->toBe(250000);
});

test('paid needs resolution can be rebooked onto an open slot with devotee consent', function () {
    [$booking, $provider] = opsBkBooking(BookingStatus::PaidNeedsResolution);
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $slot = AvailabilitySlot::factory()->create(['provider_id' => $provider->id, 'starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(5)->addHour()]);

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/resolve", ['version' => $booking->version, 'resolution' => 'rebook', 'slot_id' => $slot->id, 'reason' => 'Devotee agreed by phone.'])
        ->assertSessionHasErrors('consent');

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/resolve", ['version' => $booking->version, 'resolution' => 'rebook', 'slot_id' => $slot->id, 'consent' => true, 'reason' => 'Devotee agreed by phone.'])
        ->assertSessionHasNoErrors();

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->slot_id)->toBe($slot->id)
        ->and($booking->scheduled_start->equalTo($slot->starts_at))->toBeTrue()
        ->and($slot->holds()->where('booking_id', $booking->id)->where('status', HoldStatus::Committed)->exists())->toBeTrue();
});
