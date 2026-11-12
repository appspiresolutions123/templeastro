<?php

namespace Database\Factories;

use App\Models\PolicyVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PolicyVersion>
 */
class PolicyVersionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'cancellation_refunds',
            'slug' => 'cancellation-refunds',
            'title' => 'Cancellation and refunds',
            'version' => fake()->unique()->numberBetween(1, 1_000_000),
            'body' => fake()->paragraphs(3, true),
            'rules' => ['tiers' => [
                ['hours_before' => 72, 'refund_percent' => 100],
                ['hours_before' => 24, 'refund_percent' => 50],
            ]],
            'status' => 'published',
            'effective_at' => now()->subDay(),
        ];
    }
}
