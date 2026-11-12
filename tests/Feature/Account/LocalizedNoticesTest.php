<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Provider;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\TemplateCatalog;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
});

test('every notification key has Telugu copy with the same placeholders as English', function () {
    foreach (TemplateCatalog::keys() as $key) {
        $english = TemplateCatalog::get($key, 'en');
        $telugu = TemplateCatalog::get($key, 'te');
        $placeholders = function (array $copy): array {
            preg_match_all('/\{[a-z_]+\}/', $copy['subject'].$copy['body'], $matches);

            return collect($matches[0])->unique()->sort()->values()->all();
        };

        expect(TemplateCatalog::locales($key))->toContain('te')
            ->and($telugu['body'])->toMatch('/\p{Telugu}/u')
            ->and($placeholders($telugu))->toBe($placeholders($english));
    }
});

test('the seeder adds missing templates without resetting admin edits or settings', function () {
    $this->seed(SettingSeeder::class);

    expect(NotificationTemplate::query()->where('locale', 'te')->count())->toBe(count(TemplateCatalog::keys()));

    Setting::query()->where('key', 'feature.paid_checkout')->update(['value' => json_encode(false)]);
    $edited = NotificationTemplate::query()->where('key', 'booking_confirmed')->where('locale', 'te')->sole();
    $edited->update(['is_active' => false]);
    NotificationTemplate::create(['key' => 'booking_confirmed', 'locale' => 'te', 'version' => 2, 'channel' => 'mail', 'subject' => 'Edited', 'body' => 'Edited {name}', 'is_active' => true]);
    NotificationTemplate::query()->where('key', 'offer_issued')->where('locale', 'te')->delete();

    $this->seed(SettingSeeder::class);

    expect(Setting::query()->where('key', 'feature.paid_checkout')->value('value'))->toBeFalse()
        ->and(NotificationTemplate::active('booking_confirmed', 'te')->subject)->toBe('Edited')
        ->and($edited->refresh()->is_active)->toBeFalse()
        ->and(NotificationTemplate::query()->where('key', 'offer_issued')->where('locale', 'te')->count())->toBe(1);
});

test('booking notices go out in the devotee’s preferred language on every channel', function () {
    $this->seed(SettingSeeder::class);
    $devotee = User::factory()->create(['preferred_locale' => 'te', 'name' => 'Lakshmi']);
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $devotee->id, 'scheduled_start' => now()->addDays(3)]);

    App::setLocale('en');
    app(Notifier::class)->bookingNotice($booking, 'booking_cancelled');

    $log = NotificationLog::query()->where('booking_id', $booking->id)->where('template', 'booking_cancelled')->sole();

    expect($log->subject)->toContain('రద్దు చేయబడింది')
        ->and($log->body)->toContain('నమస్తే Lakshmi గారు')
        ->and($log->body)->toContain('/te/account/bookings/'.$booking->id);

    $english = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addDays(3)]);
    App::setLocale('te');
    app(Notifier::class)->bookingNotice($english, 'booking_cancelled');

    expect(NotificationLog::query()->where('booking_id', $english->id)->sole()->subject)->toBe('Booking '.$english->reference.' cancelled');
});

test('a Telugu reader gets catalogue Telugu even when only an English version is in the database', function () {
    NotificationTemplate::create(['key' => 'offer_issued', 'locale' => 'en', 'version' => 1, 'channel' => 'mail', 'subject' => 'Offer {reference}', 'body' => 'Hi {name}', 'is_active' => true]);
    $devotee = User::factory()->create(['preferred_locale' => 'te']);
    $booking = Booking::factory()->status(BookingStatus::OfferIssued)->create(['user_id' => $devotee->id]);

    app(Notifier::class)->bookingNotice($booking, 'offer_issued');

    expect(NotificationLog::query()->where('booking_id', $booking->id)->sole()->subject)->toContain('ఆఫర్ సిద్ధంగా ఉంది');
});

test('the provider assignment notice is written in the partner’s portal language', function () {
    $this->seed(SettingSeeder::class);
    $partner = User::factory()->create(['preferred_locale' => 'te']);
    $provider = Provider::factory()->create(['user_id' => $partner->id, 'contact_email' => 'priest@example.com']);
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['assigned_provider_id' => $provider->id, 'scheduled_start' => now()->addDays(3), 'mode' => 'online']);

    app(Notifier::class)->providerAssignment($booking);

    $log = NotificationLog::query()->where('template', Notifier::PROVIDER_ASSIGNMENT)->sole();

    expect($log->subject)->toContain('కేటాయింపు')
        ->and($log->body)->toContain('నమస్తే '.$provider->name.' గారు');
});

test('timeline entries written by an English operator read in Telugu for a Telugu devotee', function () {
    $devotee = User::factory()->create(['preferred_locale' => 'te']);
    $booking = Booking::factory()->status(BookingStatus::Submitted)->create(['user_id' => $devotee->id]);
    $operator = User::factory()->staff()->create();

    App::setLocale('en');
    app(BookingWorkflow::class)->transition($booking, BookingStatus::UnderReview, $operator, __('Our team started reviewing your request.'));
    app(BookingWorkflow::class)->transition($booking, BookingStatus::AwaitingClarification, $operator, __('We need a few more details: :message', ['message' => 'Gotra please']));

    expect($booking->events()->where('to_status', BookingStatus::AwaitingClarification)->sole()->meta['text'])->toBe(['keys' => ['We need a few more details: :message'], 'params' => ['message' => 'Gotra please']]);

    $this->actingAs($devotee)->get('/te/account/bookings/'.$booking->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('timeline', fn ($timeline) => collect($timeline)->pluck('message')->contains('మా బృందం మీ అభ్యర్థనను పరిశీలించడం ప్రారంభించింది.')
                && collect($timeline)->pluck('message')->contains(fn (?string $message) => $message !== null && str_contains($message, 'Gotra please') && preg_match('/\p{Telugu}/u', $message) === 1)));

    $this->actingAs($devotee)->get('/en/account/bookings/'.$booking->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('timeline', fn ($timeline) => collect($timeline)->pluck('message')->contains('Our team started reviewing your request.')));
});

test('older timeline rows without stored keys are still shown in the reader’s language', function () {
    $devotee = User::factory()->create(['preferred_locale' => 'en']);
    $booking = Booking::factory()->status(BookingStatus::Cancelled)->create(['user_id' => $devotee->id]);

    // Written in Telugu by a Telugu-speaking actor before keys were stored.
    $booking->events()->create([
        'type' => 'status', 'to_status' => BookingStatus::Cancelled, 'actor_type' => 'user', 'visibility' => 'public',
        'message' => __('You cancelled this booking. Estimated refund: :amount.', ['amount' => '₹1,100'], 'te'),
        'created_at' => now(),
    ]);
    $booking->events()->create([
        'type' => 'message', 'actor_type' => 'user', 'visibility' => 'public', 'message' => 'Please call before arriving.', 'created_at' => now(),
    ]);

    $this->actingAs($devotee)->get('/en/account/bookings/'.$booking->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('timeline.0.message', 'You cancelled this booking. Estimated refund: ₹1,100.')
            ->where('timeline.1.message', 'Please call before arriving.')
            ->where('timeline.1.label', 'Message'));
});
