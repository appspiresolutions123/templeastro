<?php

namespace Database\Seeders;

use App\Http\Controllers\Public\SitemapController;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

/**
 * Public content seed: temples, festivals, library, help, demo Panchangam and home placements.
 */
class ContentSeeder extends Seeder
{
    /**
     * Seed public content.
     */
    public function run(): void
    {
        $this->call([
            ContentTempleSeeder::class,
            ContentFestivalSeeder::class,
            ContentLibrarySeeder::class,
            ContentHelpSeeder::class,
            ContentPanchangamSeeder::class,
            ContentPlacementSeeder::class,
            PageSeeder::class,
        ]);

        Cache::forget(SitemapController::CACHE_KEY);
        Cache::forget('public-search.vocabulary');
    }
}
