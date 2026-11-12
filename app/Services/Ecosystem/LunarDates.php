<?php

namespace App\Services\Ecosystem;

use App\Models\City;
use App\Models\FamilyDate;
use App\Services\Panchangam\PanchangamCalculator;
use Carbon\CarbonImmutable;

/**
 * Next civil date of a tithi-based family date (amanta masa + paksha + tithi), calculated with the
 * demo Panchangam calculator at the devotee's city (or the default city). The tithi prevailing at
 * sunrise decides the day, like the published Panchangam. Results are memoised per request.
 */
class LunarDates
{
    /**
     * Fallback coordinates (Hyderabad) when no city has coordinates.
     */
    private const FALLBACK = [17.385044, 78.486671, 'Asia/Kolkata'];

    /**
     * @var array<string, CarbonImmutable|null>
     */
    private array $memo = [];

    /**
     * Create a new resolver.
     */
    public function __construct(private PanchangamCalculator $calculator) {}

    /**
     * Next civil date on or after $from for a family date with a lunar rule.
     */
    public function next(FamilyDate $date, CarbonImmutable $from): ?CarbonImmutable
    {
        if (! $date->isLunar()) {
            return null;
        }

        [$lat, $lng, $timezone] = $this->location($date);
        $key = implode('|', [$date->lunar_masa, $date->lunar_paksha, $date->lunar_tithi, $lat, $lng, $from->toDateString()]);

        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $this->calculator->nextLunarDate((int) $date->lunar_masa, (string) $date->lunar_paksha, (int) $date->lunar_tithi, $from, $lat, $lng, $timezone);
        }

        return $this->memo[$key];
    }

    /**
     * Readable, translated rule such as "Bhadrapada Krishna Ashtami".
     */
    public function label(FamilyDate $date): ?string
    {
        if (! $date->isLunar()) {
            return null;
        }

        return implode(' ', [
            __(PanchangamCalculator::MASAS[$date->lunar_masa - 1]),
            __(ucfirst((string) $date->lunar_paksha)),
            __(FamilyDate::tithiName((string) $date->lunar_paksha, (int) $date->lunar_tithi)),
        ]);
    }

    /**
     * Masa, paksha and tithi choices for the family date form.
     *
     * @return array{masas: list<array{value: int, label: string}>, pakshas: list<array{value: string, label: string}>, tithis: array<string, list<array{value: int, label: string}>>}
     */
    public function options(): array
    {
        $tithis = fn (string $paksha): array => collect(range(1, 15))
            ->map(fn (int $tithi): array => ['value' => $tithi, 'label' => $tithi.'. '.__(FamilyDate::tithiName($paksha, $tithi))])
            ->all();

        return [
            'masas' => collect(PanchangamCalculator::MASAS)->map(fn (string $masa, int $index): array => ['value' => $index + 1, 'label' => __($masa)])->values()->all(),
            'pakshas' => [
                ['value' => 'shukla', 'label' => __('Shukla (waxing)')],
                ['value' => 'krishna', 'label' => __('Krishna (waning)')],
            ],
            'tithis' => ['shukla' => $tithis('shukla'), 'krishna' => $tithis('krishna')],
        ];
    }

    /**
     * Coordinates used for sunrise: the owner's city, else the default city, else Hyderabad.
     *
     * @return array{0: float, 1: float, 2: string}
     */
    private function location(FamilyDate $date): array
    {
        $city = $date->user?->city;

        if ($city === null || $city->latitude === null || $city->longitude === null) {
            $city = City::query()->where('slug', config('temple.default_city'))->whereNotNull('latitude')->first();
        }

        return $city ? [(float) $city->latitude, (float) $city->longitude, $city->timezone ?: 'Asia/Kolkata'] : self::FALLBACK;
    }
}
