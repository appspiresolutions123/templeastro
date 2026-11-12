<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Enums\ReviewStatus;
use App\Models\Booking;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory()->status(BookingStatus::Completed)->state(fn () => ['completed_at' => now()->subDays(3)]),
            'user_id' => fn (array $attributes) => Booking::find($attributes['booking_id'])->user_id,
            'provider_id' => fn (array $attributes) => Booking::find($attributes['booking_id'])->assigned_provider_id,
            'service_id' => fn (array $attributes) => Booking::find($attributes['booking_id'])->service_id,
            'rating' => fake()->numberBetween(3, 5),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'language' => 'en',
            'status' => ReviewStatus::Pending,
        ];
    }

    /**
     * A review approved by moderation.
     */
    public function approved(): static
    {
        return $this->state(fn () => ['status' => ReviewStatus::Approved, 'moderated_at' => now()]);
    }
}
