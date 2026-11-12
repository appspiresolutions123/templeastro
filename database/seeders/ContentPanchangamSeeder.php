<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\User;
use App\Services\Panchangam\PanchangamGenerator;
use Illuminate\Database\Seeder;

/**
 * Calculated demo Panchangam for every supported city: 7 days back to config('temple.panchangam.seed_days')
 * (365 by default) forward. Only missing days are written, so re-seeding is quick and never replaces
 * reviewed records. Clearly labelled as a computed demo fixture until a licensed source is connected (REQ C01).
 */
class ContentPanchangamSeeder extends Seeder
{
    /**
     * Seed demo Panchangam days.
     */
    public function run(PanchangamGenerator $generator): void
    {
        $reviewer = User::where('email', 'reviewer@templeastro.test')->first();
        $days = max(1, (int) config('temple.panchangam.seed_days', 365));

        City::query()->where('is_panchangam_supported', true)->orderBy('sort')->each(function (City $city) use ($generator, $reviewer, $days): void {
            $generator->fillMissing($city, now($city->timezone)->startOfDay()->subDays(7), $days + 8, $reviewer);
        });
    }
}
