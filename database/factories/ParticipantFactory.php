<?php

namespace Database\Factories;

use App\Enums\BirthTimeCertainty;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Participant>
 */
class ParticipantFactory extends Factory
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
            'display_name' => fake()->firstName(),
            'relation' => 'Self',
            'birth_date' => '1990-04-12',
            'birth_time' => '06:45',
            'birth_time_certainty' => BirthTimeCertainty::Known,
            'birth_place' => 'Hyderabad',
            'gotra' => 'Bharadwaja',
            'permission_confirmed_at' => now(),
        ];
    }
}
