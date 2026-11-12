<?php

use App\Models\Article;
use App\Models\Provider;
use App\Models\Service;
use App\Models\SupportCase;
use App\Models\Temple;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('curated aliases match alternative spellings', function () {
    Service::factory()->create(['title' => 'Satyanarayana Pooja', 'summary' => 'Household vratam']);
    Temple::factory()->create(['name' => 'Karmanghat Hanuman Temple', 'deity' => 'Hanuman']);

    $this->get('/en/search?q=satyanarayana+puja')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/Search')
            ->where('counts.services', 1)
            ->where('results.data.0.title', 'Satyanarayana Pooja')
            ->where('seo.noindex', true));

    $this->get('/en/search?q=anjaneya')
        ->assertInertia(fn (Assert $page) => $page->where('counts.temples', 1)->where('results.data.0.type', 'temples'));
});

test('basic typo tolerance finds near-miss spellings', function () {
    Temple::factory()->create(['name' => 'Simhachalam Temple', 'deity' => 'Narasimha']);

    $this->get('/en/search?q=simhachalm')
        ->assertInertia(fn (Assert $page) => $page->where('counts.temples', 1)->where('suggestion', 'simhachalam'));
});

test('search never returns drafts, unbookable providers or private records', function () {
    Temple::factory()->draft()->create(['name' => 'Hidden Ganesha Shrine']);
    Article::factory()->draft()->create(['title' => 'Ganesha draft notes']);
    Service::factory()->paused()->create(['title' => 'Ganesha paused pooja']);
    Provider::factory()->pending()->create(['name' => 'Ganesha Sharma']);
    SupportCase::factory()->create(['subject' => 'Ganesha booking complaint']);

    $this->get('/en/search?q=ganesha')
        ->assertInertia(fn (Assert $page) => $page->where('counts.all', 0)->has('results.data', 0));
});

test('domain tabs filter results while keeping counts for every type', function () {
    Service::factory()->create(['title' => 'Lakshmi Kubera Puja']);
    Article::factory()->create(['title' => 'Lakshmi, goddess of abundance']);

    $this->get('/en/search?q=lakshmi&type=articles')
        ->assertInertia(fn (Assert $page) => $page
            ->where('type', 'articles')
            ->where('counts.services', 1)
            ->where('counts.articles', 1)
            ->has('results.data', 1)
            ->where('results.data.0.type', 'articles'));
});

test('an empty query renders the search landing without results', function () {
    $this->get('/en/search')->assertOk()->assertInertia(fn (Assert $page) => $page->where('results', null));
});

test('invalid search types are rejected', function () {
    $this->get('/en/search?q=x&type=bookings')->assertRedirect();
});

test('instant suggestions return the top published matches as JSON', function () {
    Service::factory()->create(['title' => 'Ganapathi Homam', 'slug' => 'ganapathi-homam', 'summary' => 'Removes obstacles']);
    Temple::factory()->create(['name' => 'Dodda Ganapathi Temple', 'deity' => 'Ganesha']);
    Temple::factory()->draft()->create(['name' => 'Hidden Ganapathi Shrine']);
    Service::factory()->paused()->create(['title' => 'Ganapathi paused pooja']);

    $this->getJson('/en/search/suggest?q=ganapathi')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertJsonPath('query', 'ganapathi')
        ->assertJsonPath('total', 2)
        ->assertJsonCount(2, 'items')
        ->assertJsonPath('items.0.title', 'Ganapathi Homam')
        ->assertJsonPath('items.0.url', '/en/poojas/ganapathi-homam')
        ->assertJsonPath('items.1.type', 'temples')
        ->assertJsonPath('all_url', '/en/search?q=ganapathi');
});

test('instant suggestions need two characters and are rate limited', function () {
    Service::factory()->create(['title' => 'Ganapathi Homam']);

    $this->getJson('/en/search/suggest?q=g')
        ->assertOk()
        ->assertJsonPath('items', [])
        ->assertJsonPath('total', 0);

    $this->getJson('/en/search/suggest?q='.str_repeat('a', 121))->assertUnprocessable();

    foreach (range(1, 88) as $attempt) {
        $this->getJson('/en/search/suggest?q=ga');
    }

    $this->getJson('/en/search/suggest?q=ga')->assertTooManyRequests();
});
