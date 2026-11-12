<?php

namespace Database\Factories;

use App\Enums\PricingType;
use App\Enums\ServiceDomain;
use App\Models\PolicyVersion;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = Str::title(fake()->unique()->words(3, true));

        return [
            'domain' => ServiceDomain::Pooja,
            'service_category_id' => ServiceCategory::factory(),
            'title' => $title,
            'slug' => Str::slug($title),
            'summary' => fake()->sentence(),
            'description' => fake()->paragraph(),
            'inclusions' => ['Priest dakshina', 'Ritual guidance'],
            'exclusions' => ['Travel outside the service zone'],
            'delivery_modes' => ['home', 'online'],
            'languages' => ['Telugu', 'Sanskrit'],
            'duration_minutes' => 120,
            'capacity' => 1,
            'lead_time_hours' => 48,
            'pricing_type' => PricingType::Fixed,
            'price_minor' => 350000,
            'currency' => 'INR',
            'assignment_model' => 'assigned',
            'policy_version_id' => PolicyVersion::factory(),
            'status' => 'published',
        ];
    }

    /**
     * Service in the given domain.
     */
    public function inDomain(ServiceDomain $domain): static
    {
        return $this->state(fn () => ['domain' => $domain, 'delivery_modes' => $domain === ServiceDomain::Pooja ? ['home', 'online'] : ['online']]);
    }

    /**
     * Quote-required service.
     */
    public function quoted(): static
    {
        return $this->state(fn () => ['pricing_type' => PricingType::Quote, 'price_minor' => null, 'price_note' => 'Quote after review']);
    }

    /**
     * Paused service.
     */
    public function paused(): static
    {
        return $this->state(fn () => ['status' => 'paused']);
    }
}
