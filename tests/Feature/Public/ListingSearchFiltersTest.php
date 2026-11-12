<?php

use App\Models\Article;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\LibraryCategory;
use App\Models\Provider;
use App\Models\Review;
use App\Models\Service;
use App\Models\Temple;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the pooja catalog searches titles with transliteration aliases and keeps the query', function () {
    Service::factory()->create(['title' => 'Ganapathi Homam', 'summary' => 'Removes obstacles.']);
    Service::factory()->create(['title' => 'Satyanarayana Vratam', 'summary' => 'Family vratam.']);

    $this->get('/en/poojas?q=ganesha+homam&city=all')->assertInertia(fn (Assert $page) => $page
        ->where('filters.q', 'ganesha homam')
        ->where('services.total', 1)
        ->where('services.data.0.title', 'Ganapathi Homam'));

    $this->get('/en/poojas?q=nothing-like-this&city=all')->assertInertia(fn (Assert $page) => $page->where('services.total', 0));

    $this->get('/en/poojas?city=all')->assertInertia(fn (Assert $page) => $page
        ->where('filters.q', '')
        ->where('services.total', 2));
});

test('the priest directory searches by name, sorts and filters by a gated verified rating', function () {
    $rated = Provider::factory()->create(['name' => 'Rated Sharma', 'experience_years' => 5]);
    $fewReviews = Provider::factory()->create(['name' => 'Few Reviews Rao', 'experience_years' => 20]);
    $lowRated = Provider::factory()->create(['name' => 'Low Rated Iyer', 'experience_years' => 10]);

    Review::factory()->approved()->count(3)->create(['provider_id' => $rated->id, 'rating' => 5]);
    Review::factory()->approved()->count(2)->create(['provider_id' => $fewReviews->id, 'rating' => 5]);
    Review::factory()->approved()->count(3)->create(['provider_id' => $lowRated->id, 'rating' => 3]);
    Review::factory()->count(3)->create(['provider_id' => $lowRated->id, 'rating' => 5]);

    $this->get('/en/priests')->assertInertia(fn (Assert $page) => $page
        ->where('facets.ratings', ['4', '3'])
        ->where('filters.sort', 'experience')
        ->where('providers.data.0.provider.name', 'Few Reviews Rao')
        ->where('providers.data.0.rating', null)
        ->where('providers.data', fn ($data) => collect($data)->firstWhere('provider.name', 'Rated Sharma')['rating'] == ['average' => 5, 'count' => 3]));

    $this->get('/en/priests?rating=4')->assertInertia(fn (Assert $page) => $page
        ->where('filters.rating', '4')
        ->where('providers.total', 1)
        ->where('providers.data.0.provider.name', 'Rated Sharma'));

    $this->get('/en/priests?rating=3')->assertInertia(fn (Assert $page) => $page->where('providers.total', 2));

    $this->get('/en/priests?sort=rating')->assertInertia(fn (Assert $page) => $page
        ->where('providers.data', fn ($data) => collect($data)->pluck('provider.name')->all() === ['Rated Sharma', 'Low Rated Iyer', 'Few Reviews Rao']));

    $this->get('/en/priests?sort=name')->assertInertia(fn (Assert $page) => $page
        ->where('providers.data.0.provider.name', 'Few Reviews Rao'));

    $this->get('/en/priests?q=sharma')->assertInertia(fn (Assert $page) => $page
        ->where('filters.q', 'sharma')
        ->where('providers.total', 1)
        ->where('providers.data.0.provider.name', 'Rated Sharma'));

    $this->get('/en/priests?rating=5&sort=random')->assertInertia(fn (Assert $page) => $page
        ->where('filters.rating', null)
        ->where('filters.sort', 'experience')
        ->where('providers.total', 3));
});

test('the rating filter is not offered until a provider has enough approved reviews', function () {
    $provider = Provider::factory()->create();
    Review::factory()->approved()->count(2)->create(['provider_id' => $provider->id, 'rating' => 5]);

    $this->get('/en/priests?rating=4')->assertInertia(fn (Assert $page) => $page
        ->where('facets.ratings', [])
        ->where('filters.rating', null)
        ->where('providers.total', 1));
});

test('the temple directory filters by accessibility notes and sorts by most recently checked', function () {
    Temple::factory()->create(['name' => 'Alpha Temple', 'accessibility_info' => 'Ramp at the east gate.', 'last_checked_at' => now()->subDays(40)]);
    Temple::factory()->create(['name' => 'Bravo Temple', 'accessibility_info' => null, 'last_checked_at' => now()->subDay()]);

    $this->get('/en/temples')->assertInertia(fn (Assert $page) => $page
        ->where('filters.sort', 'name')
        ->where('filters.accessible', false)
        ->where('facets.with_accessibility', 1)
        ->where('temples.data.0.name', 'Alpha Temple'));

    $this->get('/en/temples?accessible=1')->assertInertia(fn (Assert $page) => $page
        ->where('filters.accessible', true)
        ->where('temples.total', 1)
        ->where('temples.data.0.name', 'Alpha Temple')
        ->where('seo.noindex', true));

    $this->get('/en/temples?sort=recently-checked')->assertInertia(fn (Assert $page) => $page
        ->where('temples.data.0.name', 'Bravo Temple')
        ->where('seo.noindex', false));

    $this->get('/en/temples?sort=random')->assertSessionHasErrors('sort');
});

test('the festival calendar filters by deity and searches festival names', function () {
    $year = now()->year;
    $ganesh = Festival::factory()->create(['name' => 'Vinayaka Chavithi', 'deity' => 'Ganesha']);
    $shiva = Festival::factory()->create(['name' => 'Maha Shivaratri', 'deity' => 'Shiva']);
    FestivalOccurrence::factory()->for($ganesh)->on("{$year}-09-07")->create();
    FestivalOccurrence::factory()->for($shiva)->on("{$year}-02-26")->create();

    $this->get('/en/festivals')->assertInertia(fn (Assert $page) => $page
        ->has('occurrences', 2)
        ->where('deities', ['Ganesha', 'Shiva'])
        ->where('filters.deity', null)
        ->where('filters.q', ''));

    $this->get('/en/festivals?deity=Shiva')->assertInertia(fn (Assert $page) => $page
        ->has('occurrences', 1)
        ->where('occurrences.0.festival.name', 'Maha Shivaratri')
        ->where('seo.noindex', true));

    $this->get('/en/festivals?q=ganesh+chaturthi')->assertInertia(fn (Assert $page) => $page
        ->where('filters.q', 'ganesh chaturthi')
        ->has('occurrences', 1)
        ->where('occurrences.0.festival.name', 'Vinayaka Chavithi'));
});

test('a library category searches titles and filters by reading time', function () {
    $category = LibraryCategory::factory()->create(['slug' => 'rituals']);
    Article::factory()->for($category, 'category')->create(['title' => 'Quick Sandhya Guide', 'reading_minutes' => 3]);
    Article::factory()->for($category, 'category')->create(['title' => 'Understanding Homam', 'reading_minutes' => 8]);
    Article::factory()->for($category, 'category')->create(['title' => 'Deep Study of Vedas', 'reading_minutes' => 15]);

    $this->get('/en/dharma/category/rituals?length=quick')->assertInertia(fn (Assert $page) => $page
        ->where('filters.length', 'quick')
        ->where('articles.total', 1)
        ->where('articles.data.0.title', 'Quick Sandhya Guide'));

    $this->get('/en/dharma/category/rituals?length=long')->assertInertia(fn (Assert $page) => $page
        ->where('articles.total', 1)
        ->where('articles.data.0.title', 'Deep Study of Vedas'));

    $this->get('/en/dharma/category/rituals?q=havan')->assertInertia(fn (Assert $page) => $page
        ->where('filters.q', 'havan')
        ->where('articles.total', 1)
        ->where('articles.data.0.title', 'Understanding Homam')
        ->where('seo.noindex', true));

    $this->get('/en/dharma/category/rituals?length=forever')->assertInertia(fn (Assert $page) => $page
        ->where('filters.length', null)
        ->where('articles.total', 3));
});
