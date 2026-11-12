<?php

use App\Enums\PricingType;
use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Enums\VerificationStatus;
use App\Models\City;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCategory;
use Inertia\Testing\AssertableInertia as Assert;

test('the pooja catalog filters by category, mode and price and reflects filters in props', function () {
    $homams = ServiceCategory::factory()->create(['slug' => 'homams']);
    Service::factory()->create(['title' => 'Ganapathi Homam', 'service_category_id' => $homams->id, 'delivery_modes' => ['home'], 'price_minor' => 510000]);
    Service::factory()->create(['title' => 'Online Lakshmi Puja', 'delivery_modes' => ['online'], 'price_minor' => 200000]);
    Service::factory()->quoted()->create(['title' => 'Gruhapravesam', 'delivery_modes' => ['home']]);
    Service::factory()->paused()->create(['title' => 'Paused Puja']);
    Service::factory()->inDomain(ServiceDomain::Astrology)->create(['title' => 'Birth Chart']);

    $this->get('/en/poojas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('services/poojas/Index')->where('services.total', 3)->where('publishedCount', 3));

    $this->get('/en/poojas?category=homams')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 1)->where('services.data.0.title', 'Ganapathi Homam')->where('filters.category', 'homams'));

    $this->get('/en/poojas?mode=online&budget=upto-2500')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 1)->where('services.data.0.title', 'Online Lakshmi Puja'));

    $this->get('/en/poojas?budget=quote')
        ->assertInertia(fn (Assert $page) => $page->where('services.data.0.pricing_type', PricingType::Quote->value)->where('services.data.0.price_label', 'Quote after review'));

    $this->get('/en/poojas?mode=teleport&sort=random')
        ->assertInertia(fn (Assert $page) => $page->where('filters.mode', null)->where('filters.sort', 'featured')->where('services.total', 3));
});

test('catalog coverage is honest about the selected city', function () {
    $zone = City::factory()->create(['slug' => 'hyderabad']);
    $elsewhere = City::factory()->create(['slug' => 'chennai', 'is_service_zone' => false]);
    Service::factory()->create(['title' => 'Home Only', 'delivery_modes' => ['home'], 'service_city_ids' => [$zone->id]]);
    Service::factory()->create(['title' => 'Home Or Online', 'delivery_modes' => ['home', 'online'], 'service_city_ids' => [$zone->id]]);

    $this->withUnencryptedCookie('city', 'chennai')->get('/en/poojas?nearby=1&sort=price-asc')
        ->assertInertia(fn (Assert $page) => $page
            ->where('services.total', 1)
            ->where('services.data.0.title', 'Home Or Online')
            ->where('services.data.0.coverage.status', 'online')
            ->where('coverageCity.slug', $elsewhere->slug));

    $this->withUnencryptedCookie('city', 'hyderabad')->get('/en/poojas?nearby=1')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 2)->where('services.data.0.coverage.status', 'covered'));
});

test('pooja detail shows steps, policy tiers and only bookable priests', function () {
    $service = Service::factory()->create(['steps' => ['Sankalpam', 'Homam'], 'materials' => ['Ghee']]);
    $approved = Provider::factory()->create(['name' => 'Approved Priest']);
    $pending = Provider::factory()->create(['verification_status' => VerificationStatus::InReview, 'is_published' => false]);
    $service->providers()->attach([$approved->id, $pending->id]);

    $this->get("/en/poojas/{$service->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/ServiceShow')
            ->where('service.steps', ['Sankalpam', 'Homam'])
            ->where('service.accepting_requests', true)
            ->has('service.policy.tiers', 2)
            ->has('providers', 1)
            ->where('providers.0.provider.name', 'Approved Priest')
            ->missing('providers.0.provider.contact_phone'));
});

test('paused offers stay visible as unavailable while drafts and other domains are not found', function () {
    $paused = Service::factory()->paused()->create();
    $draft = Service::factory()->create(['status' => 'draft']);
    $astrology = Service::factory()->inDomain(ServiceDomain::Astrology)->create();

    $this->get("/en/poojas/{$paused->slug}")->assertInertia(fn (Assert $page) => $page->where('service.accepting_requests', false));
    $this->get("/en/poojas/{$draft->slug}")->assertNotFound();
    $this->get("/en/poojas/{$astrology->slug}")->assertNotFound();
    $this->get("/en/astrology/services/{$astrology->slug}")->assertOk();
});

test('a pooja category page lists its offers', function () {
    $category = ServiceCategory::factory()->create(['slug' => 'vratams']);
    Service::factory()->count(2)->create(['service_category_id' => $category->id]);

    $this->get('/en/poojas/category/vratams')
        ->assertInertia(fn (Assert $page) => $page->component('services/poojas/Category')->has('services', 2)->where('category.slug', 'vratams'));

    $this->get('/en/poojas/category/missing')->assertNotFound();
});

test('provider directories filter by language and hide unverified providers', function () {
    Provider::factory()->create(['type' => ProviderType::Astrologer, 'name' => 'Tamil Speaker', 'languages' => ['Tamil', 'English']]);
    Provider::factory()->create(['type' => ProviderType::Astrologer, 'name' => 'Telugu Speaker', 'languages' => ['Telugu']]);
    Provider::factory()->create(['type' => ProviderType::Astrologer, 'verification_status' => VerificationStatus::InReview]);
    Provider::factory()->create(['type' => ProviderType::Priest]);

    $this->get('/en/astrology/experts')
        ->assertInertia(fn (Assert $page) => $page->component('services/providers/Index')->where('domain', 'astrology')->where('providers.total', 2));

    $this->get('/en/astrology/experts?language=Telugu')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 1)->where('providers.data.0.provider.name', 'Telugu Speaker'));

    $this->get('/en/priests')->assertInertia(fn (Assert $page) => $page->where('domain', 'pooja')->where('providers.total', 1));
});

test('provider profiles show verification and offers, and are scoped to their type', function () {
    $astrologer = Provider::factory()->create(['type' => ProviderType::Astrologer, 'verification_scope' => 'Identity checked.']);
    $package = Service::factory()->inDomain(ServiceDomain::Astrology)->create();
    $astrologer->services()->attach($package->id, ['price_minor' => 120000]);
    $pending = Provider::factory()->create(['type' => ProviderType::Astrologer, 'verification_status' => VerificationStatus::InReview]);

    $this->get("/en/astrology/experts/{$astrologer->slug}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/providers/Show')
            ->where('provider.verification_scope', 'Identity checked.')
            ->where('offers.0.price_label', '₹1,200')
            ->missing('provider.evidence_notes'));

    $this->get("/en/priests/{$astrologer->slug}")->assertNotFound();
    $this->get("/en/astrology/experts/{$pending->slug}")->assertNotFound();
});

test('astrology and vastu landing pages render with their packages', function () {
    Service::factory()->inDomain(ServiceDomain::Astrology)->create();
    $vastu = Service::factory()->inDomain(ServiceDomain::Vastu)->create(['accepts_attachments' => true, 'delivery_modes' => ['online']]);

    $this->get('/en/astrology')->assertInertia(fn (Assert $page) => $page->component('services/astrology/Landing')->has('packages', 1));
    $this->get('/te/vastu')->assertInertia(fn (Assert $page) => $page->component('services/vastu/Landing')->where('uploadServiceId', $vastu->id));
    $this->get('/en/vastu/experts')->assertOk();
});
