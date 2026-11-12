<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CalendarFeed;
use App\Models\City;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\Service;
use App\Models\User;
use App\Services\Calendar\IcsCalendar;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->withoutVite();
    $this->devotee = User::factory()->create();
    $this->service = Service::factory()->create(['title' => 'Satyanarayana Vratham, with Katha; at home']);
});

/**
 * A confirmed booking on 20 Nov 2026, 9:30 AM IST.
 */
function confirmedBookingFor(User $user, Service $service, array $attributes = []): Booking
{
    return Booking::factory()->status(BookingStatus::Confirmed)->create([
        'user_id' => $user->id,
        'service_id' => $service->id,
        'mode' => 'home',
        'city_id' => City::factory()->create(['name' => 'Hyderabad'])->id,
        'scheduled_start' => Carbon::parse('2026-11-20 09:30', 'Asia/Kolkata')->utc(),
        'scheduled_end' => Carbon::parse('2026-11-20 11:30', 'Asia/Kolkata')->utc(),
        'address' => 'Flat 4B, Secret Residency, Road 12',
        'contact_phone' => '+91 90000 11111',
        'intake' => ['purpose' => 'Private family health concern', 'gotra' => 'Bharadwaja'],
        ...$attributes,
    ]);
}

/**
 * Assert the generic RFC 5545 shape: CRLF only, no physical line over 75 octets.
 */
function assertValidIcs(string $ics): void
{
    expect($ics)->toStartWith("BEGIN:VCALENDAR\r\n")
        ->toEndWith("END:VCALENDAR\r\n")
        ->and(preg_match("/(?<!\r)\n/", $ics))->toBe(0);

    foreach (explode("\r\n", rtrim($ics, "\r\n")) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
    }
}

/**
 * Undo line folding to read logical content lines.
 */
function unfoldIcs(string $ics): string
{
    return str_replace("\r\n ", '', $ics);
}

test('the writer escapes text, folds long lines on character boundaries and uses UTC or VALUE=DATE', function () {
    $calendar = new IcsCalendar('Test');
    $calendar->addTimedEvent(
        'uid-1@test',
        'Pooja, homam; and \\ katha',
        Carbon::parse('2026-11-20 09:30', 'Asia/Kolkata'),
        Carbon::parse('2026-11-20 11:30', 'Asia/Kolkata'),
        str_repeat('పూజ వివరాలు ', 20)."\nSecond line",
    );
    $calendar->addAllDayEvent('uid-2@test', 'Deepavali', Carbon::parse('2026-11-08'), Carbon::parse('2026-11-09'));

    $ics = $calendar->render();
    assertValidIcs($ics);
    $logical = unfoldIcs($ics);

    expect($logical)->toContain('SUMMARY:Pooja\\, homam\; and \\\\ katha')
        ->toContain('DTSTART:20261120T040000Z')
        ->toContain('DTEND:20261120T060000Z')
        ->toContain('\\nSecond line')
        ->toContain('DTSTART;VALUE=DATE:20261108')
        ->toContain('DTEND;VALUE=DATE:20261110')
        ->toContain('UID:uid-1@test')
        ->toMatch('/DTSTAMP:\d{8}T\d{6}Z/');

    foreach (explode("\r\n", $ics) as $line) {
        expect(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }
});

test('a confirmed booking downloads as a valid ics without private intake', function () {
    $booking = confirmedBookingFor($this->devotee, $this->service);

    $response = $this->actingAs($this->devotee)->get("/en/account/bookings/{$booking->id}/calendar.ics");

    $response->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    $ics = $response->getContent();
    assertValidIcs($ics);
    $logical = unfoldIcs($ics);

    expect($logical)->toContain('SUMMARY:Satyanarayana Vratham\\, with Katha\; at home')
        ->toContain('DTSTART:20261120T040000Z')
        ->toContain('9:30 AM IST')
        ->toContain('LOCATION:Hyderabad')
        ->toContain($booking->reference)
        ->not->toContain('Secret Residency')
        ->not->toContain('90000 11111')
        ->not->toContain('Private family health concern')
        ->not->toContain('Bharadwaja');
});

test('unconfirmed or other devotees’ bookings cannot be exported', function () {
    $pending = confirmedBookingFor($this->devotee, $this->service, ['status' => BookingStatus::UnderReview]);
    $this->actingAs($this->devotee)->get("/en/account/bookings/{$pending->id}/calendar.ics")->assertNotFound();

    $other = confirmedBookingFor(User::factory()->create(), $this->service);
    $this->actingAs($this->devotee)->get("/en/account/bookings/{$other->id}/calendar.ics")->assertNotFound();
});

test('the private feed needs the right token, can be regenerated and only lists the owner’s confirmed bookings', function () {
    $mine = confirmedBookingFor($this->devotee, $this->service);
    $cancelled = confirmedBookingFor($this->devotee, $this->service, ['status' => BookingStatus::Cancelled]);
    $someoneElse = confirmedBookingFor(User::factory()->create(), $this->service);

    $this->actingAs($this->devotee)->post('/en/account/calendar-feed')->assertRedirect();

    $feed = CalendarFeed::query()->where('user_id', $this->devotee->id)->sole();

    expect($feed->token_hash)->toHaveLength(64);

    $token = CalendarFeed::issueFor($this->devotee);

    $response = $this->get("/calendar/{$this->devotee->id}/{$token}.ics");
    $response->assertOk();
    $ics = unfoldIcs($response->getContent());

    expect($ics)->toContain('booking-'.$mine->id.'@')
        ->not->toContain('booking-'.$cancelled->id.'@')
        ->not->toContain('booking-'.$someoneElse->id.'@')
        ->not->toContain('Private family health concern');

    $this->get("/calendar/{$this->devotee->id}/".str_repeat('a', 48).'.ics')->assertNotFound();

    $otherUser = User::factory()->create();
    $this->get("/calendar/{$otherUser->id}/{$token}.ics")->assertNotFound();

    $this->post('/en/account/calendar-feed')->assertRedirect()->assertSessionHas('inertia.flash_data.calendarFeedUrl');

    $this->get("/calendar/{$this->devotee->id}/{$token}.ics")->assertNotFound();
});

test('the feed is turned off and preferences show its state', function () {
    $token = CalendarFeed::issueFor($this->devotee);

    $this->actingAs($this->devotee)->get('/en/account/preferences')
        ->assertInertia(fn ($page) => $page->where('calendarFeed.enabled', true));

    $this->delete('/en/account/calendar-feed')->assertRedirect();

    $this->get("/calendar/{$this->devotee->id}/{$token}.ics")->assertNotFound();
});

test('a festival occurrence downloads as an all-day event with region and convention', function () {
    $festival = Festival::factory()->create(['name' => 'Deepavali', 'slug' => 'deepavali']);
    $occurrence = FestivalOccurrence::factory()->create([
        'festival_id' => $festival->id, 'year' => 2026, 'starts_on' => '2026-11-08', 'ends_on' => '2026-11-09',
        'region' => 'Telugu states', 'convention' => 'Amanta',
    ]);

    $response = $this->get("/en/festivals/2026/deepavali/calendar/{$occurrence->id}.ics");
    $response->assertOk();
    $ics = $response->getContent();
    assertValidIcs($ics);
    $logical = unfoldIcs($ics);

    expect($logical)->toContain('DTSTART;VALUE=DATE:20261108')
        ->toContain('DTEND;VALUE=DATE:20261110')
        ->toContain('Region: Telugu states')
        ->toContain('Convention: Amanta');

    $draft = FestivalOccurrence::factory()->create(['festival_id' => $festival->id, 'year' => 2026, 'status' => 'draft']);
    $this->get("/en/festivals/2026/deepavali/calendar/{$draft->id}.ics")->assertNotFound();
});
