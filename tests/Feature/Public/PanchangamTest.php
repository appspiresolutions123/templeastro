<?php

use App\Models\City;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Services\Public\DemoPanchangamGenerator;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the panchangam root resolves the selected supported city and today in its timezone', function () {
    City::factory()->create(['slug' => 'hyderabad', 'is_panchangam_supported' => true, 'sort' => 1]);
    City::factory()->create(['slug' => 'bengaluru', 'is_panchangam_supported' => false, 'sort' => 0]);
    $today = now('Asia/Kolkata')->toDateString();

    $this->withUnencryptedCookie('city', 'hyderabad')->get('/en/panchangam')->assertRedirect("/en/panchangam/hyderabad/{$today}");

    // An unsupported selected city falls back to the first supported city.
    $this->withUnencryptedCookie('city', 'bengaluru')->get('/en/panchangam')->assertRedirect("/en/panchangam/hyderabad/{$today}");
});

test('a reviewed day shows its record, provenance and the festivals on that date', function () {
    $city = City::factory()->create(['slug' => 'hyderabad']);
    PanchangamDay::factory()->for($city)->on('2026-11-08')->create();
    FestivalOccurrence::factory()->on('2026-11-08')->create();

    $this->get('/en/panchangam/hyderabad/2026-11-08')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/panchangam/Show')
            ->where('reason', null)
            ->where('day.date', '2026-11-08')
            ->where('day.timezone', 'Asia/Kolkata')
            ->where('day.convention', 'amanta')
            ->where('day.source', 'Test fixture source')
            ->where('prevDate', '2026-11-07')
            ->where('nextDate', '2026-11-09')
            ->has('festivals', 1)
            ->where('range.from', '2026-11-08'));
});

test('missing data keeps the selection and explains why instead of computing values', function () {
    $supported = City::factory()->create(['slug' => 'vijayawada']);
    City::factory()->create(['slug' => 'bengaluru', 'is_panchangam_supported' => false]);
    PanchangamDay::factory()->for($supported)->on('2026-11-01')->create();
    PanchangamDay::factory()->for($supported)->on('2026-11-03')->create();
    PanchangamDay::factory()->for($supported)->on('2026-11-02')->draft()->create();

    $this->get('/en/panchangam/vijayawada/2026-11-02')->assertInertia(fn (Assert $page) => $page
        ->where('day', null)->where('reason', 'no_record')->where('date', '2026-11-02')->where('panchangamCity.slug', 'vijayawada')->where('seo.noindex', true));

    $this->get('/en/panchangam/vijayawada/2027-02-01')->assertInertia(fn (Assert $page) => $page
        ->where('reason', 'outside_range')->where('range.to', '2026-11-03'));

    $this->get('/en/panchangam/bengaluru/2026-11-01')->assertInertia(fn (Assert $page) => $page
        ->where('reason', 'unsupported_city')->where('day', null)->has('supportedCities', 1));
});

test('malformed dates and unknown cities are not found', function () {
    City::factory()->create(['slug' => 'hyderabad']);

    $this->get('/en/panchangam/hyderabad/2026-02-30')->assertNotFound();
    $this->get('/en/panchangam/hyderabad/today')->assertNotFound();
    $this->get('/en/panchangam/atlantis/2026-11-01')->assertNotFound();
});

test('the demo generator produces 30 transition-consistent days', function () {
    $city = City::factory()->create(['latitude' => 17.385044, 'longitude' => 78.486671, 'timezone' => 'Asia/Kolkata']);
    $generator = new DemoPanchangamGenerator;
    $start = CarbonImmutable::parse('2026-11-01', 'Asia/Kolkata');

    $days = collect(range(0, 30))->map(fn (int $offset): array => [
        'date' => $start->addDays($offset),
        ...$generator->forDay($city, $start->addDays($offset)->toDateString()),
    ]);

    foreach (range(0, 29) as $index) {
        $today = $days[$index];
        $tomorrow = $days[$index + 1];
        $sunrise = CarbonImmutable::parse($today['date']->toDateString().' '.$today['sunrise'], 'Asia/Kolkata');
        $nextSunrise = CarbonImmutable::parse($tomorrow['date']->toDateString().' '.$tomorrow['sunrise'], 'Asia/Kolkata');
        $tithiEnds = CarbonImmutable::parse($today['tithi']['ends_at']);
        $step = ($tomorrow['tithi']['number'] - $today['tithi']['number'] + 30) % 30;

        // A tithi either continues past the next sunrise, ends once, or (kshaya) two end before it.
        expect($step)->toBeIn([0, 1, 2])
            ->and($step === 0)->toBe($tithiEnds->greaterThan($nextSunrise));

        foreach (['tithi', 'nakshatra', 'yoga', 'karana'] as $limb) {
            expect(CarbonImmutable::parse($today[$limb]['ends_at'])->greaterThan($sunrise))->toBeTrue();
        }

        expect($today['sunrise'] < $today['sunset'])->toBeTrue()
            ->and($today['weekday'])->toBe($today['date']->englishDayOfWeek)
            ->and($today['source'])->toBe(DemoPanchangamGenerator::SOURCE);
    }

    // Known reference: Deepavali 2026 — Chaturdashi at sunrise on 8 Nov, Amavasya later that day.
    $diwali = $generator->forDay($city, '2026-11-08');
    expect($diwali['tithi']['name'])->toBe('Chaturdashi')
        ->and($diwali['tithi']['next'])->toBe('Amavasya')
        ->and($diwali['paksha'])->toBe('Krishna');
});

test('seeding is idempotent and publishes demo records', function () {
    $city = City::factory()->create();
    $generator = new DemoPanchangamGenerator;

    $generator->seed($city, now()->subDays(2), now()->addDays(2));
    $generator->seed($city, now()->subDays(2), now()->addDays(2));

    expect(PanchangamDay::where('city_id', $city->id)->count())->toBe(5)
        ->and(PanchangamDay::where('status', 'published')->count())->toBe(5);
});

test('the month view lists the tithi for reviewed days only and marks festivals and long observances', function () {
    $city = City::factory()->create(['slug' => 'hyderabad']);
    PanchangamDay::factory()->for($city)->on('2026-11-08')->create();
    PanchangamDay::factory()->for($city)->on('2026-11-09')->draft()->create();
    $festival = FestivalOccurrence::factory()->on('2026-11-08')->create();
    $observance = FestivalOccurrence::factory()->on('2026-11-10')->create(['ends_on' => '2026-11-30']);
    FestivalOccurrence::factory()->on('2026-11-08')->variant('Tamil Nadu', 'purnimanta')->create();

    $this->get('/en/panchangam/hyderabad/2026-11-08')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('month.month', '2026-11')
            ->has('month.days', 30)
            ->where('month.days.7.date', '2026-11-08')
            ->where('month.days.7.tithi', 'Tritiya')
            ->where('month.days.7.festivals.0.slug', $festival->festival->slug)
            ->where('month.days.7.festivals.0.period', false)
            ->has('month.days.7.festivals', 1)
            ->where('month.days.8.tithi', null)
            ->where('month.days.14.festivals.0.slug', $observance->festival->slug)
            ->where('month.days.14.festivals.0.period', true));
});

test('an unsupported city has no month view', function () {
    City::factory()->create(['slug' => 'bengaluru', 'is_panchangam_supported' => false]);

    $this->get('/en/panchangam/bengaluru/2026-11-08')
        ->assertInertia(fn (Assert $page) => $page->where('reason', 'unsupported_city')->where('month', null));
});
