<?php

use App\Enums\FamilyDateKind;
use App\Enums\ReminderKind;
use App\Models\CalendarFeed;
use App\Models\City;
use App\Models\Consent;
use App\Models\FamilyDate;
use App\Models\NotificationLog;
use App\Models\Participant;
use App\Models\ReminderSubscription;
use App\Models\User;
use App\Services\Panchangam\PanchangamCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-11 09:00', 'Asia/Kolkata'));
    $this->city = City::factory()->create(['slug' => 'hyderabad', 'latitude' => 17.385044, 'longitude' => 78.486671]);
    $this->user = User::factory()->create(['city_id' => $this->city->id, 'phone' => '+91 98480 12345', 'preferred_locale' => 'en']);
});

test('a shraddham can follow a masa, paksha and tithi and shows its calculated next date', function () {
    $this->actingAs($this->user)->post('/en/account/family/dates', [
        'kind' => 'death_anniversary', 'label' => 'Thatha’s shraddham', 'follows_tithi' => true,
        'lunar_masa' => 8, 'lunar_paksha' => 'krishna', 'lunar_tithi' => 10, 'year' => 2019,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $date = FamilyDate::query()->sole();
    $expected = (new PanchangamCalculator)->compute(17.385044, 78.486671, 'Asia/Kolkata', '2026-12-03');

    expect($date->month)->toBeNull()
        ->and($date->lunarLabel())->toBe('Kartika Krishna Dashami')
        ->and($expected['masa'])->toBe('Kartika')
        ->and($expected['tithi']['name'])->toBe('Dashami');

    $this->get('/en/account/family')->assertInertia(fn (Assert $page) => $page
        ->where('dates.0.follows_tithi', true)
        ->where('dates.0.lunar_label', 'Kartika Krishna Dashami')
        ->where('dates.0.next_on', '2026-12-03')
        ->where('timeline', fn ($timeline) => collect($timeline)->contains(fn ($item) => $item['kind'] === 'family' && $item['date'] === '2026-12-03' && str_contains((string) $item['meta'], 'Kartika Krishna Dashami')))
        ->has('lunarOptions.masas', 12)
        ->has('lunarOptions.tithis.krishna', 15));

    // After this year's date has passed, the next one is a lunar year later (not 365 days).
    expect($date->nextOccurrence(CarbonImmutable::parse('2026-12-04', 'Asia/Kolkata'))->toDateString())->toBe('2027-11-23');
});

test('a lunar date needs masa, paksha and tithi, and a civil date still needs month and day', function () {
    $this->actingAs($this->user)
        ->post('/en/account/family/dates', ['kind' => 'death_anniversary', 'label' => 'Shraddham', 'follows_tithi' => true, 'lunar_paksha' => 'purnima'])
        ->assertSessionHasErrors(['lunar_masa', 'lunar_paksha', 'lunar_tithi'])
        ->assertSessionDoesntHaveErrors(['month', 'day']);

    $this->post('/en/account/family/dates', ['kind' => 'birthday', 'label' => 'Amma', 'follows_tithi' => false])
        ->assertSessionHasErrors(['month', 'day']);

    expect(FamilyDate::query()->count())->toBe(0);
});

test('the private calendar feed lists family dates as all-day events with only their label', function () {
    $member = Participant::factory()->create(['user_id' => $this->user->id, 'display_name' => 'Lakshmi Devi', 'birth_place' => 'Guntur']);
    FamilyDate::factory()->create(['user_id' => $this->user->id, 'participant_id' => $member->id, 'kind' => FamilyDateKind::Birthday, 'label' => 'Amma birthday', 'month' => 12, 'day' => 1, 'year' => 1962, 'tithi_note' => 'Margashira Shukla Ekadashi']);
    FamilyDate::factory()->lunar(8, 'krishna', 10)->create(['user_id' => $this->user->id, 'label' => 'Thatha shraddham']);
    FamilyDate::factory()->create(['label' => 'Someone else’s date', 'month' => 12, 'day' => 2]);

    $token = CalendarFeed::issueFor($this->user);
    $ics = $this->get("/calendar/{$this->user->id}/{$token}.ics")->assertOk()->getContent();
    $unfolded = str_replace("\r\n ", '', $ics);

    expect($unfolded)->toContain("SUMMARY:Amma birthday\r\n")
        ->and($unfolded)->toContain('DTSTART;VALUE=DATE:20261201')
        ->and($unfolded)->toContain('DTSTART;VALUE=DATE:20271201')
        ->and($unfolded)->toContain("SUMMARY:Thatha shraddham\r\n")
        ->and($unfolded)->toContain('DTSTART;VALUE=DATE:20261203')
        ->and($unfolded)->not->toContain('Lakshmi')
        ->and($unfolded)->not->toContain('1962')
        ->and($unfolded)->not->toContain('Guntur')
        ->and($unfolded)->not->toContain('Ekadashi')
        ->and($unfolded)->not->toContain('Someone else');
});

test('family date reminders need consent, stay owner-only and are sent by email and opted-in SMS', function () {
    $date = FamilyDate::factory()->lunar(8, 'krishna', 10)->create(['user_id' => $this->user->id, 'label' => 'Thatha shraddham']);
    $foreign = FamilyDate::factory()->create();
    Consent::record($this->user, 'sms_notices');

    $this->actingAs($this->user)
        ->post('/en/account/reminders', ['kind' => 'family_date', 'family_date' => $date->id, 'lead' => 'day_before'])
        ->assertSessionHasErrors('consent');

    $this->post('/en/account/reminders', ['kind' => 'family_date', 'family_date' => $foreign->id, 'lead' => 'day_before', 'consent' => true])->assertNotFound();

    $this->post('/en/account/reminders', ['kind' => 'family_date', 'family_date' => $date->id, 'lead' => 'day_before', 'consent' => true])->assertRedirect();

    $subscription = ReminderSubscription::query()->sole();
    expect($subscription->kind)->toBe(ReminderKind::FamilyDate);

    $this->get('/en/account/family')->assertInertia(fn (Assert $page) => $page->where("dateReminders.{$date->id}.lead", 'day_before'));

    // Not due yet on 11 November; due on 2 December, the day before the calculated 3 December.
    $this->artisan('reminders:dispatch')->assertSuccessful();
    expect(NotificationLog::query()->where('template', 'reminder_family_date')->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-02 06:00', 'Asia/Kolkata'));
    $this->artisan('reminders:dispatch')->assertSuccessful();
    $this->artisan('reminders:dispatch')->assertSuccessful();

    $logs = NotificationLog::query()->where('template', 'reminder_family_date')->get()->keyBy('channel');

    expect($logs->keys()->sort()->values()->all())->toBe(['mail', 'sms'])
        ->and($logs['mail']->subject)->toBe('Reminder: Thatha shraddham is tomorrow')
        ->and($logs['mail']->body)->toContain('Kartika Krishna Dashami')
        ->and($logs['sms']->body)->toContain('Thatha shraddham')
        ->and($subscription->refresh()->last_sent_on->toDateString())->toBe('2026-12-02');

    // Deleting the date removes its reminder.
    $this->delete("/en/account/family/dates/{$date->id}")->assertRedirect();
    expect(ReminderSubscription::query()->count())->toBe(0);
});
