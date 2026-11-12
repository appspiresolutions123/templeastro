<?php

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\QuoteStatus;
use App\Jobs\SendNotification;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\Quote;
use App\Models\Setting;
use App\Models\SupportCase;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

test('notices are queued as a retrying job and the log starts queued', function () {
    Queue::fake();
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addDays(2)]);

    $log = app(Notifier::class)->bookingNotice($booking, 'booking_confirmed');

    expect($log->refresh()->status)->toBe('queued')->and($log->attempts)->toBe(0);

    Queue::assertPushed(SendNotification::class, fn (SendNotification $job) => $job->log->is($log)
        && $job->email === $booking->user->email
        && $job->tries === 4
        && $job->backoff() === [60, 300, 900]);
});

test('each failed attempt is recorded and the final failure marks the log failed without touching the booking', function () {
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addDays(2)]);
    $log = NotificationLog::create(['user_id' => $booking->user_id, 'booking_id' => $booking->id, 'template' => 'booking_confirmed', 'destination' => 'x', 'status' => 'queued']);
    $job = new SendNotification($log, 'devotee@example.test', ['subject' => 'Confirmed', 'body' => 'Body']);

    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

    foreach (range(1, 4) as $attempt) {
        expect(fn () => $job->handle())->toThrow(RuntimeException::class);
        expect($log->refresh()->attempts)->toBe($attempt)->and($log->status)->toBe('retrying');
    }

    $job->failed(new RuntimeException('smtp down'));

    expect($log->refresh()->status)->toBe('failed')
        ->and($log->last_error)->toContain('smtp down')
        ->and($booking->refresh()->status)->toBe(BookingStatus::Confirmed);
});

test('a retry that succeeds marks the log sent', function () {
    Mail::fake();
    $log = NotificationLog::create(['template' => 'booking_confirmed', 'destination' => 'x', 'status' => 'retrying', 'attempts' => 1, 'last_error' => 'timeout']);

    (new SendNotification($log, 'devotee@example.test', ['subject' => 'Confirmed', 'body' => 'Body']))->handle();

    expect($log->refresh()->status)->toBe('sent')
        ->and($log->attempts)->toBe(2)
        ->and($log->last_error)->toBeNull()
        ->and($log->sent_at)->not->toBeNull();
});

test('reminders go out 24 hours and 2 hours before, once each', function () {
    Mail::fake();
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addHours(20)]);
    $later = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addDays(3)]);
    $pending = Booking::factory()->status(BookingStatus::AwaitingPayment)->create(['scheduled_start' => now()->addHours(5)]);

    $this->artisan('bookings:send-reminders')->assertSuccessful();
    $this->artisan('bookings:send-reminders')->assertSuccessful();

    $templates = fn (Booking $b) => NotificationLog::where('booking_id', $b->id)->pluck('template')->all();

    expect($templates($booking))->toBe(['reminder_24h'])
        ->and($templates($later))->toBe([])
        ->and($templates($pending))->toBe([]);

    $this->travel(19)->hours();
    $this->artisan('bookings:send-reminders')->assertSuccessful();
    $this->artisan('bookings:send-reminders')->assertSuccessful();

    expect($templates($booking))->toBe(['reminder_24h', 'reminder_2h'])
        ->and($booking->events()->where('type', 'reminder')->count())->toBe(2);
});

test('a rescheduled appointment gets fresh reminders', function () {
    Mail::fake();
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addHours(20)]);

    $this->artisan('bookings:send-reminders');
    $booking->update(['scheduled_start' => now()->addHours(22)]);
    $this->artisan('bookings:send-reminders');

    expect(NotificationLog::where('booking_id', $booking->id)->where('template', 'reminder_24h')->count())->toBe(2);
});

test('overdue reviews, expiring offers and unacknowledged appointments escalate once to an internal priority case', function () {
    Mail::fake();
    Setting::create(['group' => 'operations', 'key' => 'operations.review_sla_hours', 'value' => 24, 'label' => 'SLA']);

    $overdue = Booking::factory()->status(BookingStatus::UnderReview)->create(['submitted_at' => now()->subDays(5)]);
    $fresh = Booking::factory()->status(BookingStatus::Submitted)->create(['submitted_at' => now()->subHours(2)]);

    $offer = Booking::factory()->status(BookingStatus::OfferIssued)->create();
    Quote::factory()->create(['booking_id' => $offer->id, 'status' => QuoteStatus::Issued, 'expires_at' => now()->addHours(3)]);
    $distantOffer = Booking::factory()->status(BookingStatus::OfferIssued)->create();
    Quote::factory()->create(['booking_id' => $distantOffer->id, 'status' => QuoteStatus::Issued, 'expires_at' => now()->addHours(30)]);

    $unacknowledged = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addHours(10)]);
    $acknowledged = Booking::factory()->status(BookingStatus::Confirmed)->create(['scheduled_start' => now()->addHours(10), 'provider_acknowledged_at' => now()]);

    $this->artisan('bookings:escalate')->assertSuccessful();
    $this->artisan('bookings:escalate')->assertSuccessful();

    foreach ([$overdue, $offer, $unacknowledged] as $booking) {
        $case = SupportCase::where('booking_id', $booking->id)->sole();

        expect($case->source)->toBe('escalation')
            ->and($case->user_id)->toBeNull()
            ->and($case->status)->toBe(CaseStatus::Open)
            ->and($case->priority)->toBeIn(['high', 'urgent'])
            ->and($case->messages()->where('is_internal', true)->count())->toBe(1)
            ->and($booking->events()->where('type', 'escalation')->where('visibility', 'internal')->count())->toBe(1);
    }

    foreach ([$fresh, $distantOffer, $acknowledged] as $booking) {
        expect(SupportCase::where('booking_id', $booking->id)->exists())->toBeFalse()
            ->and($booking->events()->where('type', 'escalation')->exists())->toBeFalse();
    }

    expect(SupportCase::where('booking_id', $unacknowledged->id)->value('priority'))->toBe('urgent')
        ->and($overdue->refresh()->status)->toBe(BookingStatus::UnderReview);
});

test('a second escalation reason is attached to the open escalation case', function () {
    Mail::fake();
    $booking = Booking::factory()->status(BookingStatus::OfferIssued)->create(['submitted_at' => now()->subDays(5)]);
    Quote::factory()->create(['booking_id' => $booking->id, 'status' => QuoteStatus::Issued, 'expires_at' => now()->addHours(2)]);

    $this->artisan('bookings:escalate');

    $replacement = Quote::factory()->create(['booking_id' => $booking->id, 'version' => 9, 'status' => QuoteStatus::Issued, 'expires_at' => now()->addHours(4)]);
    $this->artisan('bookings:escalate');

    $case = SupportCase::where('booking_id', $booking->id)->sole();

    expect($case->messages()->count())->toBe(2)
        ->and($booking->events()->where('type', 'escalation')->count())->toBe(2)
        ->and($replacement->exists)->toBeTrue();
});

test('review escalation counts staffed hours only', function () {
    Mail::fake();
    $this->travelTo(now('Asia/Kolkata')->next('Monday')->setTime(10, 0));

    $saturdayEvening = Booking::factory()->status(BookingStatus::Submitted)->create([
        'submitted_at' => now('Asia/Kolkata')->previous('Saturday')->setTime(19, 0)->utc(),
    ]);

    $this->artisan('bookings:escalate');

    expect(SupportCase::where('booking_id', $saturdayEvening->id)->exists())->toBeFalse();

    $this->travel(2)->days();
    $this->artisan('bookings:escalate');

    expect(SupportCase::where('booking_id', $saturdayEvening->id)->exists())->toBeTrue();
});
