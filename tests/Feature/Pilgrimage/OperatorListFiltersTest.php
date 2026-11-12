<?php

use App\Models\PilgrimageDeparture;
use App\Models\Temple;
use App\Models\User;
use App\Services\Pilgrimage\TripRequestService;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';
require_once __DIR__.'/../Partner/Support.php';

beforeEach(fn () => $this->withoutVite());

test('operator packages filter by search, status and temple', function () {
    [$user, $operator] = tourOperatorPartner();
    $srisailam = Temple::factory()->create();
    [$match] = pilgrimagePackage($operator, [$srisailam], ['title' => 'Srisailam weekend', 'status' => 'published']);
    pilgrimagePackage($operator, [], ['title' => 'Kashi yatra', 'status' => 'draft']);

    $this->actingAs($user)->get('/partner/packages?q=srisailam')
        ->assertInertia(fn (Assert $page) => $page->component('partner/pilgrimage/Packages')
            ->has('packages', 1)->where('packages.0.id', $match->id)->where('total', 2));

    $this->actingAs($user)->get('/partner/packages?status=draft')
        ->assertInertia(fn (Assert $page) => $page->has('packages', 1)->where('packages.0.status', 'draft'));

    $this->actingAs($user)->get("/partner/packages?temple={$srisailam->id}")
        ->assertInertia(fn (Assert $page) => $page->has('packages', 1)->where('packages.0.id', $match->id)->has('temples', 2));

    $this->actingAs($user)->get('/partner/packages?status=sold')
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', '')->has('packages', 2));
});

test('operator departures filter by package, month and status with tab counts', function () {
    [$user, $operator] = tourOperatorPartner();
    [$package, $first] = pilgrimagePackage($operator);
    [$other] = pilgrimagePackage($operator);
    $month = now()->addMonths(2)->startOfMonth();
    $later = PilgrimageDeparture::factory()->create(['pilgrimage_package_id' => $other->id, 'starts_on' => $month->copy()->addDays(9)->toDateString(), 'status' => 'closed']);

    $this->actingAs($user)->get("/partner/departures?package={$package->id}")
        ->assertInertia(fn (Assert $page) => $page->has('departures', 1)->where('departures.0.id', $first->id));

    $this->actingAs($user)->get('/partner/departures?month='.$month->format('Y-m'))
        ->assertInertia(fn (Assert $page) => $page->where('departures', fn ($rows) => collect($rows)->pluck('id')->contains($later->id)
            && collect($rows)->every(fn ($row) => str_starts_with($row['starts_on'], $month->format('Y-m')))));

    $this->actingAs($user)->get('/partner/departures?status=closed')
        ->assertInertia(fn (Assert $page) => $page->has('departures', 1)->where('departures.0.id', $later->id)->where('counts.upcoming', 1));

    $this->actingAs($user)->get('/partner/departures?month=2026-13&status=nope')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.month', '')->where('filters.status', ''));
});

test('operator trips filter by search and departure with counts per tab', function () {
    [$user, $operator] = tourOperatorPartner();
    [, $departure] = pilgrimagePackage($operator, [], ['title' => 'Tirumala darshan']);
    [, $otherDeparture] = pilgrimagePackage($operator, [], ['title' => 'Arunachalam giri pradakshina']);
    $booking = app(TripRequestService::class)->submit(User::factory()->create(), $departure, tripPayload($departure), 'trip-filter-1');
    app(TripRequestService::class)->submit(User::factory()->create(), $otherDeparture, tripPayload($otherDeparture), 'trip-filter-2');

    $this->actingAs($user)->get('/partner/trips')
        ->assertInertia(fn (Assert $page) => $page->has('trips', 2)->where('counts.open', 2)->where('counts.closed', 0)->has('departures', 2));

    $this->actingAs($user)->get('/partner/trips?q=tirumala')
        ->assertInertia(fn (Assert $page) => $page->has('trips', 1)->where('trips.0.id', $booking->id)->where('counts.open', 1));

    $this->actingAs($user)->get('/partner/trips?q='.$booking->reference)
        ->assertInertia(fn (Assert $page) => $page->has('trips', 1)->where('trips.0.reference', $booking->reference));

    $this->actingAs($user)->get("/partner/trips?departure={$otherDeparture->id}&sort=newest")
        ->assertInertia(fn (Assert $page) => $page->has('trips', 1)->where('filters.sort', 'newest'));

    $this->actingAs($user)->get('/partner/trips?tab=lost&sort=random')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'open')->where('filters.sort', ''));
});

test('the operator dashboard counts trips that need an offer or acknowledgement', function () {
    [$user, $operator] = tourOperatorPartner();
    [, $departure] = pilgrimagePackage($operator);
    app(TripRequestService::class)->submit(User::factory()->create(), $departure, tripPayload($departure), 'trip-dash');

    $this->actingAs($user)->get('/partner')
        ->assertInertia(fn (Assert $page) => $page->component('partner/pilgrimage/Dashboard')
            ->where('stats.awaiting_offer', 1)
            ->where('stats.to_acknowledge', 0)
            ->has('awaiting', 1)
            ->has('toAcknowledge', 0)
            ->where('partner.action_count', 1));
});
