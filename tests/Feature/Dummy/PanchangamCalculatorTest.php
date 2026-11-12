<?php

use App\Models\City;
use App\Models\PanchangamDay;
use App\Services\Panchangam\PanchangamCalculator;
use Carbon\CarbonImmutable;

const HYDERABAD = [17.385044, 78.486671];

beforeEach(function () {
    $this->calculator = new PanchangamCalculator;
    $this->day = fn (string $date): array => $this->calculator->compute(HYDERABAD[0], HYDERABAD[1], 'Asia/Kolkata', $date);
});

test('known new and full moons give amavasya and purnima at sunrise', function (string $date, string $tithi, string $paksha) {
    $day = ($this->day)($date);

    expect($day['tithi']['name'])->toBe($tithi)
        ->and($day['paksha'])->toBe($paksha);
})->with([
    'new moon 19 Mar 2026 (Ugadi eve)' => ['2026-03-19', 'Amavasya', 'Krishna'],
    'new moon 9 Nov 2026 (after Deepavali)' => ['2026-11-09', 'Amavasya', 'Krishna'],
    'full moon 3 Mar 2026 (Holi)' => ['2026-03-03', 'Purnima', 'Shukla'],
    'full moon 24 Nov 2026 (Kartika Purnima)' => ['2026-11-24', 'Purnima', 'Shukla'],
]);

test('the new moon of 9 November 2026 ends amavasya within minutes of 12:32 IST', function () {
    $ends = CarbonImmutable::parse(($this->day)('2026-11-09')['tithi']['ends_at']);

    expect(abs($ends->diffInMinutes(CarbonImmutable::parse('2026-11-09 12:32', 'Asia/Kolkata'))))->toBeLessThan(10);
});

test('sunrise and sunset in Hyderabad fall in plausible windows', function (string $date, string $earliest, string $latest) {
    $day = ($this->day)($date);

    expect($day['sunrise'])->toBeGreaterThanOrEqual($earliest)
        ->and($day['sunrise'])->toBeLessThanOrEqual($latest)
        ->and($day['sunset'])->toBeGreaterThan('17:30:00')
        ->and($day['sunset'])->toBeLessThan('19:00:00');
})->with([
    'November' => ['2026-11-11', '06:10:00', '06:30:00'],
    'June solstice' => ['2026-06-21', '05:35:00', '05:55:00'],
    'January' => ['2027-01-15', '06:40:00', '07:00:00'],
]);

test('rahu kalam moves through the day by weekday and every window is inside daylight', function () {
    $week = collect(range(0, 6))->map(fn (int $offset) => ($this->day)(CarbonImmutable::parse('2026-11-16')->addDays($offset)->toDateString()));
    $rahu = fn (array $day): array => collect($day['windows'])->firstWhere('name', 'Rahu kalam');

    // Rahu kalam is the 2nd eighth of daylight on Monday, then Sat, Fri, Wed, Thu, Tue and the 8th on Sunday.
    expect($week->sortBy(fn (array $day) => $rahu($day)['starts'])->pluck('weekday')->values()->all())
        ->toBe(['Monday', 'Saturday', 'Friday', 'Wednesday', 'Thursday', 'Tuesday', 'Sunday']);

    foreach ($week as $day) {
        foreach ($day['windows'] as $window) {
            expect($window['starts'])->toBeLessThan($window['ends']);
        }

        $abhijit = collect($day['windows'])->firstWhere('name', 'Abhijit muhurtham');

        expect($rahu($day)['starts'])->toBeGreaterThanOrEqual($day['sunrise'])
            ->and($rahu($day)['ends'])->toBeLessThanOrEqual($day['sunset'])
            ->and($abhijit['starts'] < '12:30:00' && $abhijit['ends'] > '11:45:00')->toBeTrue();
    }
});

test('a calculated day has every field the public page and importer use', function () {
    $day = ($this->day)('2027-01-15');

    expect($day)->toHaveKeys(['timezone', 'weekday', 'sunrise', 'sunset', 'moonrise', 'samvatsara', 'ayana', 'ritu', 'masa', 'paksha', 'tithi', 'nakshatra', 'yoga', 'karana', 'windows', 'source'])
        ->and($day['weekday'])->toBe('Friday')
        ->and($day['masa'])->toBe('Pushya')
        ->and($day['ayana'])->toBe('Uttarayana')
        ->and($day['source'])->toBe(PanchangamCalculator::SOURCE)
        ->and(collect($day['windows'])->pluck('name')->all())->toBe(['Brahma muhurtham', 'Abhijit muhurtham', 'Rahu kalam', 'Yamagandam', 'Gulika kalam']);

    foreach (['tithi', 'nakshatra', 'yoga', 'karana'] as $limb) {
        expect($day[$limb])->toHaveKeys(['number', 'name', 'ends_at', 'next'])
            ->and(CarbonImmutable::parse($day[$limb]['ends_at'])->isAfter(CarbonImmutable::parse('2027-01-15 '.$day['sunrise'], 'Asia/Kolkata')))->toBeTrue();
    }
});

test('lunar dates resolve to known civil dates and skip leap months', function () {
    $from = CarbonImmutable::parse('2026-01-01', 'Asia/Kolkata');

    // Ugadi (Chaitra Shukla Pratipada) 2027 and nija Jyeshtha Purnima 2026 (Adhika Jyeshtha precedes it).
    expect($this->calculator->nextLunarDate(1, 'shukla', 1, CarbonImmutable::parse('2026-11-11', 'Asia/Kolkata'), ...HYDERABAD)?->toDateString())->toBe('2027-04-07')
        ->and($this->calculator->nextLunarDate(3, 'shukla', 15, $from, ...HYDERABAD)?->toDateString())->toBe('2026-06-29');
});

test('panchangam:generate fills only missing days and never replaces reviewed records', function () {
    $city = City::factory()->create(['slug' => 'demo-city', 'latitude' => HYDERABAD[0], 'longitude' => HYDERABAD[1]]);
    $manual = PanchangamDay::factory()->for($city)->on('2027-02-02')->create(['source' => 'Reviewed manual entry', 'version' => 3]);
    $draft = PanchangamDay::factory()->for($city)->on('2027-02-04')->draft()->create(['source' => 'Pending import']);
    $unsupported = City::factory()->create(['is_panchangam_supported' => false, 'latitude' => 16.5, 'longitude' => 80.6]);
    $noCoordinates = City::factory()->create();

    $this->artisan('panchangam:generate', ['--from' => '2027-02-01', '--days' => 5])
        ->expectsOutputToContain("Skipped {$noCoordinates->name}: no latitude/longitude.")
        ->assertSuccessful();

    $days = PanchangamDay::query()->where('city_id', $city->id)->orderBy('date')->get();

    expect($days)->toHaveCount(5)
        ->and($days->pluck('source')->all())->toBe([PanchangamCalculator::SOURCE, 'Reviewed manual entry', PanchangamCalculator::SOURCE, 'Pending import', PanchangamCalculator::SOURCE])
        ->and($manual->refresh()->version)->toBe(3)
        ->and($draft->refresh()->status)->toBe('draft')
        ->and($days->first()->status)->toBe('published')
        ->and($days->first()->tithi)->toHaveKeys(['name', 'ends_at', 'next'])
        ->and(PanchangamDay::query()->where('city_id', $unsupported->id)->exists())->toBeFalse();

    $this->artisan('panchangam:generate', ['--from' => '2027-02-01', '--days' => 5])->assertSuccessful();
    $this->artisan('panchangam:generate', ['--from' => '2027-02-01', '--days' => 2, '--city' => [$unsupported->slug]])->assertSuccessful();

    expect(PanchangamDay::query()->where('city_id', $city->id)->count())->toBe(5)
        ->and(PanchangamDay::query()->where('city_id', $unsupported->id)->count())->toBe(2);

    $this->get('/en/panchangam/demo-city/2027-02-01')->assertOk()->assertInertia(fn ($page) => $page
        ->where('day.source', PanchangamCalculator::SOURCE)
        ->where('day.weekday', 'Monday'));
});

test('panchangam:generate rejects malformed options', function () {
    $this->artisan('panchangam:generate', ['--from' => '01-02-2027'])->assertExitCode(2);
    $this->artisan('panchangam:generate', ['--days' => 0])->assertExitCode(2);
});
