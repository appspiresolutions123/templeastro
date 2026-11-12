<?php

namespace App\Services\Panchangam;

use App\Models\City;
use App\Models\PanchangamDay;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Fills gaps in the published Panchangam with calculated (demo) days. Only dates with no record
 * at all for the city and convention are written, so reviewed manual entries, CSV imports and
 * pending drafts are never replaced. Rows are inserted in batches to keep seeding fast.
 */
class PanchangamGenerator
{
    /**
     * Rows per insert statement.
     */
    private const BATCH = 200;

    /**
     * Create a new generator.
     */
    public function __construct(private PanchangamCalculator $calculator) {}

    /**
     * Whether a city has the coordinates the calculator needs.
     */
    public function canCalculate(City $city): bool
    {
        return $city->latitude !== null && $city->longitude !== null;
    }

    /**
     * Insert calculated days for every missing date in [from, from + days). Returns rows written.
     */
    public function fillMissing(City $city, CarbonImmutable $from, int $days, ?User $reviewer = null): int
    {
        if (! $this->canCalculate($city) || $days < 1) {
            return 0;
        }

        $timezone = $city->timezone ?: 'Asia/Kolkata';
        $start = CarbonImmutable::parse($from->toDateString(), $timezone);
        $end = $start->addDays($days - 1);

        $existing = PanchangamDay::query()
            ->where('city_id', $city->id)
            ->where('convention', PanchangamCalculator::CONVENTION)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->pluck('date')
            ->map(fn ($date) => substr((string) $date, 0, 10))
            ->flip();

        $now = now();
        $rows = [];
        $written = 0;

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();

            if ($existing->has($date)) {
                continue;
            }

            $rows[] = $this->row($city, $date, $now, $reviewer);

            if (count($rows) === self::BATCH) {
                PanchangamDay::query()->insert($rows);
                $written += count($rows);
                $rows = [];
            }
        }

        if ($rows !== []) {
            PanchangamDay::query()->insert($rows);
            $written += count($rows);
        }

        return $written;
    }

    /**
     * One raw insert row (JSON columns encoded by hand because insert() skips casts).
     *
     * @return array<string, mixed>
     */
    private function row(City $city, string $date, CarbonImmutable $now, ?User $reviewer): array
    {
        $values = $this->calculator->forDay($city, $date);

        foreach (['tithi', 'nakshatra', 'yoga', 'karana', 'windows'] as $json) {
            $values[$json] = json_encode($values[$json], JSON_UNESCAPED_UNICODE);
        }

        return [
            ...$values,
            'city_id' => $city->id,
            'date' => $date.' 00:00:00',
            'convention' => PanchangamCalculator::CONVENTION,
            'version' => 1,
            'status' => 'published',
            'reviewed_by' => $reviewer?->id,
            'reviewed_at' => $reviewer ? $now : null,
            'published_at' => $now,
            'data_import_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
