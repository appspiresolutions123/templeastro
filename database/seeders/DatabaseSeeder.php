<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CitySeeder::class,
            StaffSeeder::class,
            DevoteeSeeder::class,
            PolicySeeder::class,
            SettingSeeder::class,
            CatalogSeeder::class,
            MediaSeeder::class,
        ]);

        // Module seeders (content library, demo bookings, partner logins) register here when present.
        foreach (['ContentSeeder', 'DemoBookingSeeder', 'PartnerSeeder', 'PilgrimageSeeder', 'EcosystemSeeder'] as $seeder) {
            if (class_exists(__NAMESPACE__.'\\'.$seeder)) {
                $this->call(__NAMESPACE__.'\\'.$seeder);
            }
        }
    }
}
