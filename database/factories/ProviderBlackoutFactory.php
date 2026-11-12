<?php

namespace Database\Factories;

use App\Models\Provider;
use App\Models\ProviderBlackout;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderBlackout>
 */
class ProviderBlackoutFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDays(3)->startOfDay();

        return [
            'provider_id' => Provider::factory(),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addDays(2),
            'timezone' => 'Asia/Kolkata',
            'reason' => fake()->randomElement(['Family function', 'Temple festival duty', 'Travel']),
        ];
    }
}
