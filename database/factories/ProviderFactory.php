<?php

namespace Database\Factories;

use App\Enums\ProviderType;
use App\Enums\VerificationStatus;
use App\Models\City;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Provider>
 */
class ProviderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'type' => ProviderType::Priest,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'headline' => fake()->sentence(6),
            'bio' => fake()->paragraph(),
            'languages' => ['Telugu', 'English'],
            'specializations' => ['Homam'],
            'experience_years' => fake()->numberBetween(3, 30),
            'city_id' => City::factory(),
            'delivery_modes' => ['home', 'online'],
            'verification_status' => VerificationStatus::Approved,
            'verification_scope' => 'Identity and training references checked.',
            'verification_method' => 'Document review and reference call',
            'verified_at' => now()->subMonth(),
            'verification_expires_at' => now()->addYear(),
            'consent_recorded_at' => now()->subMonth(),
            'is_published' => true,
        ];
    }

    /**
     * Provider of the given type.
     */
    public function ofType(ProviderType $type): static
    {
        return $this->state(fn () => ['type' => $type]);
    }

    /**
     * Unpublished provider still in review.
     */
    public function pending(): static
    {
        return $this->state(fn () => ['verification_status' => VerificationStatus::InReview, 'is_published' => false, 'verified_at' => null]);
    }
}
