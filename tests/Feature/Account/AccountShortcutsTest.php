<?php

use App\Enums\BookingStatus;
use App\Http\Controllers\Account\SecurityController;
use App\Models\Booking;
use App\Models\LoginCode;
use App\Models\NotificationLog;
use App\Models\Participant;
use App\Models\Service;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->devotee = User::factory()->create();
});

/**
 * The decrypted wizard draft for a service, as the booking wizard would read it.
 *
 * @return array<string, mixed>|null
 */
function wizardDraft(Service $service): ?array
{
    $stored = session('booking_drafts.'.$service->id);

    return is_string($stored) ? json_decode(Crypt::decryptString($stored), true) : null;
}

test('the notification centre lists notices once each, newest first, and hides one-time codes', function () {
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $this->devotee->id, 'scheduled_start' => now()->addDays(3)]);
    $this->devotee->update(['phone' => '+91 98480 12345']);
    app(Notifier::class)->bookingNotice($booking, 'request_received');
    $this->travel(1)->minutes();
    app(Notifier::class)->bookingNotice($booking, 'booking_confirmed');
    app(Notifier::class)->loginCode($this->devotee->email, '123456', 10);
    $someoneElse = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addDays(3)]);
    app(Notifier::class)->bookingNotice($someoneElse, 'booking_confirmed');

    $this->actingAs($this->devotee)->get('/en/account/notifications')
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/Notifications')
            ->where('counts', ['all' => 2, 'unread' => 2])
            ->where('unreadNotices', 2)
            ->where('notices.data.0.kind', 'booking_confirmed')
            ->where('notices.data.0.title', 'Booking confirmed')
            ->where('notices.data.0.booking.reference', $booking->reference)
            ->where('notices.data.0.href', '/en/account/bookings/'.$booking->id)
            ->where('notices.data.0.read', false)
            ->where('notices.data.0.preview', fn (string $preview) => ! str_contains($preview, 'Namaste') && str_contains($preview, 'confirmed'))
            ->where('notices.data.1.kind', 'request_received'));

    $this->get('/te/account/notifications')
        ->assertInertia(fn (Assert $page) => $page->where('notices.data.0.title', 'బుకింగ్ నిర్ధారించబడింది'));
});

test('opening a notice marks it read and goes to the booking; mark all clears the rest', function () {
    $booking = Booking::factory()->status(BookingStatus::OfferIssued)->create(['user_id' => $this->devotee->id]);
    $offer = app(Notifier::class)->bookingNotice($booking, 'offer_issued');
    app(Notifier::class)->bookingNotice($booking, 'request_received');
    $foreign = app(Notifier::class)->bookingNotice(Booking::factory()->status(BookingStatus::OfferIssued)->create(), 'offer_issued');

    $this->actingAs($this->devotee)->get("/en/account/notifications/{$offer->id}/open")
        ->assertRedirect('/en/account/bookings/'.$booking->id);

    expect($offer->refresh()->read_at)->not->toBeNull();

    $this->get("/en/account/notifications/{$foreign->id}/open")->assertNotFound();

    $this->get('/en/account/notifications?show=unread')
        ->assertInertia(fn (Assert $page) => $page->where('counts.unread', 1)->has('notices.data', 1));

    $this->post('/en/account/notifications/read')->assertRedirect();

    expect(NotificationLog::query()->where('user_id', $this->devotee->id)->where('channel', 'mail')->whereNull('read_at')->count())->toBe(0)
        ->and($foreign->refresh()->read_at)->toBeNull();
});

test('book again copies the earlier details into a new wizard draft', function () {
    $service = Service::factory()->create();
    $booking = Booking::factory()->status(BookingStatus::Completed)->create([
        'user_id' => $this->devotee->id,
        'service_id' => $service->id,
        'mode' => 'online',
        'contact_name' => 'Sita Devi',
        'intake' => ['purpose' => 'Griha shanti', 'notes' => 'Morning preferred'],
        'participants' => [['name' => 'Sita', 'relation' => 'Self', 'gotra' => 'Kashyapa'], ['name' => 'Ravi', 'relation' => 'Son', 'gotra' => 'Unknown / prefer not to say']],
    ]);

    $this->actingAs($this->devotee)->get('/en/account/bookings/'.$booking->id)
        ->assertInertia(fn (Assert $page) => $page->where('actions.can_rebook', true));

    $this->post("/en/account/bookings/{$booking->id}/book-again")
        ->assertRedirect(route('booking.details', ['serviceId' => $service->id]));

    $draft = wizardDraft($service);

    expect($draft['details']['contact_name'])->toBe('Sita Devi')
        ->and($draft['details']['mode'])->toBe('online')
        ->and($draft['details']['purpose'])->toBe('Griha shanti')
        ->and($draft['details']['notes'])->toBe('Morning preferred')
        ->and($draft['details']['participants'])->toBe([
            ['name' => 'Sita', 'relation' => 'Self', 'gotra_unknown' => false, 'gotra' => 'Kashyapa'],
            ['name' => 'Ravi', 'relation' => 'Son', 'gotra_unknown' => true, 'gotra' => null],
        ])
        ->and($draft['schedule'])->toBeNull();
});

test('book again is refused for open bookings, paused services and other people’s bookings', function () {
    $open = Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $this->devotee->id, 'scheduled_start' => now()->addDays(3)]);
    $paused = Booking::factory()->status(BookingStatus::Completed)->create(['user_id' => $this->devotee->id, 'service_id' => Service::factory()->create(['status' => 'paused'])->id]);
    $foreign = Booking::factory()->status(BookingStatus::Completed)->create();

    $this->actingAs($this->devotee);

    $this->post("/en/account/bookings/{$open->id}/book-again")->assertRedirect()->assertSessionMissing('booking_drafts.'.$open->service_id);
    $this->post("/en/account/bookings/{$paused->id}/book-again")->assertSessionMissing('booking_drafts.'.$paused->service_id);
    $this->post("/en/account/bookings/{$foreign->id}/book-again")->assertNotFound();

    $this->get('/en/account/bookings/'.$open->id)->assertInertia(fn (Assert $page) => $page->where('actions.can_rebook', false));
});

test('book for this day picks the observance date and the family member', function () {
    $service = Service::factory()->create(['lead_time_hours' => 24]);
    $member = Participant::factory()->create(['user_id' => $this->devotee->id]);
    $day = CarbonImmutable::now('Asia/Kolkata')->addDays(10)->toDateString();

    $this->actingAs($this->devotee)
        ->post('/en/account/family/book-for-day', ['service_id' => $service->id, 'date' => $day, 'participant_id' => $member->id])
        ->assertRedirect(route('booking.details', ['serviceId' => $service->id, 'for' => $member->id]));

    expect(wizardDraft($service)['schedule'])->toBe(['preferred_date' => $day, 'preferred_window' => null, 'requested_provider_id' => null]);

    // Beyond the three-week window the date is not kept, and another family's member is ignored.
    $other = Participant::factory()->create();
    $later = Service::factory()->create();

    $this->post('/en/account/family/book-for-day', ['service_id' => $later->id, 'date' => now()->addDays(40)->toDateString(), 'participant_id' => $other->id])
        ->assertRedirect(route('booking.details', ['serviceId' => $later->id]));

    expect(wizardDraft($later)['schedule'])->toBeNull();

    $this->post('/en/account/family/book-for-day', ['service_id' => $service->id, 'date' => now()->subDay()->toDateString()])
        ->assertSessionHasErrors('date');
});

test('the family timeline marks festivals and family dates as bookable with the member', function () {
    $member = Participant::factory()->create(['user_id' => $this->devotee->id, 'birth_date' => now('Asia/Kolkata')->addDays(5)->subYears(30)->toDateString()]);

    $this->actingAs($this->devotee)->get('/en/account/family')
        ->assertInertia(fn (Assert $page) => $page->where('timeline', fn ($timeline) => collect($timeline)->contains(
            fn (array $item) => $item['kind'] === 'family' && $item['bookable'] === true && $item['participant_id'] === $member->id,
        )));
});

test('the security page lists this user’s devices and recent sign-ins, and signs out one device', function () {
    config(['session.driver' => 'database']);
    $phone = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36';
    DB::table('sessions')->insert([
        ['id' => 'other-device-session', 'user_id' => $this->devotee->id, 'ip_address' => '203.0.113.42', 'user_agent' => $phone, 'payload' => '', 'last_activity' => now()->subMinutes(5)->getTimestamp()],
        ['id' => 'someone-else-session', 'user_id' => User::factory()->create()->id, 'ip_address' => '198.51.100.7', 'user_agent' => $phone, 'payload' => '', 'last_activity' => now()->getTimestamp()],
    ]);
    LoginCode::create(['email' => $this->devotee->email, 'code_hash' => 'x', 'ip_address' => '203.0.113.42', 'expires_at' => now(), 'consumed_at' => now()->subHour()]);
    LoginCode::create(['email' => $this->devotee->email, 'code_hash' => 'y', 'expires_at' => now(), 'consumed_at' => null]);

    $token = substr(hash('sha256', 'other-device-session'), 0, 16);

    $this->actingAs($this->devotee)->get('/en/account/security')
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/Security')
            ->where('sessionsAvailable', true)
            ->where('sessions', fn ($sessions) => collect($sessions)->contains(fn ($s) => $s['id'] === $token && $s['device'] === 'Chrome on Android' && $s['ip'] === '203.0.113.•')
                && ! collect($sessions)->contains(fn ($s) => $s['ip'] === '198.51.100.•'))
            ->has('signIns', 1)
            ->where('signIns.0.ip', '203.0.113.•'));

    $this->delete('/en/account/security/sessions/'.$token)->assertRedirect();

    expect(DB::table('sessions')->where('id', 'other-device-session')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'someone-else-session')->exists())->toBeTrue();

    $this->delete('/en/account/security/sessions/'.substr(hash('sha256', 'someone-else-session'), 0, 16))->assertNotFound();
});

test('device names are readable', function () {
    expect(SecurityController::device('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'))->toBe('Safari on iPhone')
        ->and(SecurityController::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 Edg/130.0'))->toBe('Edge on Windows')
        ->and(SecurityController::device(''))->toBe('Unknown device');
});
