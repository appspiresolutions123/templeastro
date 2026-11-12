<?php

use App\Enums\BookingStatus;
use App\Mail\TemplateMail;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Notifications\MessagingPreferences;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
});

/**
 * A confirmed booking whose devotee has a phone number and the given channel consents.
 *
 * @param  list<string>  $channels
 */
function bookingForChannels(array $channels, ?string $phone = '+91 98480 12345'): Booking
{
    $user = User::factory()->create(['phone' => $phone, 'preferred_locale' => 'en']);

    foreach ($channels as $channel) {
        Consent::record($user, MessagingPreferences::PURPOSES[$channel]);
    }

    return Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $user->id, 'scheduled_start' => now()->addDays(3)]);
}

test('dummy SMS and WhatsApp drivers keep the rendered message and never contact a provider', function () {
    $booking = bookingForChannels(['sms', 'whatsapp']);

    app(Notifier::class)->bookingNotice($booking, 'booking_completed');

    $logs = NotificationLog::query()->where('booking_id', $booking->id)->get()->keyBy('channel');

    expect($logs->keys()->sort()->values()->all())->toBe(['mail', 'sms', 'whatsapp']);

    foreach (['sms', 'whatsapp'] as $channel) {
        $log = $logs[$channel];

        expect($log->status)->toBe('sent')
            ->and($log->provider)->toBe('dummy')
            ->and($log->provider_message_id)->toStartWith("dummy-{$channel}-")
            ->and($log->body)->toContain($booking->reference)
            ->and($log->destination)->not->toContain('9848012345')
            ->and($log->recipient_hash)->toBe(NotificationLog::recipientHash('+919848012345'));
    }

    expect($logs['sms']->body)->toStartWith('Temple Astro: ')
        ->and(mb_strlen($logs['sms']->body))->toBeLessThanOrEqual(459)
        ->and($logs['whatsapp']->body)->toStartWith('*')
        ->and($logs['mail']->subject)->not->toBeNull()
        ->and(DB::table('notification_logs')->where('channel', 'sms')->value('body'))->not->toContain($booking->reference);

    // Only the email went through the mailer; the dummy channels made no HTTP or mail calls.
    Mail::assertSent(TemplateMail::class, 1);
    Mail::assertSent(TemplateMail::class, fn (TemplateMail $mail) => $mail->hasTo($booking->user->email));
});

test('phone channels need both a phone number and a granted consent', function (array $channels, ?string $phone, array $expected) {
    $booking = bookingForChannels($channels, $phone);

    app(Notifier::class)->bookingNotice($booking, 'booking_completed');

    expect(NotificationLog::query()->where('booking_id', $booking->id)->orderBy('id')->pluck('channel')->all())->toBe($expected);
})->with([
    'no consent' => [[], '+91 98480 12345', ['mail']],
    'consent without a phone' => [['sms', 'whatsapp'], null, ['mail']],
    'SMS only' => [['sms'], '+91 98480 12345', ['mail', 'sms']],
]);

test('a withdrawn consent stops the channel', function () {
    $booking = bookingForChannels(['sms']);
    Consent::record($booking->user, 'sms_notices', null, null, false);

    app(Notifier::class)->bookingNotice($booking, 'booking_completed');

    expect(NotificationLog::query()->where('booking_id', $booking->id)->pluck('channel')->all())->toBe(['mail']);
});

test('devotees choose SMS and WhatsApp in preferences and each change records consent', function () {
    $user = User::factory()->create(['phone' => null]);

    $this->actingAs($user)->put('/en/account/preferences/messaging', ['phone' => '', 'sms' => true, 'whatsapp' => false])
        ->assertSessionHasErrors('phone');

    $this->put('/en/account/preferences/messaging', ['phone' => '+91 98480 12345', 'sms' => true, 'whatsapp' => false])->assertRedirect();
    $this->put('/en/account/preferences/messaging', ['phone' => '+91 98480 12345', 'sms' => true, 'whatsapp' => false])->assertRedirect();

    expect($user->refresh()->phone)->toBe('+91 98480 12345')
        ->and(Consent::query()->where('user_id', $user->id)->where('purpose', 'sms_notices')->pluck('granted')->all())->toBe([true])
        ->and(Consent::query()->where('user_id', $user->id)->where('purpose', 'whatsapp_notices')->exists())->toBeFalse();

    $this->put('/en/account/preferences/messaging', ['phone' => '+91 98480 12345', 'sms' => false, 'whatsapp' => true])->assertRedirect();

    expect(app(MessagingPreferences::class)->channelsFor($user->refresh()))->toBe(['mail', 'whatsapp'])
        ->and(Consent::query()->where('user_id', $user->id)->where('purpose', 'sms_notices')->latest('id')->value('granted'))->toBeFalse();

    $this->get('/en/account/preferences')->assertInertia(fn ($page) => $page
        ->where('messaging.phone', '+91 98480 12345')
        ->where('messaging.sms.enabled', false)
        ->where('messaging.whatsapp.enabled', true));
});

test('a misconfigured phone channel is reported without blocking the email notice', function () {
    Exceptions::fake();
    config(['temple.messaging.sms' => 'acme']);
    $booking = bookingForChannels(['sms']);

    $log = app(Notifier::class)->bookingNotice($booking, 'booking_completed');

    expect($log->channel)->toBe('mail')
        ->and(NotificationLog::query()->where('booking_id', $booking->id)->pluck('channel')->all())->toBe(['mail']);

    Exceptions::assertReported(fn (InvalidArgumentException $e) => str_contains($e->getMessage(), 'No messaging driver [acme]'));
});
