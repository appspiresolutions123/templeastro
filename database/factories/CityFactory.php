<?php

namespace Database\Factories;

use App\Models\City;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<City>
 */
class CityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'state' => 'Telangana',
            'state_slug' => 'telangana',
            'timezone' => 'Asia/Kolkata',
            'postcode_prefixes' => ['500'],
            'is_service_zone' => true,
            'is_panchangam_supported' => true,
            'supported_locales' => ['en', 'te'],
        ];
    }

    /**
     * A city with informational content only.
     */
    public function informationalOnly(): static
    {
        return $this->state(fn () => ['is_service_zone' => false, 'postcode_prefixes' => []]);
    }
}
