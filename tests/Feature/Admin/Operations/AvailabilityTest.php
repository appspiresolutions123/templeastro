<?php

use App\Enums\HoldStatus;
use App\Enums\Role;
use App\Enums\SlotStatus;
use App\Models\AuditEvent;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * A slot for the provider at a local (IST) date and time.
 */
function opsCatSlot(Provider $provider, string $date, string $time, int $minutes = 60, array $attributes = []): AvailabilitySlot
{
    $start = Carbon::parse("{$date} {$time}", 'Asia/Kolkata')->utc();

    return AvailabilitySlot::factory()->create([
        'provider_id' => $provider->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addMinutes($minutes),
        'buffer_minutes' => 0,
        ...$attributes,
    ]);
}

/**
 * @return array<string, mixed>
 */
function opsCatSlotPayload(Provider $provider, string $date, string $time, array $overrides = []): array
{
    return [
        'provider_id' => $provider->id,
        'date' => $date,
        'start_time' => $time,
        'duration_minutes' => 60,
        'capacity' => 1,
        'buffer_minutes' => 30,
        'mode' => null,
        'note' => null,
        ...$overrides,
    ];
}

test('operators add slots in the provider timezone and overlaps are refused', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['timezone' => 'Asia/Kolkata']);
    $date = now('Asia/Kolkata')->addDays(3)->toDateString();

    $this->actingAs($operator)->post('/admin/availability/slots', opsCatSlotPayload($provider, $date, '10:00'))->assertSessionHasNoErrors();

    $slot = $provider->slots()->sole();
    expect($slot->starts_at->format('H:i'))->toBe('04:30')
        ->and($slot->timezone)->toBe('Asia/Kolkata')
        ->and($slot->status)->toBe(SlotStatus::Open);

    $this->actingAs($operator)
        ->post('/admin/availability/slots', opsCatSlotPayload($provider, $date, '10:30'))
        ->assertSessionHasErrors('domain');

    // Ends at 10:45 but the 30-minute buffer runs into the 11:00 slot.
    opsCatSlot($provider, $date, '11:00');
    $this->actingAs($operator)
        ->post('/admin/availability/slots', opsCatSlotPayload($provider, $date, '09:45'))
        ->assertSessionHasErrors('domain');

    $this->actingAs($operator)
        ->post('/admin/availability/slots', opsCatSlotPayload($provider, now('Asia/Kolkata')->subDay()->toDateString(), '10:00'))
        ->assertSessionHasErrors('start_time');

    expect($provider->slots()->count())->toBe(2);
});

test('recurring patterns skip overlapping occurrences and report the count', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['timezone' => 'Asia/Kolkata']);
    $start = now('Asia/Kolkata')->addDays(2)->startOfDay();
    opsCatSlot($provider, $start->copy()->addDays(2)->toDateString(), '18:30');

    $this->actingAs($operator)->post('/admin/availability/recurring', [
        'provider_id' => $provider->id,
        'start_date' => $start->toDateString(),
        'weeks' => 1,
        'days' => [1, 2, 3, 4, 5, 6, 7],
        'times' => ['18:00'],
        'duration_minutes' => 60,
        'capacity' => 2,
        'buffer_minutes' => 15,
    ])->assertSessionHasNoErrors();

    expect($provider->slots()->count())->toBe(7)
        ->and($provider->slots()->where('capacity', 2)->count())->toBe(6)
        ->and(AuditEvent::where('action', 'availability.pattern_created')->sole()->meta)->toBe(['created' => 6, 'skipped' => 1]);
});

test('editing checks the slot version and refuses reserved slots', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create();
    $date = now('Asia/Kolkata')->addDays(4)->toDateString();
    $slot = opsCatSlot($provider, $date, '10:00')->refresh();
    $edit = fn (array $overrides = []) => [...opsCatSlotPayload($provider, $date, '12:00'), 'version' => $slot->version, ...$overrides];

    $this->actingAs($operator)
        ->patch("/admin/availability/slots/{$slot->id}", $edit(['version' => $slot->version - 1]))
        ->assertSessionHasErrors('domain')
        ->assertSessionHas('error_code', 'VERSION_CONFLICT');

    $this->actingAs($operator)->patch("/admin/availability/slots/{$slot->id}", $edit())->assertSessionHasNoErrors();

    $slot->refresh();
    expect($slot->starts_at->copy()->setTimezone('Asia/Kolkata')->format('H:i'))->toBe('12:00')
        ->and($slot->version)->toBe(2);

    $slot->holds()->create(['booking_id' => Booking::factory()->create()->id, 'status' => HoldStatus::Committed]);

    $this->actingAs($operator)
        ->patch("/admin/availability/slots/{$slot->id}", $edit(['version' => 2, 'start_time' => '15:00']))
        ->assertSessionHas('error_code', 'SLOT_LOCKED');

    $this->actingAs($operator)
        ->post("/admin/availability/slots/{$slot->id}/block", ['note' => 'Family function'])
        ->assertSessionHas('error_code', 'SLOT_LOCKED');

    expect($slot->refresh()->version)->toBe(2)
        ->and($slot->status)->toBe(SlotStatus::Open);
});

test('blocking needs a note and only never-used open slots can be deleted', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create();
    $date = now('Asia/Kolkata')->addDays(5)->toDateString();
    $clean = opsCatSlot($provider, $date, '08:00');
    $used = opsCatSlot($provider, $date, '12:00');
    $used->holds()->create(['booking_id' => Booking::factory()->create()->id, 'status' => HoldStatus::Released]);

    $this->actingAs($operator)->post("/admin/availability/slots/{$clean->id}/block", ['note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($operator)->post("/admin/availability/slots/{$clean->id}/block", ['note' => 'Temple duty'])->assertSessionHasNoErrors();
    expect($clean->refresh()->status)->toBe(SlotStatus::Blocked);

    $this->actingAs($operator)->delete("/admin/availability/slots/{$clean->id}")->assertSessionHas('error_code', 'SLOT_LOCKED');
    $this->actingAs($operator)->post("/admin/availability/slots/{$clean->id}/unblock")->assertSessionHasNoErrors();
    $this->actingAs($operator)->delete("/admin/availability/slots/{$clean->id}")->assertSessionHasNoErrors();
    $this->actingAs($operator)->delete("/admin/availability/slots/{$used->id}")->assertSessionHas('error_code', 'SLOT_LOCKED');

    expect(AvailabilitySlot::find($clean->id))->toBeNull()
        ->and(AvailabilitySlot::find($used->id))->not->toBeNull()
        ->and(AuditEvent::whereIn('action', ['availability.blocked', 'availability.unblocked', 'availability.deleted'])->count())->toBe(3);
});

test('the week view derives slot states and is limited to availability managers', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create();
    $monday = now('Asia/Kolkata')->addWeek()->startOfWeek();
    $booked = opsCatSlot($provider, $monday->toDateString(), '10:00');
    $booked->holds()->create(['booking_id' => Booking::factory()->create()->id, 'status' => HoldStatus::Committed]);
    $held = opsCatSlot($provider, $monday->toDateString(), '14:00');
    $held->holds()->create(['booking_id' => Booking::factory()->create()->id, 'status' => HoldStatus::Active, 'expires_at' => now()->addMinutes(5)]);
    opsCatSlot($provider, $monday->toDateString(), '17:00', 60, ['status' => SlotStatus::Blocked]);

    $this->actingAs($operator)
        ->get("/admin/availability?provider={$provider->id}&week={$monday->toDateString()}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/availability/Index')
            ->where('provider.id', $provider->id)
            ->where('slots.0.status', 'booked')
            ->where('slots.0.editable', false)
            ->where('slots.1.status', 'held')
            ->where('slots.2.status', 'blocked'));

    foreach ([Role::SupportAgent, Role::FinanceApprover] as $role) {
        $this->actingAs(User::factory()->staff($role)->create())->get('/admin/availability')->assertForbidden();
    }
});
