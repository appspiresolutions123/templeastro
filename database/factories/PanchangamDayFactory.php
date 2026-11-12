<?php

namespace Database\Factories;

use App\Models\City;
use App\Models\PanchangamDay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PanchangamDay>
 */
class PanchangamDayFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = now('Asia/Kolkata')->toDateString();

        return [
            'city_id' => City::factory(),
            'date' => $date,
            'convention' => 'amanta',
            'timezone' => 'Asia/Kolkata',
            'weekday' => now('Asia/Kolkata')->englishDayOfWeek,
            'sunrise' => '06:12:00',
            'sunset' => '17:48:00',
            'moonrise' => '19:30:00',
            'samvatsara' => 'Parabhava',
            'ayana' => 'Dakshinayana',
            'ritu' => 'Sharad',
            'masa' => 'Ashvayuja',
            'paksha' => 'Krishna',
            'tithi' => ['number' => 18, 'name' => 'Tritiya', 'paksha' => 'Krishna', 'ends_at' => $date.'T23:40:00+05:30', 'next' => 'Chaturthi'],
            'nakshatra' => ['number' => 3, 'name' => 'Krittika', 'ends_at' => now('Asia/Kolkata')->addDay()->toDateString().'T02:15:00+05:30', 'next' => 'Rohini'],
            'yoga' => ['number' => 17, 'name' => 'Vyatipata', 'ends_at' => $date.'T15:05:00+05:30', 'next' => 'Variyan'],
            'karana' => ['number' => 35, 'name' => 'Vanija', 'ends_at' => $date.'T12:10:00+05:30', 'next' => 'Vishti'],
            'windows' => [
                ['kind' => 'auspicious', 'name' => 'Abhijit muhurtham', 'starts' => '11:38:00', 'ends' => '12:24:00'],
                ['kind' => 'inauspicious', 'name' => 'Rahu kalam', 'starts' => '12:01:00', 'ends' => '13:28:00'],
            ],
            'source' => 'Test fixture source',
            'version' => 1,
            'status' => 'published',
            'reviewed_at' => now(),
            'published_at' => now(),
        ];
    }

    /**
     * Record for a specific civil date.
     */
    public function on(string $date): static
    {
        return $this->state(fn () => ['date' => $date]);
    }

    /**
     * Unpublished draft awaiting review.
     */
    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft', 'published_at' => null]);
    }
}
