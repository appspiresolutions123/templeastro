<?php

namespace Database\Factories;

use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Models\SupportCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportCase>
 */
class SupportCaseFactory extends Factory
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
            'category' => CaseCategory::Booking,
            'subject' => fake()->sentence(5),
            'status' => CaseStatus::Open,
            'priority' => 'normal',
            'source' => 'account',
            'due_at' => now()->addDay(),
        ];
    }
}
