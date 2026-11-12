<?php

use App\Enums\ServiceDomain;
use App\Models\City;
use App\Models\PanchangamDay;
use App\Models\Service;
use App\Models\Temple;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the header shows today\'s published tithi for the selected city', function () {
    $city = City::factory()->create(['slug' => 'hyderabad', 'name' => 'Hyderabad', 'timezone' => 'Asia/Kolkata', 'is_panchangam_supported' => true]);
    PanchangamDay::factory()->for($city)->on(now('Asia/Kolkata')->toDateString())->create();

    $this->get('/en/about')
        ->assertInertia(fn (Assert $page) => $page
            ->where('today.city_slug', 'hyderabad')
            ->where('today.tithi', 'Tritiya')
            ->where('today.paksha', 'Krishna'));
});

test('the header has no tithi when today\'s Panchangam is not published', function () {
    $city = City::factory()->create(['slug' => 'hyderabad', 'timezone' => 'Asia/Kolkata', 'is_panchangam_supported' => true]);
    PanchangamDay::factory()->for($city)->on(now('Asia/Kolkata')->toDateString())->create(['status' => 'draft']);

    $this->get('/en/about')->assertInertia(fn (Assert $page) => $page->where('today', null));
});

test('the header menus list only published temples and live services', function () {
    $live = Service::factory()->create(['domain' => ServiceDomain::Astrology, 'title' => 'Live consultation']);
    Service::factory()->create(['domain' => ServiceDomain::Astrology, 'title' => 'Hidden consultation', 'status' => 'paused']);
    $temple = Temple::factory()->create(['name' => 'Open temple']);
    Temple::factory()->draft()->create(['name' => 'Draft temple']);

    $this->get('/en/about')->assertInertia(fn (Assert $page) => $page
        ->where('navigation.astrologyServices', [['label' => 'Live consultation', 'slug' => $live->slug]])
        ->where('navigation.temples', [['label' => 'Open temple', 'slug' => $temple->slug]]));
});
