<?php

namespace Database\Factories;

use App\Enums\SlotStatus;
use App\Models\AvailabilitySlot;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AvailabilitySlot>
 */
class AvailabilitySlotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDays(5)->setTime(4, 30);

        return [
            'provider_id' => Provider::factory(),
            'starts_at' => $start,
            'ends_at' => $start->addHours(2),
            'timezone' => 'Asia/Kolkata',
            'capacity' => 1,
            'buffer_minutes' => 30,
            'status' => SlotStatus::Open,
        ];
    }
}
