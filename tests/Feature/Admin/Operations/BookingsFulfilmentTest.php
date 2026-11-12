<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\City;
use App\Models\NotificationLog;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * A booking whose service has one linked, bookable provider.
 *
 * @return array{0: Booking, 1: Provider}
 */
function ffBooking(BookingStatus $status, array $attributes = [], array $serviceAttributes = []): array
{
    $service = Service::factory()->create(['duration_minutes' => 60, ...$serviceAttributes]);
    $provider = Provider::factory()->create(['contact_email' => 'priest@example.test', 'contact_phone' => '+91 90000 11111']);
    $service->providers()->attach($provider->id);

    $booking = Booking::factory()->status($status)->create(['service_id' => $service->id, ...$attributes]);

    return [$booking->refresh(), $provider];
}

test('an operator records provider acceptance before issuing the offer', function () {
    [$booking, $provider] = ffBooking(BookingStatus::UnderReview);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('booking.provider_acceptance', null)
            ->where('actions.provider_acceptance', true));

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/provider-acceptance", ['version' => $booking->version, 'provider_id' => $provider->id, 'channel' => 'phone', 'note' => 'Free on Sunday morning.'])
        ->assertSessionHasNoErrors();

    $booking->refresh();

    expect($booking->provider_accepted_at)->not->toBeNull()
        ->and($booking->provider_accepted_recorded_by)->toBe($operator->id)
        ->and($booking->events()->where('type', 'provider_accepted')->where('visibility', 'internal')->exists())->toBeTrue()
        ->and(AuditEvent::where('action', 'booking.provider_accepted')->exists())->toBeTrue();

    $this->actingAs($operator)
        ->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('booking.provider_acceptance.provider_id', $provider->id)
            ->where('booking.provider_acceptance.recorded_by', $operator->name));
});

test('provider acceptance is refused for an unlinked provider or a confirmed booking', function () {
    [$booking] = ffBooking(BookingStatus::UnderReview);
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $stranger = Provider::factory()->create();

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/provider-acceptance", ['version' => $booking->version, 'provider_id' => $stranger->id, 'channel' => 'phone'])
        ->assertSessionHasErrors('provider_id');

    [$confirmed, $provider] = ffBooking(BookingStatus::Confirmed, ['scheduled_start' => now()->addDays(2)]);

    $this->actingAs($operator)
        ->post("/admin/bookings/{$confirmed->id}/provider-acceptance", ['version' => $confirmed->version, 'provider_id' => $provider->id, 'channel' => 'phone'])
        ->assertSessionHasErrors('domain');

    expect($booking->refresh()->provider_accepted_at)->toBeNull()
        ->and($confirmed->refresh()->provider_accepted_at)->toBeNull();
});

test('the assigned provider acknowledgement is recorded only after confirmation', function () {
    [$booking, $provider] = ffBooking(BookingStatus::Confirmed, ['scheduled_start' => now()->addDays(2), 'scheduled_end' => now()->addDays(2)->addHour()]);
    $booking->update(['assigned_provider_id' => $provider->id]);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/provider-acknowledgement", ['version' => $booking->refresh()->version, 'channel' => 'message'])
        ->assertSessionHasNoErrors();

    expect($booking->refresh()->provider_acknowledged_at)->not->toBeNull()
        ->and(AuditEvent::where('action', 'booking.provider_acknowledged')->exists())->toBeTrue();

    [$review] = ffBooking(BookingStatus::UnderReview);

    $this->actingAs($operator)
        ->post("/admin/bookings/{$review->id}/provider-acknowledgement", ['version' => $review->version, 'channel' => 'phone'])
        ->assertSessionHasErrors('domain');
});

test('completion requires an evidence method and stores the evidence', function () {
    [$booking, $provider] = ffBooking(BookingStatus::InProgress, ['scheduled_start' => now()->subHour()]);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/complete", ['version' => $booking->version, 'note' => 'Pooja performed.'])
        ->assertSessionHasErrors('evidence_method');

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/complete", ['version' => $booking->version, 'evidence_method' => 'selfie', 'note' => 'Pooja performed.'])
        ->assertSessionHasErrors('evidence_method');

    expect($booking->refresh()->status)->toBe(BookingStatus::InProgress);

    $this->actingAs($operator)
        ->post("/admin/bookings/{$booking->id}/complete", ['version' => $booking->version, 'evidence_method' => 'devotee_confirmation', 'note' => 'Devotee confirmed by phone.'])
        ->assertSessionHasNoErrors();

    $booking->refresh();

    expect($booking->status)->toBe(BookingStatus::Completed)
        ->and($booking->completion_evidence['method'])->toBe('devotee_confirmation')
        ->and($booking->completion_evidence['note'])->toBe('Devotee confirmed by phone.')
        ->and($booking->completion_evidence['recorded_by'])->toBe($operator->id);

    $this->actingAs($operator)
        ->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('booking.completion_evidence.method_label', 'Devotee confirmed')
            ->where('booking.completion_evidence.recorded_by', $operator->name));
});

test('confirmation emails the provider only service, time in IST, mode and city', function () {
    Mail::fake();
    $city = City::factory()->create(['name' => 'Hyderabad']);
    [$booking, $provider] = ffBooking(BookingStatus::Confirmed, [
        'scheduled_start' => now()->addDays(3)->setTime(2, 0),
        'mode' => 'home',
        'city_id' => $city->id,
        'address' => '12 Temple Street, Banjara Hills',
        'contact_phone' => '+91 98765 43210',
        'participants' => [['name' => 'Lakshmi', 'birth_date' => '1990-04-01']],
    ], ['title' => 'Satyanarayana Pooja']);
    $booking->update(['assigned_provider_id' => $provider->id]);

    app(Notifier::class)->bookingNotice($booking->refresh(), 'booking_confirmed');

    $log = NotificationLog::where('booking_id', $booking->id)->where('template', 'provider_assignment')->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBeNull()
        ->and($log->destination)->not->toContain('priest@')
        ->and($log->status)->toBe('sent');

    Mail::assertSent(TemplateMail::class, function (TemplateMail $mail) use ($booking): bool {
        if (! $mail->hasTo('priest@example.test')) {
            return false;
        }

        expect($mail->bodyText)->toContain('Satyanarayana Pooja')
            ->toContain('IST')
            ->toContain($booking->scheduled_start->copy()->setTimezone('Asia/Kolkata')->format('g:i A'))
            ->toContain('Hyderabad')
            ->toContain('At your home')
            ->not->toContain('Temple Street')
            ->not->toContain('98765')
            ->not->toContain('1990-04-01')
            ->not->toContain('Lakshmi');

        return true;
    });

    app(Notifier::class)->bookingNotice($booking, 'booking_confirmed');

    expect(NotificationLog::where('booking_id', $booking->id)->where('template', 'provider_assignment')->count())->toBe(1);
});

test('no provider notice is sent without consent or a private email', function () {
    Mail::fake();
    [$booking, $provider] = ffBooking(BookingStatus::Confirmed, ['scheduled_start' => now()->addDays(3)]);
    $provider->update(['consent_recorded_at' => null]);
    $booking->update(['assigned_provider_id' => $provider->id]);

    app(Notifier::class)->bookingNotice($booking->refresh(), 'booking_confirmed');

    expect(NotificationLog::where('template', 'provider_assignment')->exists())->toBeFalse();
});

test('the offer form receives fee defaults from the service', function () {
    [$booking] = ffBooking(BookingStatus::UnderReview, [], ['platform_fee_minor' => 9900, 'materials_fee_minor' => 45000, 'tax_percent' => 18]);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('offerOptions.fee_defaults.platform_fee_minor', 9900)
            ->where('offerOptions.fee_defaults.materials_minor', 45000)
            ->where('offerOptions.fee_defaults.tax_percent', 18));
});

test('the queue filters by a specific operator, date range and sort order', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $other = User::factory()->staff(Role::BookingOperator)->create();

    $mine = Booking::factory()->status(BookingStatus::UnderReview)->create(['operator_id' => $operator->id, 'preferred_date' => '2026-12-05', 'submitted_at' => now()->subDays(2)]);
    $theirs = Booking::factory()->status(BookingStatus::UnderReview)->create(['operator_id' => $other->id, 'preferred_date' => '2026-12-06', 'submitted_at' => now()->subDay()]);
    $scheduled = Booking::factory()->status(BookingStatus::Confirmed)->create(['operator_id' => $other->id, 'preferred_date' => '2026-11-01', 'scheduled_start' => '2026-12-06 04:00:00']);

    $this->actingAs($operator)
        ->get("/admin/bookings?assignee={$other->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.assignee', (string) $other->id)
            ->where('bookings.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$theirs->id, $scheduled->id])->sort()->values()->all())
            ->where('options.assignees', fn ($options) => collect($options)->pluck('value')->contains((string) $other->id)));

    $this->actingAs($operator)
        ->get('/admin/bookings?date_from=2026-12-06&date_to=2026-12-06')
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$theirs->id, $scheduled->id])->sort()->values()->all()));

    $this->actingAs($operator)
        ->get('/admin/bookings?sort=newest&group=new')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'newest')
            ->where('bookings.data.0.id', $theirs->id)
            ->where('bookings.data.1.id', $mine->id));

    $this->actingAs($operator)
        ->get('/admin/bookings?assignee=999999&sort=sideways&date_from=yesterday')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.assignee', '')
            ->where('filters.sort', '')
            ->where('filters.date_from', ''));
});
