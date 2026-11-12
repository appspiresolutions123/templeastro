<?php

use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Models\City;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCategory;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the pooja catalog filters by tradition and duration bucket, combined with existing filters', function () {
    Service::factory()->create(['title' => 'Short Smarta', 'tradition' => 'Smarta', 'duration_minutes' => 45, 'delivery_modes' => ['online']]);
    Service::factory()->create(['title' => 'Medium Smarta', 'tradition' => 'Smarta', 'duration_minutes' => 120, 'delivery_modes' => ['home']]);
    Service::factory()->create(['title' => 'Long Vaishnava', 'tradition' => 'Vaishnava', 'duration_minutes' => 180, 'price_minor' => 650000]);

    $this->get('/en/poojas?tradition=Smarta')
        ->assertInertia(fn (Assert $page) => $page
            ->where('services.total', 2)
            ->where('filters.tradition', 'Smarta')
            ->where('facets.traditions', ['Smarta', 'Vaishnava']));

    $this->get('/en/poojas?duration=under-1h')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 1)->where('services.data.0.title', 'Short Smarta'));

    $this->get('/en/poojas?duration=1-2h&tradition=Smarta&mode=home')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 1)->where('services.data.0.title', 'Medium Smarta'));

    $this->get('/en/poojas?duration=over-2h&budget=5000-plus')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 1)->where('services.data.0.title', 'Long Vaishnava'));

    $this->get('/en/poojas?tradition=Atlantean&duration=forever&city=nowhere')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.tradition', null)
            ->where('filters.duration', null)
            ->where('filters.city', null)
            ->where('services.total', 3));
});

test('the pooja city filter defaults to the selected-city cookie and can be overridden in the url', function () {
    $hyderabad = City::factory()->create(['slug' => 'hyderabad']);
    $vijayawada = City::factory()->create(['slug' => 'vijayawada']);
    City::factory()->informationalOnly()->create(['slug' => 'chennai']);
    Service::factory()->create(['title' => 'Home In Hyderabad', 'delivery_modes' => ['home'], 'service_city_ids' => [$hyderabad->id]]);
    Service::factory()->create(['title' => 'Home In Vijayawada', 'delivery_modes' => ['home'], 'service_city_ids' => [$vijayawada->id]]);
    Service::factory()->create(['title' => 'Online Anywhere', 'delivery_modes' => ['online']]);

    $this->withUnencryptedCookie('city', 'hyderabad')->get('/en/poojas?sort=price-asc')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.city', 'hyderabad')
            ->where('defaultCity', 'hyderabad')
            ->where('services.total', 2)
            ->where('services.data', fn ($data) => collect($data)->pluck('title')->sort()->values()->all() === ['Home In Hyderabad', 'Online Anywhere']));

    $this->withUnencryptedCookie('city', 'hyderabad')->get('/en/poojas?city=vijayawada')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.city', 'vijayawada')
            ->where('coverageCity.slug', 'vijayawada')
            ->where('services.total', 2)
            ->where('services.data', fn ($data) => collect($data)->pluck('title')->contains('Home In Vijayawada')));

    $this->withUnencryptedCookie('city', 'hyderabad')->get('/en/poojas?city=chennai')
        ->assertInertia(fn (Assert $page) => $page
            ->where('coverageCity.is_service_zone', false)
            ->where('services.total', 1)
            ->where('services.data.0.title', 'Online Anywhere')
            ->where('services.data.0.coverage.status', 'online'));

    $this->withUnencryptedCookie('city', 'hyderabad')->get('/en/poojas?city=all')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.city', 'all')
            ->where('coverageCity.slug', 'hyderabad')
            ->where('services.total', 3));
});

test('the pooja empty state tells "not available in this city" apart from "no match"', function () {
    $hyderabad = City::factory()->create(['slug' => 'hyderabad']);
    City::factory()->informationalOnly()->create(['slug' => 'chennai']);
    Service::factory()->create(['title' => 'Home Only', 'tradition' => 'Smarta', 'delivery_modes' => ['home'], 'service_city_ids' => [$hyderabad->id]]);

    $this->get('/en/poojas?city=chennai&tradition=Smarta')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 0)->where('matchesElsewhere', 1));

    $this->get('/en/poojas?city=hyderabad&duration=under-1h')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 0)->where('matchesElsewhere', 0));

    $this->get('/en/poojas?city=hyderabad')
        ->assertInertia(fn (Assert $page) => $page->where('services.total', 1)->where('matchesElsewhere', null));
});

test('a pooja filter change resets pagination because page links keep only the filter query', function () {
    Service::factory()->count(13)->create(['tradition' => 'Smarta']);

    $this->get('/en/poojas?tradition=Smarta&page=2')
        ->assertInertia(fn (Assert $page) => $page
            ->has('services.data', 1)
            ->where('services.links.1.url', fn (string $url) => str_contains($url, 'tradition=Smarta') && str_contains($url, 'page=1')));
});

test('the pooja category page applies the catalog filters within its category', function () {
    $category = ServiceCategory::factory()->create(['slug' => 'vratams']);
    Service::factory()->create(['title' => 'Short Vratam', 'service_category_id' => $category->id, 'duration_minutes' => 50, 'tradition' => 'Smarta']);
    Service::factory()->create(['title' => 'Long Vratam', 'service_category_id' => $category->id, 'duration_minutes' => 150, 'tradition' => 'Vaishnava']);
    Service::factory()->create(['title' => 'Other Category Short', 'duration_minutes' => 30]);

    $this->get('/en/poojas/category/vratams?duration=under-1h')
        ->assertInertia(fn (Assert $page) => $page
            ->component('services/poojas/Category')
            ->has('services', 1)
            ->where('services.0.title', 'Short Vratam')
            ->where('filters.category', 'vratams')
            ->where('categoryCount', 2));

    $this->get('/en/poojas/category/vratams?tradition=Vaishnava&duration=bogus')
        ->assertInertia(fn (Assert $page) => $page->has('services', 1)->where('services.0.title', 'Long Vratam')->where('filters.duration', null));
});

test('astrologers filter by fixed session price range and video or phone mode', function () {
    $budget = Provider::factory()->ofType(ProviderType::Astrologer)->create(['name' => 'Budget Phone', 'delivery_modes' => ['phone']]);
    $premium = Provider::factory()->ofType(ProviderType::Astrologer)->create(['name' => 'Premium Video', 'delivery_modes' => ['online']]);
    $quoteOnly = Provider::factory()->ofType(ProviderType::Astrologer)->create(['name' => 'Quote Only', 'delivery_modes' => ['online', 'phone']]);

    $session = Service::factory()->inDomain(ServiceDomain::Astrology)->create(['price_minor' => 150000]);
    $quoted = Service::factory()->inDomain(ServiceDomain::Astrology)->quoted()->create();
    $budget->services()->attach($session->id, ['price_minor' => 90000]);
    $premium->services()->attach($session->id, ['price_minor' => 250000]);
    $quoteOnly->services()->attach($quoted->id);

    $this->get('/en/astrology/experts')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 3)->where('facets.prices', ['upto-1000', '1000-2000', '2000-plus']));

    $this->get('/en/astrology/experts?price=upto-1000')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 1)->where('providers.data.0.provider.name', 'Budget Phone')->where('filters.price', 'upto-1000'));

    $this->get('/en/astrology/experts?price=2000-plus&mode=online')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 1)->where('providers.data.0.provider.name', 'Premium Video'));

    $this->get('/en/astrology/experts?mode=phone')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 2));

    $this->get('/en/astrology/experts?price=free&mode=on_site')
        ->assertInertia(fn (Assert $page) => $page->where('filters.price', null)->where('filters.mode', null)->where('providers.total', 3));
});

test('an astrologer price uses the published offer price when they have no own price', function () {
    $astrologer = Provider::factory()->ofType(ProviderType::Astrologer)->create();
    $astrologer->services()->attach(Service::factory()->inDomain(ServiceDomain::Astrology)->create(['price_minor' => 150000])->id);
    $draft = Service::factory()->inDomain(ServiceDomain::Astrology)->create(['price_minor' => 50000, 'status' => 'draft']);
    $astrologer->services()->attach($draft->id);

    $this->get('/en/astrology/experts?price=1000-2000')->assertInertia(fn (Assert $page) => $page->where('providers.total', 1));
    $this->get('/en/astrology/experts?price=upto-1000')->assertInertia(fn (Assert $page) => $page->where('providers.total', 0));
});

test('vastu experts filter by package and online or on-site mode', function () {
    $planReview = Service::factory()->inDomain(ServiceDomain::Vastu)->create(['slug' => 'plan-review', 'delivery_modes' => ['online']]);
    $siteVisit = Service::factory()->inDomain(ServiceDomain::Vastu)->quoted()->create(['slug' => 'site-visit', 'delivery_modes' => ['on_site']]);
    $online = Provider::factory()->ofType(ProviderType::VastuExpert)->create(['name' => 'Online Reviewer', 'delivery_modes' => ['online']]);
    $both = Provider::factory()->ofType(ProviderType::VastuExpert)->create(['name' => 'Site Visitor', 'delivery_modes' => ['online', 'on_site']]);
    $online->services()->attach($planReview->id);
    $both->services()->attach([$planReview->id, $siteVisit->id]);

    $this->get('/en/vastu/experts')
        ->assertInertia(fn (Assert $page) => $page
            ->where('providers.total', 2)
            ->where('facets.services', fn ($services) => collect($services)->pluck('slug')->sort()->values()->all() === ['plan-review', 'site-visit']));

    $this->get('/en/vastu/experts?service=site-visit')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 1)->where('providers.data.0.provider.name', 'Site Visitor'));

    $this->get('/en/vastu/experts?service=plan-review&mode=on_site')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 1)->where('providers.data.0.provider.name', 'Site Visitor'));

    $this->get('/en/vastu/experts?service=ganapathi-homam&mode=phone')
        ->assertInertia(fn (Assert $page) => $page->where('filters.service', null)->where('filters.mode', null)->where('providers.total', 2));
});

test('priests filter by language, pooja performed, city and tradition', function () {
    $hyderabad = City::factory()->create(['slug' => 'hyderabad']);
    $warangal = City::factory()->create(['slug' => 'warangal']);
    $homam = Service::factory()->create(['slug' => 'ganapathi-homam']);
    $vratam = Service::factory()->create(['slug' => 'satyanarayana-vratam']);

    $smarta = Provider::factory()->create(['name' => 'Smarta Telugu', 'traditions' => ['Smarta'], 'languages' => ['Telugu'], 'city_id' => $hyderabad->id]);
    $madhva = Provider::factory()->create(['name' => 'Madhva Kannada', 'traditions' => ['Madhva'], 'languages' => ['Kannada'], 'city_id' => $warangal->id]);
    $smarta->services()->attach($homam->id);
    $madhva->services()->attach([$homam->id, $vratam->id]);

    $this->get('/en/priests')
        ->assertInertia(fn (Assert $page) => $page
            ->where('providers.total', 2)
            ->where('facets.traditions', ['Madhva', 'Smarta'])
            ->has('facets.services', 2));

    $this->get('/en/priests?tradition=Smarta')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 1)->where('providers.data.0.provider.name', 'Smarta Telugu'));

    $this->get('/en/priests?service=satyanarayana-vratam')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 1)->where('providers.data.0.provider.name', 'Madhva Kannada'));

    $this->get('/en/priests?service=ganapathi-homam&city=hyderabad&language=Telugu')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 1)->where('providers.data.0.provider.name', 'Smarta Telugu'));

    $this->get('/en/priests?service=ganapathi-homam&tradition=Madhva&city=hyderabad')
        ->assertInertia(fn (Assert $page) => $page->where('providers.total', 0));

    $this->get('/en/priests?tradition=Unknown&service=missing&city=atlantis&language=Klingon')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['q' => '', 'language' => null, 'specialization' => null, 'tradition' => null, 'service' => null, 'price' => null, 'city' => null, 'mode' => null, 'rating' => null, 'sort' => 'experience'])
            ->where('providers.total', 2));
});
