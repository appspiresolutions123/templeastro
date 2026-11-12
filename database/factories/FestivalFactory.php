<?php

namespace Database\Factories;

use App\Models\Festival;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Festival>
 */
class FestivalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true)).' Utsavam';

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'deity' => 'Ganesha',
            'summary' => fake()->sentence(),
            'significance' => fake()->paragraph(),
            'observances' => ['Morning puja at home', 'Temple visit'],
            'status' => 'published',
        ];
    }

    /**
     * Unpublished festival definition.
     */
    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft']);
    }
}
