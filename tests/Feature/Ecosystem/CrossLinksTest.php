<?php

use App\Enums\ServiceDomain;
use App\Models\Article;
use App\Models\City;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Temple;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

function ecosystemFestival(array $attributes = [], ?string $on = null): Festival
{
    $festival = Festival::factory()->create($attributes);
    FestivalOccurrence::factory()->for($festival)->on($on ?? now()->addMonth()->toDateString())->create();

    return $festival;
}

test('a temple shows curated festivals, poojas and reading but never unpublished targets', function () {
    $temple = Temple::factory()->create(['deity' => 'Shiva']);
    $festival = ecosystemFestival(['name' => 'Maha Shivaratri', 'deity' => 'Shiva']);
    $draftFestival = Festival::factory()->draft()->create(['deity' => 'Shiva']);
    $service = Service::factory()->create(['title' => 'Rudrabhishekam']);
    $paused = Service::factory()->paused()->create();
    $article = Article::factory()->create(['title' => 'Karthika masam practices']);
    $draftArticle = Article::factory()->draft()->create();

    $temple->update([
        'related_festival_ids' => [$festival->id, $draftFestival->id],
        'related_service_ids' => [$paused->id, $service->id],
        'related_article_ids' => [$draftArticle->id, $article->id],
    ]);

    $this->get("/en/temples/{$temple->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/temples/Show')
            ->has('related.festivals', 1)
            ->where('related.festivals.0.festival.slug', $festival->slug)
            ->where('related.festivals_suggested', false)
            ->where('independentServices', fn ($services) => collect($services)->pluck('id')->all() === [$service->id])
            ->where('related.articles', fn ($articles) => collect($articles)->pluck('id')->all() === [$article->id]));
});

test('links are read in both directions', function () {
    $temple = Temple::factory()->create(['deity' => 'Peddamma']);
    $festival = ecosystemFestival(['name' => 'Bonalu', 'deity' => 'Mahakali', 'related_temple_ids' => [$temple->id]]);

    $this->get("/en/temples/{$temple->slug}")
        ->assertInertia(fn (Assert $page) => $page->where('related.festivals.0.festival.slug', $festival->slug));

    $this->get('/en/festivals/'.now()->addMonth()->year."/{$festival->slug}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('relatedTemples.0.id', $temple->id)
            ->where('templesSuggested', false));
});

test('without curation a temple falls back to labelled suggestions for its deity', function () {
    $temple = Temple::factory()->create(['deity' => 'Sri Sampath Vinayagar (Ganesha)']);
    $festival = ecosystemFestival(['name' => 'Vinayaka Chavithi', 'deity' => 'Ganesha']);
    ecosystemFestival(['name' => 'Ugadi', 'deity' => 'Brahma']);

    $this->get("/en/temples/{$temple->slug}")
        ->assertInertia(fn (Assert $page) => $page
            ->has('related.festivals', 1)
            ->where('related.festivals.0.festival.slug', $festival->slug)
            ->where('related.festivals_suggested', true));
});

test('a temple lists verified priests serving its city only', function () {
    $city = City::factory()->create();
    $temple = Temple::factory()->for($city)->create();
    $priest = Provider::factory()->create(['type' => 'priest', 'city_id' => $city->id]);
    Provider::factory()->pending()->create(['type' => 'priest', 'city_id' => $city->id]);
    Provider::factory()->create(['type' => 'astrologer', 'city_id' => $city->id]);

    $this->get("/en/temples/{$temple->slug}")
        ->assertInertia(fn (Assert $page) => $page->has('related.priests', 1)->where('related.priests.0.id', $priest->id));
});

test('a festival offers its curated pooja and the Panchangam for its day', function () {
    $date = now()->addMonth()->toDateString();
    $city = City::factory()->create(['slug' => config('temple.default_city'), 'is_panchangam_supported' => true]);
    PanchangamDay::factory()->for($city)->on($date)->create();
    $service = Service::factory()->create(['title' => 'Lakshmi Kubera Puja']);
    $festival = ecosystemFestival(['name' => 'Varalakshmi Vratam', 'deity' => 'Lakshmi', 'related_service_ids' => [$service->id]], $date);

    $this->get('/en/festivals/'.substr($date, 0, 4)."/{$festival->slug}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('servicesCurated', true)
            ->where('relatedServices.0.id', $service->id)
            ->where('panchangamLink.href', "/en/panchangam/{$city->slug}/{$date}")
            ->where('panchangamLink.available', true));
});

test('a Panchangam day suggests poojas for its tithi and weekday and links to a muhurtham', function () {
    $city = City::factory()->create(['is_panchangam_supported' => true]);
    $date = now('Asia/Kolkata')->toDateString();
    PanchangamDay::factory()->for($city)->on($date)->create([
        'weekday' => 'Monday',
        'tithi' => ['number' => 4, 'name' => 'Chaturthi', 'paksha' => 'Shukla', 'ends_at' => $date.'T20:00:00+05:30', 'next' => 'Panchami'],
    ]);
    $homam = Service::factory()->create(['title' => 'Ganapathi Homam']);
    $abhishekam = Service::factory()->create(['title' => 'Rudrabhishekam', 'delivery_modes' => ['online']]);
    Service::factory()->paused()->create(['title' => 'Vinayaka paused puja']);
    $muhurtham = Service::factory()->create(['title' => 'Muhurtham Consultation', 'domain' => ServiceDomain::Astrology]);

    $this->get("/en/panchangam/{$city->slug}/{$date}")
        ->assertInertia(fn (Assert $page) => $page
            ->has('auspiciousFor', 2)
            ->where('auspiciousFor.0.services.0.id', $homam->id)
            ->where('auspiciousFor.1.services.0.id', $abhishekam->id)
            ->where('muhurthamServices.0.id', $muhurtham->id));
});

test('a service page links festivals, temples and articles that explain it', function () {
    $service = Service::factory()->create(['title' => 'Satyanarayana Vratham']);
    $festival = ecosystemFestival(['name' => 'Karthika Purnima', 'deity' => 'Shiva', 'related_service_ids' => [$service->id]]);
    $temple = Temple::factory()->create(['related_service_ids' => [$service->id]]);
    $article = Article::factory()->create(['related_service_ids' => [$service->id]]);
    Article::factory()->draft()->create(['related_service_ids' => [$service->id]]);

    $this->get("/en/poojas/{$service->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('crossLinks.festivals.0.festival.slug', $festival->slug)
            ->where('crossLinks.temples.0.id', $temple->id)
            ->has('crossLinks.articles', 1)
            ->where('crossLinks.articles.0.id', $article->id)
            ->where('crossLinks.suggested.articles', false));
});

test('an article links the services, temples and festivals it relates to', function () {
    $service = Service::factory()->create(['title' => 'Namakaranam']);
    $temple = Temple::factory()->create();
    $article = Article::factory()->create(['related_service_ids' => [$service->id], 'related_temple_ids' => [$temple->id]]);
    $festival = ecosystemFestival(['related_article_ids' => [$article->id]]);

    $this->get("/en/dharma/{$article->slug}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('crossLinks.services.0.id', $service->id)
            ->where('crossLinks.temples.0.id', $temple->id)
            ->where('crossLinks.festivals.0.festival.slug', $festival->slug));
});
