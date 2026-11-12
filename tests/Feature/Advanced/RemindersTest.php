<?php

use App\Enums\ReminderKind;
use App\Enums\ReminderLead;
use App\Mail\TemplateMail;
use App\Models\City;
use App\Models\Consent;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\NotificationLog;
use App\Models\PanchangamDay;
use App\Models\ReminderSubscription;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->devotee = User::factory()->create(['preferred_locale' => 'en']);
    $this->festival = Festival::factory()->create(['slug' => 'vinayaka-chavithi']);
    $this->city = City::factory()->create(['slug' => 'hyderabad']);
});

test('a reminder cannot be turned on without explicit consent', function () {
    $this->actingAs($this->devotee)
        ->post('/en/account/reminders', ['kind' => 'festival', 'festival' => $this->festival->slug, 'lead' => 'day_before'])
        ->assertSessionHasErrors('consent');

    expect(ReminderSubscription::query()->count())->toBe(0)
        ->and(Consent::query()->where('purpose', 'reminders')->count())->toBe(0);
});

test('guests are sent to sign in with a return path', function () {
    $this->post('/en/account/reminders', ['kind' => 'festival', 'festival' => $this->festival->slug, 'lead' => 'day_before', 'consent' => true])
        ->assertRedirect('/en/sign-in?return=%2Fen%2Faccount%2Freminders');
});

test('a festival reminder records consent and shows on the festival page and in preferences', function () {
    $occurrence = FestivalOccurrence::factory()->create(['festival_id' => $this->festival->id, 'starts_on' => now()->addDays(20)->toDateString(), 'year' => now()->addDays(20)->year]);

    $this->actingAs($this->devotee)
        ->post('/en/account/reminders', ['kind' => 'festival', 'festival' => $this->festival->slug, 'lead' => 'morning_of', 'consent' => true])
        ->assertRedirect();

    $subscription = ReminderSubscription::query()->sole();

    expect($subscription->kind)->toBe(ReminderKind::Festival)
        ->and($subscription->lead)->toBe(ReminderLead::MorningOf)
        ->and($subscription->active)->toBeTrue()
        ->and($subscription->consent_at)->not->toBeNull()
        ->and(Consent::query()->where('purpose', 'reminders')->where('user_id', $this->devotee->id)->where('granted', true)->exists())->toBeTrue();

    $this->get("/en/festivals/{$occurrence->year}/{$this->festival->slug}")
        ->assertInertia(fn (Assert $page) => $page->where('reminder.active', true)->where('reminder.lead', 'morning_of'));

    $this->get('/en/account/preferences')
        ->assertInertia(fn (Assert $page) => $page->has('reminders', 1)->where('reminders.0.kind', 'festival')->where('reminderConsent.granted', true));
});

test('a daily Panchangam summary can be created, paused, resumed and deleted', function () {
    $this->actingAs($this->devotee)
        ->post('/en/account/reminders', ['kind' => 'panchangam', 'city' => 'hyderabad', 'lead' => 'morning_of', 'consent' => true])
        ->assertRedirect();

    $subscription = ReminderSubscription::query()->sole();
    expect($subscription->kind)->toBe(ReminderKind::Panchangam)->and($subscription->city_id)->toBe($this->city->id);

    $this->patch("/en/account/reminders/{$subscription->id}", ['active' => false])->assertRedirect();
    expect($subscription->fresh()->active)->toBeFalse();

    $this->patch("/en/account/reminders/{$subscription->id}", ['active' => true])->assertRedirect();
    expect($subscription->fresh()->active)->toBeTrue();

    $this->delete("/en/account/reminders/{$subscription->id}")->assertRedirect();
    expect(ReminderSubscription::query()->count())->toBe(0);
});

test('another devotee’s reminder cannot be changed', function () {
    $subscription = ReminderSubscription::factory()->create();

    $this->actingAs($this->devotee)->patch("/en/account/reminders/{$subscription->id}", ['active' => false])->assertNotFound();
    $this->delete("/en/account/reminders/{$subscription->id}")->assertNotFound();

    expect($subscription->fresh()->active)->toBeTrue();
});

test('withdrawing consent pauses every reminder and blocks resuming until consent is given again', function () {
    $subscription = ReminderSubscription::factory()->create(['user_id' => $this->devotee->id]);
    Consent::record($this->devotee, 'reminders', null, $subscription, true);

    $this->actingAs($this->devotee)->post('/en/account/reminders/consent', ['granted' => false])->assertRedirect();

    expect($subscription->fresh()->active)->toBeFalse();

    $this->patch("/en/account/reminders/{$subscription->id}", ['active' => true])->assertSessionHas('error_code', 'REMINDER_CONSENT');
    expect($subscription->fresh()->active)->toBeFalse();

    $this->post('/en/account/reminders/consent', ['granted' => true]);
    $this->patch("/en/account/reminders/{$subscription->id}", ['active' => true]);

    expect($subscription->fresh()->active)->toBeTrue();
});

test('dispatch sends festival reminders on the right day, once per day, and skips inactive ones', function () {
    $this->seed(SettingSeeder::class);
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2026-09-13 06:00', 'Asia/Kolkata'));

    FestivalOccurrence::factory()->create(['festival_id' => $this->festival->id, 'year' => 2026, 'starts_on' => '2026-09-14']);

    $dayBefore = ReminderSubscription::factory()->create(['subject_id' => $this->festival->id, 'lead' => ReminderLead::DayBefore]);
    $morningOf = ReminderSubscription::factory()->create(['subject_id' => $this->festival->id, 'lead' => ReminderLead::MorningOf]);
    $paused = ReminderSubscription::factory()->create(['subject_id' => $this->festival->id, 'lead' => ReminderLead::DayBefore, 'active' => false]);
    $unconsented = ReminderSubscription::factory()->create(['subject_id' => $this->festival->id, 'lead' => ReminderLead::DayBefore, 'consent_at' => null]);

    $this->artisan('reminders:dispatch')->assertSuccessful();
    $this->artisan('reminders:dispatch')->assertSuccessful();

    expect(NotificationLog::query()->where('template', 'reminder_festival')->count())->toBe(1)
        ->and(NotificationLog::query()->where('user_id', $dayBefore->user_id)->exists())->toBeTrue()
        ->and(NotificationLog::query()->whereIn('user_id', [$morningOf->user_id, $paused->user_id, $unconsented->user_id])->exists())->toBeFalse()
        ->and($dayBefore->fresh()->last_sent_on->toDateString())->toBe('2026-09-13');

    Mail::assertSent(TemplateMail::class, 1);

    Carbon::setTestNow(Carbon::parse('2026-09-14 06:00', 'Asia/Kolkata'));
    $this->artisan('reminders:dispatch')->assertSuccessful();

    expect(NotificationLog::query()->where('template', 'reminder_festival')->count())->toBe(2)
        ->and(NotificationLog::query()->where('user_id', $morningOf->user_id)->exists())->toBeTrue();

    Carbon::setTestNow();
});

test('dispatch sends the daily Panchangam summary with the demo notice only when a published record exists', function () {
    $this->seed(SettingSeeder::class);
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2026-11-12 06:00', 'Asia/Kolkata'));

    $subscription = ReminderSubscription::factory()->panchangam($this->city)->create();

    $this->artisan('reminders:dispatch');
    expect(NotificationLog::query()->count())->toBe(0)
        ->and($subscription->fresh()->last_sent_on)->toBeNull();

    PanchangamDay::factory()->on('2026-11-12')->create(['city_id' => $this->city->id]);

    $this->artisan('reminders:dispatch');
    $this->artisan('reminders:dispatch');

    expect(NotificationLog::query()->where('template', 'reminder_panchangam')->count())->toBe(1);

    Mail::assertSent(TemplateMail::class, function (TemplateMail $mail): bool {
        $body = $mail->bodyText;

        return str_contains($body, 'Krittika') && str_contains($body, 'Rahu kalam: 12:01 PM') && str_contains($body, 'Demo data');
    });

    Carbon::setTestNow();
});

test('the Panchangam summary omits the demo notice when demo mode is off', function () {
    $this->seed(SettingSeeder::class);
    Setting::query()->where('key', 'data.demo_mode')->firstOrFail()->update(['value' => false]);
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2026-11-12 06:00', 'Asia/Kolkata'));

    ReminderSubscription::factory()->panchangam($this->city)->create();
    PanchangamDay::factory()->on('2026-11-12')->create(['city_id' => $this->city->id]);

    $this->artisan('reminders:dispatch');

    Mail::assertSent(TemplateMail::class, fn (TemplateMail $mail): bool => str_contains($mail->bodyText, 'Krittika') && ! str_contains($mail->bodyText, 'Demo data'));

    Carbon::setTestNow();
});
