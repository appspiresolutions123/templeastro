<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\LibraryCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = Str::title(fake()->unique()->words(4, true));

        return [
            'library_category_id' => LibraryCategory::factory(),
            'type' => 'article',
            'title' => $title,
            'slug' => Str::slug($title),
            'summary' => fake()->sentence(),
            'body' => [
                ['type' => 'paragraph', 'text' => fake()->paragraph()],
                ['type' => 'heading', 'text' => 'Background'],
                ['type' => 'paragraph', 'text' => fake()->paragraph()],
            ],
            'tradition' => 'General',
            'author_name' => 'Temple Astro editorial',
            'content_nature' => 'editorial',
            'references' => [['title' => 'Public-domain reference', 'detail' => 'Test edition']],
            'tags' => [],
            'reading_minutes' => 3,
            'status' => 'published',
            'reviewed_at' => now()->subDays(5),
            'published_at' => now()->subDays(5),
        ];
    }

    /**
     * A verse entry with original script, transliteration and meaning.
     */
    public function verse(): static
    {
        return $this->state(fn () => [
            'type' => 'verse',
            'content_nature' => 'quotation',
            'body' => [
                ['type' => 'verse', 'original' => 'ॐ शान्तिः शान्तिः शान्तिः', 'script_lang' => 'sa-Deva', 'transliteration' => 'oṃ śāntiḥ śāntiḥ śāntiḥ', 'meaning' => 'Om, peace, peace, peace.'],
            ],
        ]);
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

    /**
     * Unpublished draft.
     */
    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft', 'published_at' => null]);
    }
}
