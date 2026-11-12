<?php

use App\Models\City;
use App\Models\ContentPlacement;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Models\PilgrimagePackage;
use App\Models\Review;
use App\Models\Service;
use App\Models\Temple;
use App\Models\User;
use App\Services\Content\HomepageSections;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the home page renders its modules with today’s panchangam for the selected city', function () {
    $city = City::factory()->create(['slug' => 'hyderabad', 'is_panchangam_supported' => true]);
    PanchangamDay::factory()->for($city)->create(['date' => now('Asia/Kolkata')->toDateString()]);
    FestivalOccurrence::factory()->count(5)->sequence(fn ($sequence) => ['starts_on' => now()->addDays($sequence->index + 1)->toDateString()])->create();

    $this->withUnencryptedCookie('city', 'hyderabad')
        ->get('/en')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/Home')
            ->where('panchangam.status', 'available')
            ->where('panchangam.city.slug', 'hyderabad')
            ->has('panchangam.day.tithi')
            ->has('festivals', 4)
            ->where('seo.canonical', url('/en'))
            ->has('seo.alternates', 3));
});

test('the home page explains why daily data is unavailable instead of inventing it', function () {
    City::factory()->create(['slug' => 'hyderabad', 'is_panchangam_supported' => true]);
    City::factory()->create(['slug' => 'bengaluru', 'is_panchangam_supported' => false]);

    $this->withUnencryptedCookie('city', 'hyderabad')->get('/en')
        ->assertInertia(fn (Assert $page) => $page->where('panchangam.status', 'unavailable')->where('panchangam.reason', 'no_record')->where('panchangam.day', null));

    $this->withUnencryptedCookie('city', 'bengaluru')->get('/en')
        ->assertInertia(fn (Assert $page) => $page->where('panchangam.reason', 'unsupported_city'));
});

test('featured placements never surface paused services or draft temples', function () {
    $published = Service::factory()->create(['is_featured' => true]);
    $paused = Service::factory()->paused()->create(['is_featured' => true]);
    $draftTemple = Temple::factory()->draft()->create();
    $temple = Temple::factory()->create();

    ContentPlacement::create(['section' => 'home.featured_services', 'items' => [$paused->id, $published->id]]);
    ContentPlacement::create(['section' => 'home.featured_temples', 'items' => [$draftTemple->id, $temple->id]]);

    $this->get('/en')
        ->assertInertia(fn (Assert $page) => $page
            ->has('services', 1)
            ->where('services.0.id', $published->id)
            ->has('temples', 1)
            ->where('temples.0.id', $temple->id));
});

test('hero copy comes from the live placement and its approved translation', function () {
    ContentPlacement::create([
        'section' => 'home.hero',
        'title' => 'Editorial hero',
        'translations' => ['te' => ['title' => 'తెలుగు హీరో', 'approved' => true]],
    ]);

    $this->get('/en')->assertInertia(fn (Assert $page) => $page->where('hero.title', 'Editorial hero'));
    $this->get('/te')->assertInertia(fn (Assert $page) => $page->where('hero.title', 'తెలుగు హీరో'));
});

test('the home page lists every managed section with its background video and poster', function () {
    HomepageSections::ensure();

    $this->get('/en')->assertInertia(function (Assert $page) {
        $sections = collect($page->toArray()['props']['sections'])->keyBy('key');

        expect($sections->keys()->all())->toBe(array_keys(HomepageSections::definitions()))
            ->and($sections->only(['pilgrimage', 'moments', 'reviews', 'family', 'partners'])->pluck('visible')->all())->toBe([true, true, true, true, true])
            ->and($sections['hero']['video'])->toEndWith('/videos/hero.mp4')
            ->and($sections['hero']['poster'])->toEndWith('/videos/hero.webp')
            ->and($sections['partners']['video'])->toEndWith('/videos/torch-aarti.mp4')
            ->and($sections['vastu']['video'])->toBeNull()
            ->and($sections['vastu']['poster'])->toBeNull();
    });
});

test('only published packages from verified operators are featured on the home page', function () {
    $published = PilgrimagePackage::factory()->create();
    PilgrimagePackage::factory()->draft()->create();
    $unverified = PilgrimagePackage::factory()->create();
    $unverified->operator->operatorProfile->update(['verified_at' => null]);

    $this->get('/en')->assertInertia(fn (Assert $page) => $page
        ->has('pilgrimagePackages', 1)
        ->where('pilgrimagePackages.0.id', $published->id));
});

test('a hidden pilgrimage section sends no packages', function () {
    HomepageSections::ensure();
    PilgrimagePackage::factory()->create();
    ContentPlacement::query()->where('section', 'home.pilgrimage')->update(['is_visible' => false]);

    $this->get('/en')->assertInertia(fn (Assert $page) => $page->has('pilgrimagePackages', 0));
});

test('devotee reviews stay hidden until three are approved and never expose full names', function () {
    $user = User::factory()->create(['name' => 'Lakshmi Devi Rao', 'email' => 'lakshmi@example.test']);
    Review::factory()->approved()->count(2)->create();
    Review::factory()->create();

    $this->get('/en')->assertInertia(fn (Assert $page) => $page->has('reviews', 0));

    Review::factory()->approved()->create(['user_id' => $user->id, 'provider_reply' => 'Thank you for having us.']);

    $this->get('/en')->assertInertia(function (Assert $page) {
        $reviews = collect($page->toArray()['props']['reviews']);
        $mine = $reviews->firstWhere('provider_reply', 'Thank you for having us.');

        expect($reviews)->toHaveCount(3)
            ->and($mine['author'])->toBe('Lakshmi R.')
            ->and($mine['verified'])->toBeTrue()
            ->and(json_encode($reviews))->not->toContain('lakshmi@example.test')
            ->not->toContain('Lakshmi Devi Rao');
    });

    $this->get('/en')->assertDontSee('"@type":"Review"', false)->assertDontSee('AggregateRating', false);
});
