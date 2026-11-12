<?php

use App\Enums\Role;
use App\Models\PilgrimageDeparture;
use App\Models\User;
use App\Services\Pilgrimage\TripRequestService;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

test('the package list sorts by title, pages and drops unknown filter values', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    pilgrimagePackage(attributes: ['title' => 'Srisailam weekend']);
    pilgrimagePackage(attributes: ['title' => 'Arunachala Girivalam']);

    $titles = fn (string $query) => collect($this->actingAs($admin)->get('/admin/pilgrimages?'.$query)->assertOk()
        ->viewData('page')['props']['packages']['data'])->pluck('title')->all();

    expect($titles('sort=title'))->toBe(['Arunachala Girivalam', 'Srisailam weekend'])
        ->and($titles('sort=-title'))->toBe(['Srisailam weekend', 'Arunachala Girivalam']);

    $this->actingAs($admin)->get('/admin/pilgrimages?status=vanished&operator=abc&per_page=50')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('packages.data', 2)
            ->where('packages.per_page', 50)
            ->where('filters.status', '')
            ->where('filters.operator', ''));
});

test('the trips queue offers mine and unassigned views and sorts by departure', function () {
    [$package, $later] = pilgrimagePackage();
    $sooner = PilgrimageDeparture::factory()->create([
        'pilgrimage_package_id' => $package->id,
        'departure_city_id' => $later->departure_city_id,
        'starts_on' => $later->starts_on->copy()->subDays(3),
        'seats_total' => 30,
        'seats_left' => 30,
    ]);
    $trips = app(TripRequestService::class);
    $lateTrip = $trips->submit(User::factory()->create(), $later, tripPayload($later), 'list-late');
    $soonTrip = $trips->submit(User::factory()->create(), $sooner, tripPayload($sooner), 'list-soon');
    $admin = User::factory()->staff(Role::Admin)->create();
    $soonTrip->forceFill(['operator_id' => $admin->id])->save();

    $references = fn (string $query) => collect($this->actingAs($admin)->get('/admin/trips?'.$query)->assertOk()
        ->viewData('page')['props']['trips']['data'])->pluck('reference')->all();

    expect($references('sort=departure'))->toBe([$soonTrip->reference, $lateTrip->reference])
        ->and($references('sort=-departure'))->toBe([$lateTrip->reference, $soonTrip->reference])
        ->and($references('assignee=me'))->toBe([$soonTrip->reference])
        ->and($references('assignee=unassigned'))->toBe([$lateTrip->reference]);

    $this->actingAs($admin)->get('/admin/trips?month=2026-13&group=nonsense')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('trips.data', 2)
            ->where('filters.month', '')
            ->where('filters.group', '')
            ->where('counts.mine', 1)
            ->where('counts.unassigned', 1));
});

test('operators can be filtered by compliance state and name', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    [, $verified] = tourOperatorPartner(true);
    [, $pending] = tourOperatorPartner(false);
    $verified->update(['name' => 'Kashi Yatra Co']);

    $names = fn (string $query) => collect($this->actingAs($admin)->get('/admin/pilgrimages/operators?'.$query)->assertOk()
        ->viewData('page')['props']['operators'])->pluck('id')->all();

    expect($names('compliance=verified'))->toBe([$verified->id])
        ->and($names('compliance=incomplete'))->toBe([$pending->id])
        ->and($names('q=kashi'))->toBe([$verified->id])
        ->and($names('compliance=whatever'))->toHaveCount(2);

    $this->actingAs($admin)->get('/admin/pilgrimages/operators')
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.total', 2)
            ->where('counts.verified', 1)
            ->where('counts.incomplete', 1));
});
