<?php

use App\Models\Article;
use App\Models\LibraryCategory;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->category = LibraryCategory::factory()->create(['slug' => 'rituals']);
});

test('a library category filters by type and tradition, combined', function () {
    Article::factory()->for($this->category, 'category')->create(['title' => 'Shaiva Article', 'tradition' => 'Shaiva']);
    Article::factory()->for($this->category, 'category')->verse()->create(['title' => 'Shaiva Verse', 'tradition' => 'Shaiva']);
    Article::factory()->for($this->category, 'category')->verse()->create(['title' => 'Vaishnava Verse', 'tradition' => 'Vaishnava']);
    Article::factory()->for($this->category, 'category')->draft()->create(['title' => 'Draft', 'tradition' => 'Shakta']);

    $this->get('/en/dharma/category/rituals')->assertInertia(fn (Assert $page) => $page
        ->where('articles.total', 3)
        ->where('publishedCount', 3)
        ->where('facets.types', ['article', 'verse'])
        ->where('facets.traditions', ['Shaiva', 'Vaishnava'])
        ->where('filters', ['q' => '', 'type' => null, 'tradition' => null, 'length' => null, 'sort' => 'newest']));

    $this->get('/en/dharma/category/rituals?type=verse')->assertInertia(fn (Assert $page) => $page
        ->where('articles.total', 2)
        ->where('filters.type', 'verse')
        ->where('seo.noindex', true));

    $this->get('/en/dharma/category/rituals?type=verse&tradition=Shaiva')->assertInertia(fn (Assert $page) => $page
        ->where('articles.total', 1)
        ->where('articles.data.0.title', 'Shaiva Verse'));

    $this->get('/en/dharma/category/rituals?tradition=Shakta')->assertInertia(fn (Assert $page) => $page
        ->where('filters.tradition', null)
        ->where('articles.total', 3));
});

test('a library category sorts newest first, A to Z or shortest read', function () {
    Article::factory()->for($this->category, 'category')->create(['title' => 'Bravo', 'reading_minutes' => 2, 'published_at' => now()->subDays(3)]);
    Article::factory()->for($this->category, 'category')->create(['title' => 'Alpha', 'reading_minutes' => 9, 'published_at' => now()->subDay()]);
    Article::factory()->for($this->category, 'category')->create(['title' => 'Charlie', 'reading_minutes' => 5, 'published_at' => now()->subHours(2)]);

    $titles = fn (string $query) => fn (Assert $page) => $page->where('articles.data', fn ($data) => collect($data)->pluck('title')->all() === explode(',', $query));

    $this->get('/en/dharma/category/rituals')->assertInertia($titles('Charlie,Alpha,Bravo'));
    $this->get('/en/dharma/category/rituals?sort=title')->assertInertia($titles('Alpha,Bravo,Charlie'));
    $this->get('/en/dharma/category/rituals?sort=shortest')->assertInertia($titles('Bravo,Charlie,Alpha'));
    $this->get('/en/dharma/category/rituals?sort=random&type=poem')->assertInertia(fn (Assert $page) => $page
        ->where('filters.sort', 'newest')
        ->where('filters.type', null)
        ->where('articles.total', 3));
});

test('library category pagination links keep the filters', function () {
    Article::factory()->for($this->category, 'category')->verse()->count(10)->create();

    $this->get('/en/dharma/category/rituals?type=verse&sort=title&page=2')->assertInertia(fn (Assert $page) => $page
        ->has('articles.data', 1)
        ->where('articles.links.1.url', fn (string $url) => str_contains($url, 'type=verse') && str_contains($url, 'sort=title')));
});
