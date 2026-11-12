<?php

use App\Enums\ProviderType;
use App\Models\City;
use App\Models\PilgrimageDeparture;
use App\Models\Provider;
use App\Models\Temple;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

test('the listing shows only packages of verified operators and filters them', function () {
    $hyderabad = City::factory()->create(['slug' => 'hyderabad-test']);
    $chennai = City::factory()->create(['slug' => 'chennai-test']);
    $tirumala = Temple::factory()->create(['slug' => 'tirumala-test']);
    $arunachala = Temple::factory()->create(['slug' => 'arunachala-test']);

    [$tirupati] = pilgrimagePackage(temples: [$tirumala], attributes: ['title' => 'Tirupati trip', 'departure_city_ids' => [$hyderabad->id], 'elderly_friendly' => true, 'price_adult_minor' => 650000, 'duration_days' => 3]);
    [$girivalam, $girivalamDeparture] = pilgrimagePackage(temples: [$arunachala], attributes: ['title' => 'Girivalam weekend', 'departure_city_ids' => [$chennai->id], 'elderly_friendly' => false, 'price_adult_minor' => 399900, 'duration_days' => 2]);
    $girivalamDeparture->update(['starts_on' => now()->addMonths(2)->startOfMonth()->addDays(3)->toDateString()]);

    [, $unverified] = tourOperatorPartner(verified: false);
    pilgrimagePackage($unverified, attributes: ['title' => 'Hidden trip']);
    pilgrimagePackage(attributes: ['title' => 'Draft trip', 'status' => 'draft']);

    $titles = fn (array $query = []) => collect($this->get('/en/pilgrimages?'.http_build_query($query))->assertOk()->viewData('page')['props']['packages']['data'])->pluck('title')->sort()->values()->all();

    expect($titles())->toBe(['Girivalam weekend', 'Tirupati trip'])
        ->and($titles(['temple' => 'tirumala-test']))->toBe(['Tirupati trip'])
        ->and($titles(['city' => 'chennai-test']))->toBe(['Girivalam weekend'])
        ->and($titles(['elderly' => 1]))->toBe(['Tirupati trip'])
        ->and($titles(['budget' => 'upto-5000']))->toBe(['Girivalam weekend'])
        ->and($titles(['duration' => 'medium']))->toBe(['Tirupati trip'])
        ->and($titles(['month' => now()->addMonths(2)->format('Y-m')]))->toBe(['Girivalam weekend'])
        ->and($titles(['operator' => $tirupati->operator->slug]))->toBe(['Tirupati trip']);

    $this->get('/en/pilgrimages')->assertInertia(fn (Assert $page) => $page
        ->component('public/pilgrimages/Index')
        ->has('facets.temples', 2)
        ->has('facets.cities', 2));
});

test('the package page shows the itinerary, linked temples, departures, operator badge and the darshan notice', function () {
    $temple = Temple::factory()->create();
    [$package, $departure] = pilgrimagePackage(temples: [$temple]);
    PilgrimageDeparture::factory()->create(['pilgrimage_package_id' => $package->id, 'status' => 'cancelled']);

    $this->get("/te/pilgrimages/{$package->slug}")->assertOk();

    $this->get("/en/pilgrimages/{$package->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/pilgrimages/Show')
            ->has('package.itinerary', 3)
            ->where('package.darshan_notice', fn (string $notice) => str_contains($notice, 'official channel') && str_contains($notice, 'do not sell temple tickets'))
            ->where('temples.0.slug', $temple->slug)
            ->has('departures', 1)
            ->where('departures.0.id', $departure->id)
            ->where('operator.verified', true)
            ->where('seo.json_ld', fn ($json) => str_contains(collect($json)->implode(''), 'TouristTrip')));
});

test('Telugu package pages show approved Telugu inclusions, exclusions, boarding points and operator details', function () {
    [$package, $departure] = pilgrimagePackage(attributes: [
        'inclusions' => ['AC coach'],
        'exclusions' => ['Darshan tickets'],
        'translations' => ['te' => ['title' => 'తిరుమల యాత్ర', 'inclusions' => ['ఏసీ బస్సు'], 'exclusions' => ['దర్శన టికెట్లు'], 'approved' => true]],
    ]);
    $departure->update(['boarding_point' => 'Bus stand', 'translations' => ['te' => ['boarding_point' => 'బస్ స్టాండ్', 'approved' => true]]]);
    $package->operator->update(['languages' => ['Telugu', 'English'], 'verification_scope' => 'Licence checked', 'translations' => ['te' => ['name' => 'యాత్ర టూర్స్', 'verification_scope' => 'లైసెన్స్ తనిఖీ చేశాం', 'approved' => true]]]);

    $this->get("/te/pilgrimages/{$package->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('package.title', 'తిరుమల యాత్ర')
            ->where('package.inclusions', ['ఏసీ బస్సు'])
            ->where('package.exclusions', ['దర్శన టికెట్లు'])
            ->where('departures.0.boarding_point', 'బస్ స్టాండ్')
            ->where('operator.name', 'యాత్ర టూర్స్')
            ->where('operator.verification_scope', 'లైసెన్స్ తనిఖీ చేశాం')
            ->where('operator.languages', ['తెలుగు', 'ఇంగ్లీష్']));

    $this->get("/en/pilgrimages/{$package->slug}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('package.inclusions', ['AC coach'])
            ->where('departures.0.boarding_point', 'Bus stand')
            ->where('operator.languages', ['Telugu', 'English']));
});

test('temple pages list packages that visit them and the sitemap includes packages', function () {
    $temple = Temple::factory()->create();
    [$package] = pilgrimagePackage(temples: [$temple]);

    $this->get("/en/temples/{$temple->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('pilgrimagePackages', 1)->where('pilgrimagePackages.0.slug', $package->slug));

    cache()->flush();
    $this->get('/sitemap.xml')->assertOk()->assertSee('/en/pilgrimages/'.$package->slug, false);
});

test('tour operators never appear in priest, astrology or Vastu directories or search', function () {
    $operator = Provider::factory()->ofType(ProviderType::TourOperator)->create(['name' => 'Yatra Operator Zeta', 'delivery_modes' => []]);

    $this->get('/en/priests')->assertOk()->assertDontSee('Yatra Operator Zeta');
    $this->get('/en/astrology/experts')->assertOk()->assertDontSee('Yatra Operator Zeta');
    $this->get('/en/vastu/experts')->assertOk()->assertDontSee('Yatra Operator Zeta');
    $this->get('/en/search?q=Zeta')->assertOk()->assertDontSee('Yatra Operator Zeta');

    cache()->flush();
    $this->get('/sitemap.xml')->assertOk()->assertDontSee($operator->slug);
});
