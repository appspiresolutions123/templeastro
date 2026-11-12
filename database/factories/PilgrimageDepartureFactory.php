<?php

namespace Database\Factories;

use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PilgrimageDeparture>
 */
class PilgrimageDepartureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pilgrimage_package_id' => PilgrimagePackage::factory(),
            'starts_on' => now('Asia/Kolkata')->addDays(20)->toDateString(),
            'reporting_time' => '06:00',
            'boarding_point' => 'Main bus stand',
            'seats_total' => 30,
            'seats_left' => 30,
            'status' => 'open',
        ];
    }
}
