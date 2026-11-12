<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Account\DataExportService;
use App\Services\Identity\LoginCodeService;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->devotee = User::factory()->create(['email' => 'devotee@example.com', 'phone' => '+91 98480 12345']);
    Consent::record($this->devotee, 'sms_notices');
    $this->booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $this->devotee->id, 'scheduled_start' => now()->addDays(2)]);
});

test('only staff with the messages permission can open the outbox', function () {
    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())->get('/admin/outbox')->assertForbidden();
    $this->actingAs($this->devotee)->get('/admin/outbox')->assertForbidden();

    foreach ([Role::SupportAgent, Role::Admin] as $role) {
        $this->actingAs(User::factory()->staff($role)->create())->get('/admin/outbox')->assertOk();
    }
});

test('the outbox filters by channel, status, template, recipient, booking and date', function () {
    app(Notifier::class)->bookingNotice($this->booking, 'booking_completed');
    $other = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addDays(4)]);
    app(Notifier::class)->bookingNotice($other, 'booking_cancelled');
    NotificationLog::query()->where('booking_id', $other->id)->update(['created_at' => now()->subDays(10), 'status' => 'failed']);

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create());
    $count = fn (string $query) => $this->get('/admin/outbox?'.$query)->viewData('page')['props']['messages']['total'];

    expect($count(''))->toBe(3)
        ->and($count('channel=sms'))->toBe(1)
        ->and($count('status=failed'))->toBe(1)
        ->and($count('template=booking_cancelled'))->toBe(1)
        ->and($count('q='.strtolower($this->booking->reference)))->toBe(2)
        ->and($count('q=devotee@example'))->toBe(2)
        ->and($count('q=9848012345'))->toBe(1)
        ->and($count('from='.now('Asia/Kolkata')->toDateString()))->toBe(2)
        ->and($count('to='.now('Asia/Kolkata')->subDays(5)->toDateString()))->toBe(1);

    $sms = NotificationLog::query()->where('channel', 'sms')->sole();

    $this->get('/admin/outbox?message='.$sms->id)->assertInertia(fn (Assert $page) => $page
        ->component('admin/outbox/Index')
        ->where('selected.id', $sms->id)
        ->where('selected.channel', 'sms')
        ->where('selected.provider', 'dummy')
        ->where('selected.body', fn (string $body) => str_contains($body, $this->booking->reference))
        ->where('selected.destination', fn (string $destination) => ! str_contains($destination, '9848012345'))
        ->where('messages.data.0.subject', fn ($subject) => is_string($subject)));
});

test('sign-in codes are readable outside production and opening one is audited', function () {
    app(LoginCodeService::class)->issue('devotee@example.com', '127.0.0.1');
    $log = NotificationLog::query()->where('template', 'login_code')->sole();
    $code = substr((string) $log->subject, -6);

    expect($log->is_sensitive)->toBeTrue()
        ->and($log->user_id)->toBe($this->devotee->id)
        ->and($log->status)->toBe('sent')
        ->and($code)->toMatch('/^\d{6}$/')
        ->and($log->body)->toContain($code);

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get('/admin/outbox?message='.$log->id)
        ->assertInertia(fn (Assert $page) => $page->where('selected.redacted', false)->where('selected.body', fn (string $body) => str_contains($body, $code)));

    expect(AuditEvent::query()->where('action', 'notification.viewed')->where('subject_id', $log->id)->exists())->toBeTrue();
});

test('in production sign-in codes are never stored or shown and the dev inbox does not exist', function () {
    app()->detectEnvironment(fn () => 'production');

    app(LoginCodeService::class)->issue('devotee@example.com', '127.0.0.1');
    $log = NotificationLog::query()->where('template', 'login_code')->sole();

    Mail::assertSent(TemplateMail::class, fn (TemplateMail $mail) => preg_match('/\d{6}/', $mail->subjectLine) === 1);

    expect($log->body)->not->toMatch('/\d{6}/')
        ->and($log->subject)->not->toMatch('/\d{6}/')
        ->and($log->displayBody())->toBe(NotificationLog::REDACTED);

    $this->actingAs($this->devotee)->get('/en/account/dev-inbox')->assertNotFound();
});

test('the dev inbox shows the devotee only their own messages, including sign-in codes', function () {
    app(LoginCodeService::class)->issue('devotee@example.com', '127.0.0.1');
    app(Notifier::class)->bookingNotice($this->booking, 'booking_completed');
    $stranger = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addDays(4)]);
    app(Notifier::class)->bookingNotice($stranger, 'booking_completed');

    $this->actingAs($this->devotee)->get('/en/account/dev-inbox')->assertInertia(fn (Assert $page) => $page
        ->component('account/DevInbox')
        ->has('messages', 3)
        ->where('messages.2.is_sensitive', true)
        ->where('messages.2.body', fn (string $body) => preg_match('/\d{6}/', $body) === 1)
        ->where('messages.0.channel', 'sms'));
});

test('the devotee’s messages are part of their data export, with codes redacted', function () {
    Storage::fake('local');
    app(LoginCodeService::class)->issue('devotee@example.com', '127.0.0.1');
    app(Notifier::class)->bookingNotice($this->booking, 'booking_completed');

    $request = app(DataExportService::class)->export($this->devotee);
    $export = json_decode(Storage::disk('local')->get($request->export_path), true);

    expect($export['messages'])->toHaveCount(3)
        ->and(collect($export['messages'])->pluck('channel')->sort()->values()->all())->toBe(['mail', 'mail', 'sms'])
        ->and(collect($export['messages'])->firstWhere('type', 'Login code')['body'])->toBe(NotificationLog::REDACTED)
        ->and(collect($export['messages'])->firstWhere('channel', 'sms')['body'])->toContain($this->booking->reference);
});
