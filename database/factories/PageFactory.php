<?php

namespace Database\Factories;

use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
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
            'slug' => Str::slug($title),
            'title' => $title,
            'summary' => fake()->sentence(),
            'body' => "## Background\n\n".fake()->paragraph(),
            'seo_description' => null,
            'image_path' => null,
            'status' => 'published',
            'published_at' => now()->subDays(5),
            'reviewed_at' => now()->subDays(5),
            'sort' => 0,
        ];
    }

    /**
     * Unpublished draft.
     */
    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft', 'published_at' => null, 'reviewed_at' => null]);
    }

    /**
     * Withdrawn page (kept in history).
     */
    public function archived(): static
    {
        return $this->state(fn () => ['status' => 'archived']);
    }

    /**
     * Approved translation for a locale.
     *
     * @param  array<string, mixed>  $fields
     */
    public function translated(string $locale, array $fields): static
    {
        return $this->state(fn () => ['translations' => [$locale => [...$fields, 'approved' => true]]]);
    }
}
