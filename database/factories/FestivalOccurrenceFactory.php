<?php

namespace Database\Factories;

use App\Models\Festival;
use App\Models\FestivalOccurrence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FestivalOccurrence>
 */
class FestivalOccurrenceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = now()->addDays(20)->startOfDay();

        return [
            'festival_id' => Festival::factory(),
            'year' => $date->year,
            'region' => 'Telugu states',
            'convention' => 'Amanta',
            'starts_on' => $date->toDateString(),
            'ends_on' => null,
            'sources' => [['label' => 'Editorial test source', 'checked_at' => now()->toDateString()]],
            'is_primary' => true,
            'status' => 'published',
            'reviewed_at' => now(),
        ];
    }

    /**
     * Occurrence on a specific civil date (sets the year too).
     */
    public function on(string $date): static
    {
        return $this->state(fn () => ['starts_on' => $date, 'year' => (int) substr($date, 0, 4)]);
    }

    /**
     * Regional or convention variant shown alongside the primary date.
     */
    public function variant(string $region, string $convention): static
    {
        return $this->state(fn () => ['region' => $region, 'convention' => $convention, 'is_primary' => false]);
    }

    /**
     * Unpublished occurrence awaiting review.
     */
    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft']);
    }
}
