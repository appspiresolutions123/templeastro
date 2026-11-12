<?php

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\Role;
use App\Enums\SlotStatus;
use App\Models\AuditEvent;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\ProviderBlackout;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * A slot at a provider-local date and time.
 */
function boSlot(Provider $provider, string $date, string $time, array $attributes = []): AvailabilitySlot
{
    $timezone = $provider->timezone ?? 'Asia/Kolkata';
    $start = Carbon::parse("{$date} {$time}", $timezone)->utc();

    return AvailabilitySlot::factory()->create([
        'provider_id' => $provider->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHour(),
        'timezone' => $timezone,
        'buffer_minutes' => 0,
        ...$attributes,
    ]);
}

test('a blackout blocks open slots in its range, keeps reserved ones and shows in the calendar', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['timezone' => 'Asia/Kolkata']);
    $day = now('Asia/Kolkata')->addDays(4)->toDateString();
    $nextDay = now('Asia/Kolkata')->addDays(5)->toDateString();

    $inside = boSlot($provider, $day, '09:00');
    $reserved = boSlot($provider, $day, '15:00');
    $reserved->holds()->create(['booking_id' => Booking::factory()->create()->id, 'status' => HoldStatus::Committed]);
    $outside = boSlot($provider, $nextDay, '09:00');
    $otherProvider = boSlot(Provider::factory()->create(), $day, '09:00');

    $this->actingAs($operator)->post('/admin/availability/blackouts', [
        'provider_id' => $provider->id,
        'starts_on' => $day,
        'starts_time' => '00:00',
        'ends_on' => $day,
        'ends_time' => '23:59',
        'reason' => 'Family function',
    ])->assertSessionHasNoErrors();

    $blackout = ProviderBlackout::sole();

    expect($blackout->starts_at->toDateTimeString())->toBe(Carbon::parse("{$day} 00:00", 'Asia/Kolkata')->utc()->toDateTimeString())
        ->and($inside->refresh()->status)->toBe(SlotStatus::Blocked)
        ->and($inside->provider_blackout_id)->toBe($blackout->id)
        ->and($reserved->refresh()->status)->toBe(SlotStatus::Open)
        ->and($outside->refresh()->status)->toBe(SlotStatus::Open)
        ->and($otherProvider->refresh()->status)->toBe(SlotStatus::Open)
        ->and(AuditEvent::where('action', 'availability.blackout_added')->value('meta'))->toMatchArray(['blocked_slots' => 1, 'reserved_slots' => 1]);

    $this->actingAs($operator)
        ->get("/admin/availability?provider={$provider->id}&week={$day}")
        ->assertInertia(fn (Assert $page) => $page
            ->has('blackouts', 1)
            ->where('blackouts.0.reason', 'Family function')
            ->where('blackouts.0.blocked_slots', 1));
});

test('new slots cannot be created inside a blackout, singly or by a pattern', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['timezone' => 'Asia/Kolkata']);
    $day = now('Asia/Kolkata')->addDays(4)->startOfDay();
    ProviderBlackout::factory()->create([
        'provider_id' => $provider->id,
        'starts_at' => $day->copy()->utc(),
        'ends_at' => $day->copy()->addDay()->utc(),
        'reason' => 'Temple festival duty',
    ]);

    $this->actingAs($operator)->post('/admin/availability/slots', [
        'provider_id' => $provider->id,
        'date' => $day->toDateString(),
        'start_time' => '10:00',
        'duration_minutes' => 60,
        'capacity' => 1,
        'buffer_minutes' => 0,
    ])->assertSessionHasErrors('domain');

    $this->actingAs($operator)->post('/admin/availability/recurring', [
        'provider_id' => $provider->id,
        'start_date' => $day->toDateString(),
        'weeks' => 1,
        'days' => [1, 2, 3, 4, 5, 6, 7],
        'times' => ['10:00'],
        'duration_minutes' => 60,
        'capacity' => 1,
        'buffer_minutes' => 0,
    ])->assertSessionHasNoErrors();

    $dates = $provider->slots()->get()->map(fn (AvailabilitySlot $slot) => $slot->starts_at->copy()->setTimezone('Asia/Kolkata')->toDateString());

    expect($dates)->toHaveCount(6)
        ->and($dates->contains($day->toDateString()))->toBeFalse();
});

test('a blocked slot inside a blackout cannot be re-opened, and removing the blackout re-opens it', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['timezone' => 'Asia/Kolkata']);
    $day = now('Asia/Kolkata')->addDays(4)->toDateString();
    $slot = boSlot($provider, $day, '09:00');

    $this->actingAs($operator)->post('/admin/availability/blackouts', [
        'provider_id' => $provider->id, 'starts_on' => $day, 'starts_time' => '06:00', 'ends_on' => $day, 'ends_time' => '12:00', 'reason' => 'Travel',
    ]);

    $this->actingAs($operator)->post("/admin/availability/slots/{$slot->id}/unblock", ['note' => null])->assertSessionHasErrors('domain');
    expect($slot->refresh()->status)->toBe(SlotStatus::Blocked);

    $blackout = ProviderBlackout::sole();
    $this->actingAs($operator)->delete("/admin/availability/blackouts/{$blackout->id}")->assertSessionHasNoErrors();

    expect(ProviderBlackout::count())->toBe(0)
        ->and($slot->refresh()->status)->toBe(SlotStatus::Open)
        ->and($slot->provider_blackout_id)->toBeNull()
        ->and(AuditEvent::where('action', 'availability.blackout_removed')->exists())->toBeTrue();
});

test('blackout ranges must end after they start and need a reason and availability permission', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create();
    $day = now('Asia/Kolkata')->addDays(4)->toDateString();

    $this->actingAs($operator)->post('/admin/availability/blackouts', [
        'provider_id' => $provider->id, 'starts_on' => $day, 'starts_time' => '12:00', 'ends_on' => $day, 'ends_time' => '09:00', 'reason' => 'Travel',
    ])->assertSessionHasErrors('ends_on');

    $this->actingAs($operator)->post('/admin/availability/blackouts', [
        'provider_id' => $provider->id, 'starts_on' => $day, 'starts_time' => '09:00', 'ends_on' => $day, 'ends_time' => '12:00', 'reason' => '',
    ])->assertSessionHasErrors('reason');

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->post('/admin/availability/blackouts', [
        'provider_id' => $provider->id, 'starts_on' => $day, 'starts_time' => '09:00', 'ends_on' => $day, 'ends_time' => '12:00', 'reason' => 'Travel',
    ])->assertForbidden();

    expect(ProviderBlackout::count())->toBe(0);
});

test('an offer at a manual time inside a blackout is refused', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['timezone' => 'Asia/Kolkata']);
    $service = Service::factory()->create(['duration_minutes' => 60]);
    $service->providers()->attach($provider->id);
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create(['service_id' => $service->id]);
    $day = now('Asia/Kolkata')->addDays(6)->startOfDay();
    ProviderBlackout::factory()->create(['provider_id' => $provider->id, 'starts_at' => $day->copy()->utc(), 'ends_at' => $day->copy()->addDay()->utc(), 'reason' => 'Travel']);

    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/offer", [
        'version' => $booking->refresh()->version,
        'provider_id' => $provider->id,
        'starts_on' => $day->toDateString(),
        'starts_time' => '10:00',
        'base' => '2500',
        'expires_in_hours' => 48,
    ])->assertSessionHasErrors('starts_time');

    expect($booking->quotes()->count())->toBe(0);
});
