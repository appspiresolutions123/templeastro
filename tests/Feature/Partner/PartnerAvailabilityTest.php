<?php

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\ProviderType;
use App\Enums\Role;
use App\Enums\SlotStatus;
use App\Models\AuditEvent;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\ProviderBlackout;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Carbon;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

/**
 * A slot for the provider at an IST date and time.
 */
function portalSlot(Provider $provider, string $date, string $time, int $minutes = 60): AvailabilitySlot
{
    $start = Carbon::parse("{$date} {$time}", 'Asia/Kolkata')->utc();

    return AvailabilitySlot::factory()->create([
        'provider_id' => $provider->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addMinutes($minutes),
        'buffer_minutes' => 0,
    ]);
}

/**
 * @return array<string, mixed>
 */
function portalSlotPayload(string $date, string $time, array $overrides = []): array
{
    return ['date' => $date, 'start_time' => $time, 'duration_minutes' => 60, 'buffer_minutes' => 30, 'mode' => null, 'note' => null, ...$overrides];
}

test('partners add slots in IST that go live immediately and are audited', function () {
    [$user, $provider] = portalPartner();
    $date = now('Asia/Kolkata')->addDays(3)->toDateString();

    $this->actingAs($user)->post('/partner/availability/slots', portalSlotPayload($date, '10:00', ['mode' => 'home']))->assertSessionHasNoErrors();

    $slot = $provider->slots()->sole();
    expect($slot->starts_at->format('H:i'))->toBe('04:30')
        ->and($slot->status)->toBe(SlotStatus::Open)
        ->and($slot->capacity)->toBe(1)
        ->and($slot->created_by)->toBe($user->id)
        ->and(AuditEvent::where('action', 'partner.slot_created')->where('actor_id', $user->id)->exists())->toBeTrue();
});

test('overlapping slots, past times, foreign modes and blackout windows are refused', function () {
    [$user, $provider] = portalPartner(ProviderType::Astrologer);
    $date = now('Asia/Kolkata')->addDays(3)->toDateString();
    portalSlot($provider, $date, '10:00');

    $this->actingAs($user)->post('/partner/availability/slots', portalSlotPayload($date, '10:30'))->assertSessionHasErrors('domain');
    $this->actingAs($user)->post('/partner/availability/slots', portalSlotPayload($date, '09:15'))->assertSessionHasErrors('domain');
    $this->actingAs($user)->post('/partner/availability/slots', portalSlotPayload(now('Asia/Kolkata')->subDay()->toDateString(), '10:00'))->assertSessionHasErrors('start_time');
    $this->actingAs($user)->post('/partner/availability/slots', portalSlotPayload($date, '15:00', ['mode' => 'home']))->assertSessionHasErrors('mode');

    $blackoutDay = Carbon::parse(now('Asia/Kolkata')->addDays(5)->toDateString(), 'Asia/Kolkata');
    ProviderBlackout::factory()->create(['provider_id' => $provider->id, 'starts_at' => $blackoutDay->copy()->utc(), 'ends_at' => $blackoutDay->copy()->addDay()->utc()]);

    $this->actingAs($user)->post('/partner/availability/slots', portalSlotPayload($blackoutDay->toDateString(), '11:00'))->assertSessionHasErrors('domain');

    expect($provider->slots()->count())->toBe(1);
});

test('a weekly pattern skips overlapping and blacked-out occurrences', function () {
    [$user, $provider] = portalPartner();
    $start = now('Asia/Kolkata')->addDays(1)->startOfDay();
    portalSlot($provider, $start->toDateString(), '07:00');

    $this->actingAs($user)->post('/partner/availability/recurring', [
        'start_date' => $start->toDateString(),
        'weeks' => 1,
        'days' => [1, 2, 3, 4, 5, 6, 7],
        'times' => ['07:00'],
        'duration_minutes' => 60,
        'buffer_minutes' => 0,
        'mode' => null,
        'note' => null,
    ])->assertSessionHasNoErrors();

    expect($provider->slots()->count())->toBe(7)
        ->and(AuditEvent::where('action', 'partner.slot_pattern_created')->sole()->meta)->toBe(['created' => 6, 'skipped' => 1]);
});

test('slots with live or committed holds cannot be blocked or deleted', function () {
    [$user, $provider] = portalPartner();
    $date = now('Asia/Kolkata')->addDays(4)->toDateString();
    $held = portalSlot($provider, $date, '08:00');
    $booked = portalSlot($provider, $date, '12:00');
    $held->holds()->create(['booking_id' => Booking::factory()->status(BookingStatus::AwaitingPayment)->create()->id, 'status' => HoldStatus::Active, 'expires_at' => now()->addMinutes(10)]);
    $booked->holds()->create(['booking_id' => Booking::factory()->status(BookingStatus::Confirmed)->create()->id, 'status' => HoldStatus::Committed]);

    foreach ([$held, $booked] as $slot) {
        $this->actingAs($user)->post("/partner/availability/slots/{$slot->id}/block", ['note' => 'Travelling'])->assertSessionHasErrors('domain');
        $this->actingAs($user)->delete("/partner/availability/slots/{$slot->id}")->assertSessionHasErrors('domain');
        expect($slot->fresh()->status)->toBe(SlotStatus::Open);
    }
});

test('partners block with a reason, re-open, and delete open unreserved slots', function () {
    [$user, $provider] = portalPartner();
    $slot = portalSlot($provider, now('Asia/Kolkata')->addDays(2)->toDateString(), '09:00');

    $this->actingAs($user)->post("/partner/availability/slots/{$slot->id}/block", ['note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($user)->post("/partner/availability/slots/{$slot->id}/block", ['note' => 'Family function'])->assertSessionHasNoErrors();
    expect($slot->fresh()->status)->toBe(SlotStatus::Blocked);

    $this->actingAs($user)->delete("/partner/availability/slots/{$slot->id}")->assertSessionHasErrors('domain');

    $this->actingAs($user)->post("/partner/availability/slots/{$slot->id}/unblock", ['note' => null])->assertSessionHasNoErrors();
    expect($slot->fresh()->status)->toBe(SlotStatus::Open);

    $this->actingAs($user)->delete("/partner/availability/slots/{$slot->id}")->assertSessionHasNoErrors();
    expect(AvailabilitySlot::find($slot->id))->toBeNull()
        ->and(AuditEvent::whereIn('action', ['partner.slot_blocked', 'partner.slot_unblocked', 'partner.slot_deleted'])->count())->toBe(3);
});

test('a slot inside a blackout cannot be re-opened', function () {
    [$user, $provider] = portalPartner();
    $slot = portalSlot($provider, now('Asia/Kolkata')->addDays(6)->toDateString(), '09:00');
    $slot->update(['status' => SlotStatus::Blocked]);
    ProviderBlackout::factory()->create(['provider_id' => $provider->id, 'starts_at' => $slot->starts_at->copy()->subHour(), 'ends_at' => $slot->ends_at->copy()->addHour()]);

    $this->actingAs($user)->post("/partner/availability/slots/{$slot->id}/unblock", ['note' => null])->assertSessionHasErrors('domain');

    expect($slot->fresh()->status)->toBe(SlotStatus::Blocked);
});

test('partners edit the time and note of an open, never-reserved slot', function () {
    [$user, $provider] = portalPartner();
    $date = now('Asia/Kolkata')->addDays(3)->toDateString();
    $slot = portalSlot($provider, $date, '09:00');

    $this->actingAs($user)->put("/partner/availability/slots/{$slot->id}", [
        'date' => $date, 'start_time' => '10:30', 'end_time' => '12:00', 'note' => 'Moved later', 'version' => $slot->fresh()->version,
    ])->assertSessionHasNoErrors();

    $slot->refresh();
    expect($slot->starts_at->format('H:i'))->toBe('05:00')
        ->and($slot->ends_at->format('H:i'))->toBe('06:30')
        ->and($slot->note)->toBe('Moved later')
        ->and($slot->version)->toBe(2);

    $audit = AuditEvent::where('action', 'partner.slot_updated')->sole();
    expect($audit->actor_id)->toBe($user->id)
        ->and($audit->meta['before']['starts_at'])->toContain('03:30')
        ->and($audit->meta['after']['note'])->toBe('Moved later');

    // A stale version is refused.
    $this->actingAs($user)->put("/partner/availability/slots/{$slot->id}", [
        'date' => $date, 'start_time' => '11:00', 'end_time' => '12:00', 'version' => 1,
    ])->assertSessionHasErrors('domain');
});

test('slot edits follow the overlap, buffer, blackout, past and reservation rules', function () {
    [$user, $provider] = portalPartner();
    $date = now('Asia/Kolkata')->addDays(3)->toDateString();
    $slot = portalSlot($provider, $date, '09:00');
    $slot->update(['buffer_minutes' => 30]);
    portalSlot($provider, $date, '12:00');
    $edit = fn (array $overrides) => $this->actingAs($user)->put("/partner/availability/slots/{$slot->id}", [
        'date' => $date, 'start_time' => '09:00', 'end_time' => '10:00', 'version' => $slot->fresh()->version, ...$overrides,
    ]);

    $edit(['start_time' => '11:00', 'end_time' => '11:45'])->assertSessionHasErrors('domain'); // buffer runs into 12:00
    $edit(['start_time' => '11:30', 'end_time' => '12:30'])->assertSessionHasErrors('domain'); // overlap
    $edit(['start_time' => '10:00', 'end_time' => '09:30'])->assertSessionHasErrors('end_time');
    $edit(['date' => now('Asia/Kolkata')->subDay()->toDateString()])->assertSessionHasErrors('start_time');

    $blackoutDay = Carbon::parse(now('Asia/Kolkata')->addDays(5)->toDateString(), 'Asia/Kolkata');
    ProviderBlackout::factory()->create(['provider_id' => $provider->id, 'starts_at' => $blackoutDay->copy()->utc(), 'ends_at' => $blackoutDay->copy()->addDay()->utc()]);
    $edit(['date' => $blackoutDay->toDateString()])->assertSessionHasErrors('domain');

    // Moving within its own buffer is fine.
    $edit(['start_time' => '09:15', 'end_time' => '10:15'])->assertSessionHasNoErrors();

    $quoted = portalSlot($provider, $date, '15:00');
    Quote::factory()->create(['slot_id' => $quoted->id]);
    $this->actingAs($user)->put("/partner/availability/slots/{$quoted->id}", ['date' => $date, 'start_time' => '16:00', 'end_time' => '17:00', 'version' => 1])->assertSessionHasErrors('domain');

    [$otherUser] = portalPartner();
    $this->actingAs($otherUser)->put("/partner/availability/slots/{$slot->id}", ['date' => $date, 'start_time' => '09:00', 'end_time' => '10:00', 'version' => $slot->fresh()->version])->assertNotFound();

    expect(AuditEvent::where('action', 'partner.slot_updated')->count())->toBe(1);
});

test('partners add their own time off, which blocks open slots and admins can remove', function () {
    [$user, $provider] = portalPartner();
    $day = now('Asia/Kolkata')->addDays(4)->toDateString();
    $slot = portalSlot($provider, $day, '09:00');

    $this->actingAs($user)->post('/partner/availability/blackouts', [
        'starts_on' => $day, 'starts_time' => '00:00', 'ends_on' => $day, 'ends_time' => '23:59', 'reason' => 'Travel to Kashi',
    ])->assertSessionHasNoErrors();

    $blackout = $provider->blackouts()->sole();
    expect($blackout->created_by)->toBe($user->id)
        ->and($slot->fresh()->status)->toBe(SlotStatus::Blocked)
        ->and($slot->fresh()->provider_blackout_id)->toBe($blackout->id)
        ->and(AuditEvent::where('action', 'partner.blackout_added')->where('actor_id', $user->id)->sole()->meta['blocked_slots'])->toBe(1);

    $this->actingAs($user)->get('/partner/availability?week='.$day)
        ->assertInertia(fn ($page) => $page->where('blackouts.0.id', $blackout->id)->where('blackouts.0.by_you', true));

    $admin = User::factory()->staff(Role::Admin)->create();
    $this->actingAs($admin)->get("/admin/availability?provider={$provider->id}&week={$day}")
        ->assertInertia(fn ($page) => $page->where('blackouts.0.id', $blackout->id)->where('blackouts.0.by_partner', true));
    $this->actingAs($admin)->delete("/admin/availability/blackouts/{$blackout->id}")->assertSessionHasNoErrors();

    expect(ProviderBlackout::find($blackout->id))->toBeNull()->and($slot->fresh()->status)->toBe(SlotStatus::Open);
});

test('time off cannot start in the past, cover a confirmed booking, or remove the team\'s blackouts', function () {
    [$user, $provider] = portalPartner();
    $day = now('Asia/Kolkata')->addDays(4)->toDateString();
    $payload = fn (array $overrides = []) => ['starts_on' => $day, 'starts_time' => '00:00', 'ends_on' => $day, 'ends_time' => '23:59', 'reason' => 'Family function', ...$overrides];

    $this->actingAs($user)->post('/partner/availability/blackouts', $payload(['starts_on' => now('Asia/Kolkata')->subDay()->toDateString()]))->assertSessionHasErrors('starts_on');
    $this->actingAs($user)->post('/partner/availability/blackouts', $payload(['ends_time' => '00:00', 'starts_time' => '10:00']))->assertSessionHasErrors('ends_on');

    $start = Carbon::parse("{$day} 10:00", 'Asia/Kolkata')->utc();
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create([
        'assigned_provider_id' => $provider->id,
        'scheduled_start' => $start,
        'scheduled_end' => $start->copy()->addHour(),
    ]);

    $this->actingAs($user)->post('/partner/availability/blackouts', $payload())->assertSessionHasErrors('domain');
    expect(session('errors')->first('domain'))->toContain($booking->reference)
        ->and($provider->blackouts()->count())->toBe(0);

    $held = portalSlot($provider, now('Asia/Kolkata')->addDays(6)->toDateString(), '09:00');
    $held->holds()->create(['booking_id' => Booking::factory()->status(BookingStatus::AwaitingPayment)->create()->id, 'status' => HoldStatus::Active, 'expires_at' => now()->addMinutes(10)]);
    $this->actingAs($user)->post('/partner/availability/blackouts', $payload(['starts_on' => now('Asia/Kolkata')->addDays(6)->toDateString(), 'ends_on' => now('Asia/Kolkata')->addDays(6)->toDateString()]))->assertSessionHasErrors('domain');

    $teamBlackout = ProviderBlackout::factory()->create(['provider_id' => $provider->id, 'starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(11)]);
    $this->actingAs($user)->delete("/partner/availability/blackouts/{$teamBlackout->id}")->assertSessionHasErrors('domain');
    expect(ProviderBlackout::find($teamBlackout->id))->not->toBeNull();

    // Partners remove their own time off.
    $this->actingAs($user)->post('/partner/availability/blackouts', $payload(['starts_on' => now('Asia/Kolkata')->addDays(20)->toDateString(), 'ends_on' => now('Asia/Kolkata')->addDays(21)->toDateString()]))->assertSessionHasNoErrors();
    $own = $provider->blackouts()->where('created_by', $user->id)->sole();
    $this->actingAs($user)->delete("/partner/availability/blackouts/{$own->id}")->assertSessionHasNoErrors();
    expect(ProviderBlackout::find($own->id))->toBeNull()
        ->and(AuditEvent::where('action', 'partner.blackout_removed')->where('actor_id', $user->id)->exists())->toBeTrue();
});

test('copying a week repeats its open and booked slot times in the following weeks and skips clashes', function () {
    [$user, $provider] = portalPartner();
    $monday = now('Asia/Kolkata')->addWeek()->startOfWeek();
    portalSlot($provider, $monday->toDateString(), '07:00', 90)->update(['buffer_minutes' => 30, 'mode' => 'home']);
    portalSlot($provider, $monday->copy()->addDays(2)->toDateString(), '17:00');
    portalSlot($provider, $monday->copy()->addDays(3)->toDateString(), '09:00')->update(['status' => SlotStatus::Blocked]);
    portalSlot($provider, $monday->copy()->addWeek()->addDays(2)->toDateString(), '17:30');

    $blackoutDay = Carbon::parse($monday->copy()->addWeeks(2)->toDateString(), 'Asia/Kolkata');
    ProviderBlackout::factory()->create(['provider_id' => $provider->id, 'starts_at' => $blackoutDay->copy()->utc(), 'ends_at' => $blackoutDay->copy()->addDay()->utc()]);

    $this->actingAs($user)->post('/partner/availability/copy-week', ['week' => $monday->copy()->addDays(4)->toDateString(), 'weeks' => 2])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $copied = $provider->slots()->where('created_by', $user->id)->orderBy('starts_at')->get();

    expect($copied)->toHaveCount(2)
        ->and($copied[0]->starts_at->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i'))->toBe($monday->copy()->addWeek()->format('Y-m-d').' 07:00')
        ->and((int) $copied[0]->starts_at->diffInMinutes($copied[0]->ends_at))->toBe(90)
        ->and($copied[0]->buffer_minutes)->toBe(30)
        ->and($copied[0]->mode)->toBe('home')
        ->and($copied[1]->starts_at->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i'))->toBe($monday->copy()->addWeeks(2)->addDays(2)->format('Y-m-d').' 17:00')
        ->and(AuditEvent::where('action', 'partner.slot_week_copied')->where('actor_id', $user->id)->exists())->toBeTrue();
});

test('copying an empty week or with invalid input is refused', function () {
    [$user, $provider] = portalPartner();
    $monday = now('Asia/Kolkata')->addWeek()->startOfWeek();
    portalSlot($provider, $monday->toDateString(), '09:00')->update(['status' => SlotStatus::Blocked]);

    $this->actingAs($user)->post('/partner/availability/copy-week', ['week' => $monday->toDateString(), 'weeks' => 1])->assertSessionHasErrors('domain');
    $this->actingAs($user)->post('/partner/availability/copy-week', ['week' => $monday->toDateString(), 'weeks' => 12])->assertSessionHasErrors('weeks');
    $this->actingAs($user)->post('/partner/availability/copy-week', ['week' => 'soon', 'weeks' => 1])->assertSessionHasErrors('week');

    expect($provider->slots()->count())->toBe(1);
});
