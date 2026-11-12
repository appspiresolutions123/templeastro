<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Enums\QuoteStatus;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PartnerCalendarFeed;
use App\Models\Provider;
use App\Models\Quote;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

/**
 * A booking assigned to the provider, starting at an IST date and time.
 *
 * @param  array<string, mixed>  $attributes
 */
function calendarBooking(Provider $provider, BookingStatus $status, string $start, array $attributes = []): Booking
{
    $startsAt = Carbon::parse($start, 'Asia/Kolkata')->utc();

    return Booking::factory()->status($status)->create([
        'assigned_provider_id' => $provider->id,
        'mode' => 'home',
        'contact_name' => 'Lakshmi Prasanna Rao',
        'contact_phone' => '+91 90000 12345',
        'address' => '12-4 Temple Street, Ameerpet',
        'scheduled_start' => $startsAt,
        'scheduled_end' => $startsAt->copy()->addHours(2),
        ...$attributes,
    ]);
}

/**
 * An accepted offer (payment pending) assigned to the provider: no scheduled time yet.
 */
function awaitingPaymentBooking(Provider $provider, string $offerStart): Booking
{
    $booking = Booking::factory()->status(BookingStatus::AwaitingPayment)->create([
        'assigned_provider_id' => $provider->id,
        'preferred_date' => Carbon::parse($offerStart)->toDateString(),
        'scheduled_start' => null,
    ]);
    $startsAt = Carbon::parse($offerStart, 'Asia/Kolkata')->utc();
    $quote = Quote::factory()->create([
        'booking_id' => $booking->id,
        'provider_id' => $provider->id,
        'status' => QuoteStatus::Accepted,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->copy()->addHour(),
    ]);
    $booking->update(['accepted_quote_id' => $quote->id]);

    return $booking->fresh();
}

test('a booking awaiting payment shows the offered time and how firm it is, not "time not fixed"', function () {
    [$user, $provider] = portalPartner();
    $day = now('Asia/Kolkata')->addDays(3)->toDateString();
    $booking = awaitingPaymentBooking($provider, "{$day} 06:00");

    $this->actingAs($user)->get("/partner/bookings/{$booking->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('partner/bookings/Show')
            ->where('booking.scheduled_start', null)
            ->where('booking.time_state', 'awaiting_payment')
            ->where('booking.offer_start', Carbon::parse("{$day} 06:00", 'Asia/Kolkata')->utc()->toIso8601String())
            ->where('booking.details_shared', false));

    $this->actingAs($user)->get('/partner/bookings')
        ->assertInertia(fn (Assert $page) => $page->where('bookings.0.time_state', 'awaiting_payment'));

    $this->actingAs($user)->get('/partner')
        ->assertInertia(fn (Assert $page) => $page->where('upcoming.0.id', $booking->id));
});

test('confirmed bookings report a scheduled time and requests without an offer report a requested day', function () {
    [$user, $provider] = portalPartner();
    $confirmed = calendarBooking($provider, BookingStatus::Confirmed, now('Asia/Kolkata')->addDays(2)->format('Y-m-d').' 10:00');
    $requested = Booking::factory()->status(BookingStatus::UnderReview)->create([
        'assigned_provider_id' => $provider->id,
        'preferred_date' => now()->addDays(4)->toDateString(),
        'scheduled_start' => null,
    ]);

    $this->actingAs($user)->get("/partner/bookings/{$confirmed->id}")
        ->assertInertia(fn (Assert $page) => $page->where('booking.time_state', 'scheduled')->where('booking.offer_start', null));
    $this->actingAs($user)->get("/partner/bookings/{$requested->id}")
        ->assertInertia(fn (Assert $page) => $page->where('booking.time_state', 'requested')->where('booking.offer_start', null));
});

test('the month calendar lists only this partner\'s confirmed bookings and offered times in range', function () {
    [$user, $provider] = portalPartner();
    [, $other] = portalPartner();
    $month = now('Asia/Kolkata')->addMonthNoOverflow()->startOfMonth();

    $confirmed = calendarBooking($provider, BookingStatus::Confirmed, $month->copy()->addDays(9)->format('Y-m-d').' 09:00');
    $offered = awaitingPaymentBooking($provider, $month->copy()->addDays(20)->format('Y-m-d').' 07:30');
    calendarBooking($provider, BookingStatus::Cancelled, $month->copy()->addDays(10)->format('Y-m-d').' 09:00');
    calendarBooking($other, BookingStatus::Confirmed, $month->copy()->addDays(9)->format('Y-m-d').' 11:00');
    calendarBooking($provider, BookingStatus::Confirmed, $month->copy()->addMonthsNoOverflow(2)->format('Y-m-d').' 09:00');

    $this->actingAs($user)->get('/partner/calendar?date='.$month->toDateString())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('partner/bookings/Calendar')
            ->where('view', 'month')
            ->where('start', $month->copy()->startOfWeek()->toDateString())
            ->has('bookings', 2)
            ->where('bookings.0.id', $confirmed->id)
            ->where('bookings.1.id', $offered->id)
            ->where('bookings.1.time_state', 'awaiting_payment')
            ->missing('bookings.0.contact_phone')
            ->missing('bookings.0.address')
            ->where('feed.enabled', false));

    $this->actingAs($user)->get('/partner/calendar?view=week&date='.$month->copy()->addDays(9)->toDateString())
        ->assertInertia(fn (Assert $page) => $page->where('view', 'week')->has('days', 7)->has('bookings', 1));

    $this->actingAs($user)->get('/partner/calendar?view=year&date=not-a-date')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('view', 'month')->where('anchor', now('Asia/Kolkata')->toDateString()));
});

test('tour operators do not get the booking calendar', function () {
    [$user] = portalPartner(ProviderType::TourOperator);

    $this->actingAs($user)->get('/partner/calendar')->assertNotFound();
    $this->actingAs($user)->post('/partner/calendar/feed')->assertNotFound();
});

test('partners create a hashed private feed of confirmed bookings without devotee details', function () {
    [$user, $provider] = portalPartner();
    $booking = calendarBooking($provider, BookingStatus::Confirmed, now('Asia/Kolkata')->addDays(3)->format('Y-m-d').' 10:00');
    calendarBooking($provider, BookingStatus::Cancelled, now('Asia/Kolkata')->addDays(4)->format('Y-m-d').' 10:00');

    $this->actingAs($user)->post('/partner/calendar/feed')->assertRedirect()->assertSessionHas('inertia.flash_data.partnerCalendarFeedUrl');
    $url = session('inertia.flash_data.partnerCalendarFeedUrl');

    expect($url)->toBeString()->toContain("/partner-calendar/{$provider->id}/");

    $token = basename(parse_url($url, PHP_URL_PATH), '.ics');
    $feed = PartnerCalendarFeed::query()->where('provider_id', $provider->id)->sole();

    expect($feed->token_hash)->toBe(hash('sha256', $token))->not->toContain($token)
        ->and(AuditEvent::where('action', 'partner.calendar_feed_created')->exists())->toBeTrue();

    auth()->logout();

    $ics = $this->get("/partner-calendar/{$provider->id}/{$token}.ics")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
        ->getContent();

    expect($ics)->toContain('BEGIN:VCALENDAR')
        ->toContain('partner-booking-'.$booking->id)
        ->toContain($booking->reference)
        ->not->toContain('Lakshmi')
        ->not->toContain('90000')
        ->not->toContain('Temple Street')
        ->and(substr_count($ics, 'BEGIN:VEVENT'))->toBe(1)
        ->and($feed->fresh()->last_accessed_at)->not->toBeNull();

    $this->get("/partner-calendar/{$provider->id}/".str_repeat('a', 48).'.ics')->assertNotFound();
    $this->get('/partner-calendar/999999/'.$token.'.ics')->assertNotFound();
});

test('regenerating replaces the link, turning it off or losing portal access stops the feed', function () {
    [$user, $provider] = portalPartner();
    $first = PartnerCalendarFeed::issueFor($provider);

    $this->actingAs($user)->post('/partner/calendar/feed')->assertRedirect();
    $this->get("/partner-calendar/{$provider->id}/{$first}.ics")->assertNotFound();

    $second = PartnerCalendarFeed::issueFor($provider);
    $this->get("/partner-calendar/{$provider->id}/{$second}.ics")->assertOk();

    $provider->update(['portal_enabled' => false]);
    $this->get("/partner-calendar/{$provider->id}/{$second}.ics")->assertNotFound();

    $provider->update(['portal_enabled' => true]);
    $this->actingAs($user)->delete('/partner/calendar/feed')->assertRedirect();

    expect(PartnerCalendarFeed::query()->where('provider_id', $provider->id)->exists())->toBeFalse();
    $this->get("/partner-calendar/{$provider->id}/{$second}.ics")->assertNotFound();
});
