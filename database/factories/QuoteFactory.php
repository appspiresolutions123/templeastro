<?php

namespace Database\Factories;

use App\Enums\QuoteStatus;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDays(7)->setTime(4, 30);

        return [
            'booking_id' => Booking::factory(),
            'version' => 1,
            'provider_id' => Provider::factory(),
            'starts_at' => $start,
            'ends_at' => $start->addHours(2),
            'mode' => 'online',
            'base_minor' => 350000,
            'total_minor' => 350000,
            'currency' => 'INR',
            'status' => QuoteStatus::Issued,
            'expires_at' => now()->addDays(2),
        ];
    }
}
