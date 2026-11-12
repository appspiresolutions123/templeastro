<?php

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\City;
use App\Models\NotificationLog;
use App\Models\PanchangamDay;
use App\Models\PaymentAttempt;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\SupportCase;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function opsDashRefund(Booking $booking, User $requester): Refund
{
    $payment = PaymentAttempt::factory()->captured()->create(['booking_id' => $booking->id, 'quote_id' => Quote::factory()->create(['booking_id' => $booking->id])->id]);

    return $booking->refunds()->create([
        'payment_attempt_id' => $payment->id,
        'amount_minor' => 150000,
        'currency' => 'INR',
        'reason' => 'provider_cancellation',
        'status' => RefundStatus::Requested,
        'requested_by' => $requester->id,
        'idempotency_key' => (string) Str::ulid(),
    ]);
}

test('operators see booking queues with SLA, expiring offers, upcoming appointments and exceptions', function () {
    $this->travelTo(now('Asia/Kolkata')->setTime(12, 0));
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $overdue = Booking::factory()->status(BookingStatus::Submitted)->create(['submitted_at' => now()->subHours(30)]);
    Booking::factory()->status(BookingStatus::UnderReview)->create(['submitted_at' => now()->subHours(2)]);
    $offer = Booking::factory()->status(BookingStatus::OfferIssued)->create();
    Quote::factory()->create(['booking_id' => $offer->id, 'expires_at' => now()->addHours(5)]);
    $laterOffer = Booking::factory()->status(BookingStatus::OfferIssued)->create();
    Quote::factory()->create(['booking_id' => $laterOffer->id, 'expires_at' => now()->addDays(2)]);
    Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addHours(20)]);
    Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addDays(5)]);
    Booking::factory()->status(BookingStatus::PaidNeedsResolution)->create();
    Booking::factory()->status(BookingStatus::FulfilmentException)->create();
    Booking::factory()->status(BookingStatus::AwaitingPayment)->create();

    $this->actingAs($operator)->get('/admin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('bookings.new.count', 2)
            ->where('bookings.new.overdue', 1)
            ->where('bookings.new.rows.0.reference', $overdue->reference)
            ->where('bookings.new.rows.0.is_overdue', true)
            ->missing('bookings.new.rows.0.intake')
            ->where('bookings.offers_expiring.count', 1)
            ->where('bookings.offers_expiring.rows.0.id', $offer->id)
            ->where('bookings.upcoming.count', 1)
            ->where('bookings.exceptions.count', 2)
            ->where('bookings.exceptions.paid_needs_resolution', 1)
            ->where('bookings.awaiting_payment', 1)
            ->has('bookings.trend', 14)
            ->where('bookings.trend.13.count', 8)
            ->where('bookings.trend.12.count', 1)
            ->where('refunds', null)
            ->has('providers.rows'),
        );
});

test('finance sees refunds awaiting approval but no booking queues or cases', function () {
    $requester = User::factory()->staff(Role::BookingOperator)->create();
    $refund = opsDashRefund(Booking::factory()->status(BookingStatus::Cancelled)->create(), $requester);

    $this->actingAs(User::factory()->staff(Role::FinanceApprover)->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('refunds.count', 1)
            ->where('refunds.total', '₹1,500')
            ->where('refunds.rows.0.reference', $refund->reference)
            ->where('refunds.rows.0.requested_by', $requester->name)
            ->where('cases', null)
            ->where('notifications', null)
            ->where('providers', null)
            ->has('bookings'),
        );
});

test('editors see daily-data gaps but no booking, payment or support data', function () {
    $city = City::factory()->create(['is_panchangam_supported' => true, 'name' => 'Vijayawada']);
    PanchangamDay::factory()->create(['city_id' => $city->id, 'date' => now('Asia/Kolkata')->toDateString()]);
    PanchangamDay::factory()->draft()->create(['city_id' => $city->id, 'date' => now('Asia/Kolkata')->addDay()->toDateString()]);
    Booking::factory()->status(BookingStatus::Submitted)->create();

    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings', null)
            ->where('refunds', null)
            ->where('cases', null)
            ->where('notifications', null)
            ->where('providers', null)
            ->where('panchangam.cities.0.name', 'Vijayawada')
            ->where('panchangam.cities.0.missing', 29)
            ->where('panchangam.cities.0.first_missing', now('Asia/Kolkata')->addDay()->toDateString()),
        );
});

test('support agents see urgent cases and failed notifications with the booking reference', function () {
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create();
    $urgent = SupportCase::factory()->create(['priority' => 'urgent', 'status' => CaseStatus::Open, 'booking_id' => $booking->id]);
    SupportCase::factory()->create(['priority' => 'urgent', 'status' => CaseStatus::Resolved]);
    SupportCase::factory()->create(['priority' => 'normal']);
    NotificationLog::create([
        'user_id' => $booking->user_id,
        'booking_id' => $booking->id,
        'template' => 'booking_confirmed',
        'destination' => 'an•••@example.com',
        'status' => 'failed',
        'attempts' => 3,
        'last_error' => 'Mailbox unavailable',
    ]);
    NotificationLog::create(['user_id' => $booking->user_id, 'booking_id' => $booking->id, 'template' => 'request_received', 'destination' => 'x', 'status' => 'sent']);

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('cases.count', 1)
            ->where('cases.rows.0.reference', $urgent->reference)
            ->where('notifications.count', 1)
            ->where('notifications.rows.0.booking_reference', $booking->reference)
            ->where('notifications.rows.0.template', 'booking_confirmed')
            ->where('refunds', null)
            ->where('providers', null)
            ->where('bookings.new.count', 0),
        );
});

test('providers with expiring or expired verification are flagged for provider managers', function () {
    $expiring = Provider::factory()->create(['verification_expires_at' => now()->addDays(10)]);
    $expired = Provider::factory()->create(['verification_expires_at' => now()->subDay()]);
    Provider::factory()->create(['verification_expires_at' => now()->addYear()]);

    $this->actingAs(User::factory()->staff(Role::Admin)->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('providers.count', 2)
            ->where('providers.rows.0.id', $expired->id)
            ->where('providers.rows.0.expired', true)
            ->where('providers.rows.1.id', $expiring->id)
            ->where('providers.rows.1.expired', false),
        );
});

test('masked customer email is shown to staff without sensitive access', function () {
    $booking = Booking::factory()->status(BookingStatus::Submitted)->create();

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('bookings.new.rows.0.customer_email', $booking->user->maskedEmail()));

    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('bookings.new.rows.0.customer_email', $booking->user->email));
});
