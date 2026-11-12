<?php

namespace App\Services\Public;

use App\Models\City;
use App\Models\PanchangamDay;
use App\Models\User;
use App\Services\Panchangam\PanchangamCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Deterministic demo Panchangam fixtures. The astronomy lives in PanchangamCalculator; this class
 * keeps the original upsert-style seeding API. New code should use PanchangamGenerator, which only
 * fills missing days and never replaces reviewed manual or imported records.
 *
 * This is NOT a licensed or reviewed Panchangam source. Records it produces are labelled as a
 * demo fixture and must be replaced by an approved source before launch (REQ C01, C03).
 */
class DemoPanchangamGenerator
{
    public const SOURCE = PanchangamCalculator::SOURCE;

    public const CONVENTION = PanchangamCalculator::CONVENTION;

    /**
     * Create a new generator.
     */
    public function __construct(private ?PanchangamCalculator $calculator = null)
    {
        $this->calculator ??= new PanchangamCalculator;
    }

    /**
     * Seed published demo records for a city over an inclusive date range (updates existing days).
     */
    public function seed(City $city, CarbonInterface $from, CarbonInterface $to, ?User $reviewer = null): int
    {
        $count = 0;

        for ($day = CarbonImmutable::parse($from->toDateString()); $day->lte($to); $day = $day->addDay()) {
            $record = PanchangamDay::query()
                ->where('city_id', $city->id)
                ->whereDate('date', $day->toDateString())
                ->where('convention', self::CONVENTION)
                ->first() ?? new PanchangamDay(['city_id' => $city->id, 'date' => $day->toDateString(), 'convention' => self::CONVENTION]);

            $record->fill([
                ...$this->forDay($city, $day->toDateString()),
                'status' => 'published',
                'reviewed_by' => $reviewer?->id,
                'reviewed_at' => $reviewer ? now() : null,
                'published_at' => $record->published_at ?? now(),
            ])->save();

            $count++;
        }

        return $count;
    }

    /**
     * Computed attributes for one civil date in a city.
     *
     * @return array<string, mixed>
     */
    public function forDay(City $city, string $date): array
    {
        return $this->calculator->forDay($city, $date);
    }

    /**
     * 0-based tithi (0–29) at a UTC timestamp.
     */
    public function tithiIndex(float $timestamp): int
    {
        return $this->calculator->tithiIndex($timestamp);
    }

    /**
     * Sunrise and sunset UTC timestamps for a civil date.
     *
     * @return array{0: float, 1: float}
     */
    public function sunriseSunset(CarbonImmutable $civilDate, float $lat, float $lng): array
    {
        return $this->calculator->sunriseSunset($civilDate, $lat, $lng);
    }
}
