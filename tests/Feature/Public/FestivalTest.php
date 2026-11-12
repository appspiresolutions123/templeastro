<?php

use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\Service;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the festival calendar lists the current year with region and tradition filters', function () {
    $year = now()->year;
    FestivalOccurrence::factory()->on("{$year}-03-19")->create(['region' => 'Telugu states']);
    FestivalOccurrence::factory()->on("{$year}-04-02")->create(['region' => 'North India', 'convention' => 'Purnimanta (lunar)']);
    FestivalOccurrence::factory()->on("{$year}-05-01")->draft()->create();
    FestivalOccurrence::factory()->on(($year + 1).'-01-15')->create();

    $this->get('/en/festivals')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/festivals/Index')
        ->where('year', $year)
        ->has('occurrences', 2)
        ->where('regions', ['North India', 'Telugu states'])
        ->where('years', [$year, $year + 1]));

    $this->get('/en/festivals?region=North+India')->assertInertia(fn (Assert $page) => $page
        ->has('occurrences', 1)
        ->where('occurrences.0.region', 'North India')
        ->where('seo.noindex', true));

    $this->get('/en/festivals?tradition=Purnimanta+(lunar)')->assertInertia(fn (Assert $page) => $page->has('occurrences', 1));
});

test('a festival with two regional dates shows both variants, labelled and sourced', function () {
    $festival = Festival::factory()->create(['slug' => 'hanuman-jayanti', 'deity' => 'Hanuman']);
    FestivalOccurrence::factory()->for($festival)->on('2027-05-31')->create(['region' => 'Telugu states']);
    FestivalOccurrence::factory()->for($festival)->on('2027-04-20')->variant('North India', 'Purnimanta (lunar)')->create();

    $this->get('/en/festivals/2027/hanuman-jayanti')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/festivals/Show')
            ->has('occurrences', 2)
            ->where('occurrences.0.is_primary', true)
            ->where('occurrences.0.region', 'Telugu states')
            ->where('occurrences.1.is_primary', false)
            ->where('occurrences.1.region', 'North India')
            ->has('occurrences.1.sources', 1)
            ->where('isHistoricalYear', false));
});

test('a past year page stays as a historical record linking to the current year', function () {
    $festival = Festival::factory()->create(['slug' => 'ugadi']);
    $past = now()->year - 1;
    FestivalOccurrence::factory()->for($festival)->on("{$past}-03-30")->create();
    FestivalOccurrence::factory()->for($festival)->on(now()->year.'-03-19')->create();

    $this->get("/en/festivals/{$past}/ugadi")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isHistoricalYear', true)
            ->where('occurrences.0.starts_on', "{$past}-03-30")
            ->where('otherYears', [['year' => $past, 'starts_on' => "{$past}-03-30"], ['year' => now()->year, 'starts_on' => now()->year.'-03-19']]));
});

test('there is no automatic rollover: a year without a reviewed occurrence is not found', function () {
    $festival = Festival::factory()->create(['slug' => 'vaikuntha-ekadashi']);
    FestivalOccurrence::factory()->for($festival)->on('2026-12-20')->create();

    $this->get('/en/festivals/2027/vaikuntha-ekadashi')->assertNotFound();
    $this->get('/en/festivals/2027')->assertInertia(fn (Assert $page) => $page->has('occurrences', 0)->where('coverage.supported', false));
});

test('draft festivals and draft occurrences are not public', function () {
    $draft = Festival::factory()->draft()->create();
    FestivalOccurrence::factory()->for($draft)->on('2026-12-01')->create();
    $festival = Festival::factory()->create();
    FestivalOccurrence::factory()->for($festival)->on('2026-12-02')->draft()->create();

    $this->get("/en/festivals/2026/{$draft->slug}")->assertNotFound();
    $this->get("/en/festivals/2026/{$festival->slug}")->assertNotFound();
});

test('related pooja services are offered as independent suggestions only when published', function () {
    $festival = Festival::factory()->create(['deity' => 'Ganesha']);
    FestivalOccurrence::factory()->for($festival)->on('2026-09-14')->create();
    $service = Service::factory()->create(['title' => 'Ganapathi Homam']);
    Service::factory()->paused()->create(['title' => 'Vinayaka paused puja']);

    $this->get("/en/festivals/2026/{$festival->slug}")
        ->assertInertia(fn (Assert $page) => $page->has('relatedServices', 1)->where('relatedServices.0.id', $service->id));
});
