<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Services\Panchangam\PanchangamGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('panchangam:generate {--from= : First date (YYYY-MM-DD); defaults to today in each city} {--days=365 : Number of days to cover} {--city=* : City slugs; defaults to every Panchangam-supported city}')]
#[Description('Fill missing Panchangam days with calculated demo data (never replaces reviewed manual or imported days)')]
class GeneratePanchangam extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PanchangamGenerator $generator): int
    {
        $from = $this->option('from');
        $days = (int) $this->option('days');

        if ($from !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $from)) {
            $this->error('Use --from=YYYY-MM-DD.');

            return self::INVALID;
        }

        if ($days < 1 || $days > 1500) {
            $this->error('Use --days between 1 and 1500.');

            return self::INVALID;
        }

        $slugs = array_filter((array) $this->option('city'));
        $cities = City::query()
            ->when($slugs !== [], fn ($query) => $query->whereIn('slug', $slugs), fn ($query) => $query->where('is_panchangam_supported', true))
            ->orderBy('sort')
            ->get();

        if ($slugs !== [] && $cities->count() !== count(array_unique($slugs))) {
            $this->warn('Unknown city slug(s): '.implode(', ', array_diff($slugs, $cities->pluck('slug')->all())));
        }

        $total = 0;

        foreach ($cities as $city) {
            if (! $generator->canCalculate($city)) {
                $this->warn("Skipped {$city->name}: no latitude/longitude.");

                continue;
            }

            $start = $from !== null ? CarbonImmutable::parse((string) $from, $city->timezone ?: 'Asia/Kolkata') : CarbonImmutable::now($city->timezone ?: 'Asia/Kolkata');
            $written = $generator->fillMissing($city, $start, $days);
            $total += $written;

            $this->line("{$city->name}: {$written} day(s) added.");
        }

        $this->info("Calculated {$total} missing Panchangam day(s). Existing records were left unchanged.");

        return self::SUCCESS;
    }
}
