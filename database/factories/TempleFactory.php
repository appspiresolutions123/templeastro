<?php

namespace Database\Factories;

use App\Models\City;
use App\Models\Temple;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Temple>
 */
class TempleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Sri '.fake()->unique()->lastName().' Temple';

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'local_name' => null,
            'aliases' => [],
            'deity' => fake()->randomElement(['Shiva', 'Vishnu', 'Hanuman', 'Durga', 'Ganesha']),
            'tradition' => fake()->randomElement(['Shaiva', 'Vaishnava', 'Shakta']),
            'category' => 'Temple',
            'city_id' => City::factory(),
            'latitude' => 17.4,
            'longitude' => 78.5,
            'introduction' => fake()->paragraph(),
            'etiquette' => 'Dress modestly and follow the instructions of temple staff.',
            'sources' => [['label' => 'Editorial test source', 'checked_at' => now()->toDateString()]],
            'relationship' => 'informational',
            'status' => 'published',
            'last_checked_at' => now()->subDays(10),
            'published_at' => now()->subDays(10),
        ];
    }

    /**
     * Unpublished draft listing.
     */
    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft', 'published_at' => null]);
    }

    /**
     * Visit logistics overdue for review (older than 90 days).
     */
    public function stale(): static
    {
        return $this->state(fn () => ['last_checked_at' => now()->subDays(120)]);
    }
}
