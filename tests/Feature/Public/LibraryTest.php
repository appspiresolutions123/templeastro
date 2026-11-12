<?php

use App\Models\Article;
use App\Models\LibraryCategory;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the library home lists categories with published counts', function () {
    $category = LibraryCategory::factory()->create();
    Article::factory()->for($category, 'category')->count(2)->create();
    Article::factory()->for($category, 'category')->draft()->create();

    $this->get('/en/dharma')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/dharma/Index')
        ->where('categories.0.article_count', 2)
        ->has('recent', 2));
});

test('a category page paginates its published articles', function () {
    $category = LibraryCategory::factory()->create(['slug' => 'deities']);
    Article::factory()->for($category, 'category')->count(11)->create();

    $this->get('/en/dharma/category/deities')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/dharma/Category')
        ->where('articles.total', 11)
        ->has('articles.data', 9));

    $this->get('/en/dharma/category/deities?page=2')->assertInertia(fn (Assert $page) => $page->has('articles.data', 2));
    $this->get('/en/dharma/category/unknown')->assertNotFound();
});

test('a verse keeps original, transliteration and meaning distinct with article metadata', function () {
    $article = Article::factory()->verse()->create(['slug' => 'shanti-mantra']);

    $this->get('/en/dharma/shanti-mantra')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/dharma/Show')
        ->where('article.content_nature', 'quotation')
        ->where('article.body.0.type', 'verse')
        ->where('article.body.0.script_lang', 'sa-Deva')
        ->has('article.body.0.transliteration')
        ->has('article.body.0.meaning')
        ->has('article.references', 1)
        ->where('article.language.is_fallback', false)
        ->where('seo.json_ld', fn ($items) => str_contains($items[0], '"@type":"Article"') && str_contains($items[1], '"@type":"BreadcrumbList"')));
});

test('a missing Telugu body shows an explicit English fallback notice', function () {
    Article::factory()->create(['slug' => 'english-only']);
    Article::factory()->translated('te', ['title' => 'శీర్షిక', 'summary' => 'సారాంశం'])->create(['slug' => 'title-only']);
    Article::factory()->translated('te', ['title' => 'సంకల్పం', 'body' => [['type' => 'paragraph', 'text' => 'తెలుగు పాఠం']]])->create(['slug' => 'fully-translated']);

    $this->get('/te/dharma/english-only')->assertInertia(fn (Assert $page) => $page->where('article.language.is_fallback', true)->where('article.language.shown', 'en'));
    $this->get('/te/dharma/title-only')->assertInertia(fn (Assert $page) => $page->where('article.title', 'శీర్షిక')->where('article.language.is_fallback', true));
    $this->get('/te/dharma/fully-translated')->assertInertia(fn (Assert $page) => $page
        ->where('article.language.is_fallback', false)
        ->where('article.body.0.text', 'తెలుగు పాఠం'));
});

test('long articles get a table of contents built from headings', function () {
    Article::factory()->create(['slug' => 'long-read', 'body' => [
        ['type' => 'heading', 'text' => 'One'], ['type' => 'paragraph', 'text' => 'a'],
        ['type' => 'heading', 'text' => 'Two'], ['type' => 'paragraph', 'text' => 'b'],
        ['type' => 'heading', 'text' => 'One'], ['type' => 'paragraph', 'text' => 'c'],
    ]]);

    $this->get('/en/dharma/long-read')->assertInertia(fn (Assert $page) => $page
        ->where('article.toc', [['id' => 'one', 'text' => 'One'], ['id' => 'two', 'text' => 'Two'], ['id' => 'one-2', 'text' => 'One']]));
});

test('draft articles are not found and withdrawn articles explain they are gone', function () {
    Article::factory()->draft()->create(['slug' => 'draft-piece']);
    Article::factory()->create(['slug' => 'withdrawn-piece', 'status' => 'archived']);

    $this->get('/en/dharma/draft-piece')->assertNotFound();
    $this->get('/en/dharma/withdrawn-piece')->assertStatus(410)->assertInertia(fn (Assert $page) => $page->component('public/dharma/Withdrawn')->has('category.slug'));
});
