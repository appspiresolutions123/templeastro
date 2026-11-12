<?php

namespace Database\Factories;

use App\Enums\FamilyDateKind;
use App\Models\FamilyDate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FamilyDate>
 */
class FamilyDateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'participant_id' => null,
            'kind' => FamilyDateKind::Birthday,
            'label' => fake()->firstName().'’s birthday',
            'month' => fake()->numberBetween(1, 12),
            'day' => fake()->numberBetween(1, 28),
            'year' => null,
            'tithi_note' => null,
        ];
    }

    /**
     * A shraddham with a tithi note.
     */
    public function shraddham(): static
    {
        return $this->state(fn (): array => [
            'kind' => FamilyDateKind::DeathAnniversary,
            'label' => 'Grandfather’s shraddham',
            'tithi_note' => 'Ashvayuja Krishna Dashami',
        ]);
    }

    /**
     * A shraddham that follows a lunar date (amanta masa, paksha and tithi) instead of a civil date.
     */
    public function lunar(int $masa = 7, string $paksha = 'krishna', int $tithi = 10): static
    {
        return $this->state(fn (): array => [
            'kind' => FamilyDateKind::DeathAnniversary,
            'label' => 'Grandfather’s shraddham',
            'month' => null,
            'day' => null,
            'lunar_masa' => $masa,
            'lunar_paksha' => $paksha,
            'lunar_tithi' => $tithi,
        ]);
    }
}
