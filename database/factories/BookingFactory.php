<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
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
            'service_id' => Service::factory(),
            'domain' => fn (array $attributes) => Service::find($attributes['service_id'])?->domain ?? 'pooja',
            'policy_version_id' => fn (array $attributes) => Service::find($attributes['service_id'])?->policy_version_id,
            'status' => BookingStatus::Submitted,
            'mode' => 'online',
            'language' => 'Telugu',
            'preferred_date' => now()->addDays(7)->toDateString(),
            'preferred_window' => 'morning',
            'contact_name' => fake()->name(),
            'contact_phone' => '+91 98765 43210',
            'intake' => ['purpose' => 'Family well-being'],
            'participants' => [['name' => fake()->firstName(), 'gotra' => 'Unknown']],
            'data_use_consent_at' => now(),
            'submitted_at' => now(),
            'timezone' => 'Asia/Kolkata',
        ];
    }

    /**
     * Booking in a given status.
     */
    public function status(BookingStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
