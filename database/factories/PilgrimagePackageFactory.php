<?php

namespace Database\Factories;

use App\Enums\ProviderType;
use App\Models\PilgrimagePackage;
use App\Models\Provider;
use App\Models\TourOperatorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PilgrimagePackage>
 */
class PilgrimagePackageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = 'Tirumala darshan trip '.fake()->unique()->numberBetween(1, 99999);

        return [
            'provider_id' => fn () => self::verifiedOperator()->id,
            'title' => $title,
            'slug' => Str::slug($title),
            'summary' => 'Two nights in Tirupati with Tirumala and Tiruchanur temple visits.',
            'description' => 'Comfortable coach travel with a guide who assists with darshan queues.',
            'departure_city_ids' => [],
            'duration_days' => 3,
            'duration_nights' => 2,
            'itinerary' => [
                ['title' => 'Depart and reach Tirupati', 'details' => 'Overnight coach.'],
                ['title' => 'Tirumala', 'details' => 'Darshan assistance and Sri Padmavathi temple.'],
                ['title' => 'Return', 'details' => 'Kapila Theertham and return.'],
            ],
            'inclusions' => ['AC coach', 'Two nights stay', 'Breakfast'],
            'exclusions' => ['Darshan and seva tickets'],
            'transport_mode' => 'bus',
            'stay_category' => 'standard',
            'group_size_min' => 10,
            'group_size_max' => 40,
            'elderly_friendly' => true,
            'accessibility_notes' => 'Wheelchair on request at Tirumala.',
            'price_adult_minor' => 650000,
            'price_child_minor' => 450000,
            'cancellation_terms' => 'Full refund up to 7 days before departure.',
            'status' => 'published',
            'published_at' => now(),
        ];
    }

    /**
     * A draft package.
     */
    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft', 'published_at' => null]);
    }

    /**
     * An approved, published tour operator with verified compliance details.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function verifiedOperator(array $attributes = []): Provider
    {
        $operator = Provider::factory()->ofType(ProviderType::TourOperator)->create(['delivery_modes' => [], ...$attributes]);

        TourOperatorProfile::create([
            'provider_id' => $operator->id,
            'licence_number' => 'TN-TOUR-'.fake()->numberBetween(1000, 9999),
            'tax_registration' => '33ABCDE'.fake()->numberBetween(1000, 9999).'F1Z5',
            'insurance_note' => 'Group travel insurance with a national insurer, valid this year.',
            'verified_at' => now(),
        ]);

        return $operator;
    }
}
