<?php

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\SlotStatus;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // 10:00 IST on a Thursday.
    $this->travelTo(CarbonImmutable::parse('2026-11-12 04:30:00', 'UTC'));
});

/**
 * An open slot starting at an IST wall-clock time.
 */
function openSlot(Provider $provider, string $istStart, array $attributes = []): AvailabilitySlot
{
    $start = CarbonImmutable::parse($istStart, 'Asia/Kolkata')->utc();

    return AvailabilitySlot::factory()->for($provider)->create([
        'starts_at' => $start,
        'ends_at' => $start->addHours(2),
        ...$attributes,
    ]);
}

test('directory cards show the next open slot that respects the provider’s shortest lead time', function () {
    $priest = Provider::factory()->create(['name' => 'Avadhani']);
    $priest->services()->attach(Service::factory()->create(['lead_time_hours' => 72]));

    openSlot($priest, '2026-11-13 09:00');            // inside the 72h notice window
    openSlot($priest, '2026-11-16 17:30');            // first one that can be booked
    openSlot($priest, '2026-11-17 07:00', ['status' => SlotStatus::Blocked]);

    $unscheduled = Provider::factory()->create(['name' => 'Bhaskara']);

    $this->get('/en/priests?sort=name')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('providers.data.0.provider.id', $priest->id)
            ->where('providers.data.0.next_available.date', '2026-11-16')
            ->where('providers.data.0.next_available.window', 'evening')
            ->where('providers.data.1.provider.id', $unscheduled->id)
            ->where('providers.data.1.next_available', null));
});

test('a full slot is not offered as the next open time', function () {
    $priest = Provider::factory()->create();
    $priest->services()->attach($service = Service::factory()->create(['lead_time_hours' => 24]));

    $full = openSlot($priest, '2026-11-14 06:30');
    $full->holds()->create([
        'booking_id' => Booking::factory()->create(['service_id' => $service->id, 'status' => BookingStatus::Confirmed])->id,
        'status' => HoldStatus::Committed,
    ]);
    openSlot($priest, '2026-11-15 13:00');

    $this->get('/en/priests')
        ->assertInertia(fn (Assert $page) => $page
            ->where('providers.data.0.next_available.date', '2026-11-15')
            ->where('providers.data.0.next_available.window', 'afternoon'));
});

test('a provider profile previews two weeks of open windows from real slots', function () {
    $priest = Provider::factory()->create();
    $priest->services()->attach(Service::factory()->create(['lead_time_hours' => 24]));

    openSlot($priest, '2026-11-14 06:30');
    openSlot($priest, '2026-11-14 18:00');
    openSlot($priest, '2026-11-20 13:00');
    openSlot($priest, '2026-12-05 06:30');            // beyond the two-week preview

    $this->get("/en/priests/{$priest->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/providers/Show')
            ->where('availability.lead_hours', 24)
            ->where('availability.next.date', '2026-11-14')
            ->where('availability.days', [
                ['date' => '2026-11-14', 'windows' => ['morning', 'evening']],
                ['date' => '2026-11-20', 'windows' => ['afternoon']],
            ]));
});

test('a service page shows the earliest open slot across its providers and each provider’s own', function () {
    $service = Service::factory()->create(['lead_time_hours' => 48]);
    $early = Provider::factory()->create(['name' => 'Early Priest']);
    $later = Provider::factory()->create(['name' => 'Later Priest']);
    $service->providers()->attach([$early->id, $later->id]);

    openSlot($early, '2026-11-15 07:00');
    openSlot($later, '2026-11-18 16:30');

    $this->get("/en/poojas/{$service->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('nextAvailable.date', '2026-11-15')
            ->where('providers.0.provider.name', 'Early Priest')
            ->where('providers.0.next_available.window', 'morning')
            ->where('providers.1.next_available.date', '2026-11-18')
            ->where('savedDraft', null));
});
