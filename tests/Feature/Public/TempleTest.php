<?php

use App\Models\City;
use App\Models\CorrectionRequest;
use App\Models\Service;
use App\Models\Temple;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the directory filters by deity, city and alias through the query string', function () {
    $hyderabad = City::factory()->create(['slug' => 'hyderabad', 'name' => 'Hyderabad', 'state_slug' => 'telangana']);
    $tirupati = City::factory()->create(['slug' => 'tirupati', 'name' => 'Tirupati', 'state' => 'Andhra Pradesh', 'state_slug' => 'andhra-pradesh']);
    Temple::factory()->for($hyderabad)->create(['name' => 'Chilkur Balaji Temple', 'deity' => 'Venkateswara', 'aliases' => ['Visa Balaji']]);
    Temple::factory()->for($tirupati)->create(['name' => 'Sri Kapileswara Swamy Temple', 'deity' => 'Shiva']);
    Temple::factory()->for($hyderabad)->draft()->create(['name' => 'Unreviewed Balaji listing', 'deity' => 'Venkateswara']);

    $this->get('/en/temples')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/temples/Index')
        ->where('temples.total', 2)
        ->where('seo.noindex', false));

    $this->get('/en/temples?deity=Shiva')->assertInertia(fn (Assert $page) => $page
        ->where('temples.total', 1)
        ->where('temples.data.0.name', 'Sri Kapileswara Swamy Temple')
        ->where('seo.noindex', true));

    $this->get('/en/temples?q=visa+balaji&state=telangana')->assertInertia(fn (Assert $page) => $page->where('temples.total', 1));
    $this->get('/en/temples?city=tirupati&deity=Venkateswara')->assertInertia(fn (Assert $page) => $page->where('temples.total', 0)->where('coverage.selected_city_has_records', true));
});

test('a city without records is reported as a coverage gap, not a non-match', function () {
    City::factory()->create(['slug' => 'srisailam']);
    Temple::factory()->create();

    $this->get('/en/temples?city=srisailam')
        ->assertInertia(fn (Assert $page) => $page->where('temples.total', 0)->where('coverage.selected_city_has_records', false));
});

test('the temple detail is informational, discloses freshness and labels independent services', function () {
    $city = City::factory()->create(['is_service_zone' => true]);
    $temple = Temple::factory()->for($city)->stale()->create(['deity' => 'Ganesha', 'official_url' => 'https://example.org', 'opening_notes' => null]);
    $service = Service::factory()->create(['title' => 'Ganapathi Homam', 'service_city_ids' => [$city->id], 'delivery_modes' => ['home']]);

    $this->get("/en/temples/{$temple->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/temples/Show')
            ->where('temple.relationship', 'informational')
            ->where('temple.is_stale', true)
            ->where('temple.opening_notes', null)
            ->where('temple.official_url_verified', false)
            ->where('temple.map_url', fn (string $url) => str_starts_with($url, 'https://www.google.com/maps/search/?api=1&query=17.4'))
            ->where('independentServices.0.id', $service->id)
            ->where('seo.json_ld', fn ($items) => str_contains($items[0], '"@type":"PlaceOfWorship"')));
});

test('hidden fields are withheld from the public projection', function () {
    $temple = Temple::factory()->create(['contact_phone' => '+91 40 0000 0000', 'hidden_fields' => ['contact_phone']]);

    $this->get("/en/temples/{$temple->slug}")->assertInertia(fn (Assert $page) => $page->where('temple.contact_phone', null));
});

test('draft temples are not found', function () {
    $temple = Temple::factory()->draft()->create();

    $this->get("/en/temples/{$temple->slug}")->assertNotFound();
    $this->get("/en/temples/{$temple->slug}/suggest-correction")->assertNotFound();
});

test('the curated city landing lists reviewed temples and nearby cities', function () {
    $city = City::factory()->create(['slug' => 'warangal', 'state_slug' => 'telangana']);
    $other = City::factory()->create(['state_slug' => 'telangana']);
    Temple::factory()->for($city)->count(2)->create();
    Temple::factory()->for($other)->create();

    $this->get('/en/temples/location/telangana/warangal')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/temples/Location')->has('temples', 2)->has('nearby', 1));

    $this->get('/en/temples/location/karnataka/warangal')->assertNotFound();
});

test('a correction suggestion is queued with a reference and never edits the live record', function () {
    $temple = Temple::factory()->create(['opening_notes' => null]);

    $this->post("/en/temples/{$temple->slug}/suggest-correction", [
        'field' => 'opening_notes',
        'proposed_text' => 'Open 6 AM to 12 PM and 4 PM to 8 PM.',
        'source_url' => 'https://example.org/notice',
        'contact_permission' => true,
        'contact_email' => 'visitor@example.com',
    ])->assertRedirect("/en/temples/{$temple->slug}/suggest-correction")->assertSessionHas('correction_reference');

    $correction = CorrectionRequest::sole();

    expect($correction->reference)->toStartWith('CR-')
        ->and($correction->subject->is($temple))->toBeTrue()
        ->and($correction->status)->toBe('submitted')
        ->and($correction->contact_email)->toBe('visitor@example.com')
        ->and($temple->fresh()->opening_notes)->toBeNull();
});

test('correction suggestions are validated and duplicates are not re-queued', function () {
    $temple = Temple::factory()->create();

    $this->post("/en/temples/{$temple->slug}/suggest-correction", ['field' => 'bookings', 'proposed_text' => 'x', 'contact_permission' => true])
        ->assertSessionHasErrors(['field', 'proposed_text', 'contact_email']);

    $payload = ['field' => 'deity', 'proposed_text' => 'The presiding deity is Lord Shiva.', 'contact_permission' => false];
    $this->post("/en/temples/{$temple->slug}/suggest-correction", $payload);
    $this->post("/en/temples/{$temple->slug}/suggest-correction", $payload);

    expect(CorrectionRequest::count())->toBe(1);
});
