<?php

use App\Enums\ServiceDomain;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\City;
use App\Models\PartnerSubmission;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedJourneyWorld();
});

test('a pandit proposes a service, a price and a profile edit; admin approves two and rejects one with a note', function () {
    $panditUser = demoUser('pandit');
    $pandit = $panditUser->provider;
    $admin = demoUser('admin');
    $hyderabad = City::query()->where('slug', 'hyderabad')->firstOrFail();
    $homam = Service::query()->where('slug', 'ganapathi-homam')->firstOrFail();
    $category = ServiceCategory::query()->where('domain', ServiceDomain::Pooja)->where('slug', 'vratams')->firstOrFail();
    $teluguBefore = $pandit->translations['te'];

    // 1. The pandit proposes a new service, a personal price and a Telugu-only headline change.
    $this->actingAs($panditUser)->get('/partner/services/create')->assertOk();
    $this->post('/partner/services', [
        'title' => 'Varalakshmi Vratham at home',
        'service_category_id' => $category->id,
        'summary' => 'Complete Varalakshmi vratham with katha, performed at your home.',
        'description' => 'The purohit sets up the kalasam and guides the family through the vratham and katha.',
        'steps' => ['Kalasa sthapana', 'Vratham and katha', 'Mangala aarti'],
        'preparation' => ['Keep flowers and fruits ready'],
        'inclusions' => ['Purohit dakshina'],
        'exclusions' => ['Flowers'],
        'materials' => [],
        'deliverables' => [],
        'limitations' => null,
        'delivery_modes' => ['home'],
        'languages' => [],
        'tradition' => 'Smarta',
        'duration_minutes' => 120,
        'lead_time_hours' => 48,
        'pricing_type' => 'fixed',
        'price_rupees' => '3116',
        'price_note' => null,
        'service_city_ids' => [$hyderabad->id],
        'image_path' => null,
        'te_title' => 'ఇంటి వద్ద వరలక్ష్మీ వ్రతం',
        'te_summary' => 'కథతో సహా పూర్తి వరలక్ష్మీ వ్రతం, మీ ఇంటి వద్ద.',
        'te_description' => '',
    ])->assertSessionHasNoErrors();

    $this->get('/partner/prices')->assertOk();
    $this->post("/partner/prices/{$homam->id}", ['price_rupees' => '5500'])->assertSessionHasNoErrors();

    $form = pageProps($this->get('/partner/profile'))['profile'];
    $this->post('/partner/profile', [
        ...collect($form)->except('te')->all(),
        'te_name' => $form['te']['name'],
        'te_headline' => 'హోమాలు మరియు వ్రతాలకు అనుభవజ్ఞులైన పురోహితులు',
        'te_bio' => $form['te']['bio'],
    ])->assertSessionHasNoErrors();

    $pending = fn (string $type) => PartnerSubmission::query()->pending()->where('provider_id', $pandit->id)->where('subject_type', $type)->latest('id')->firstOrFail();
    $serviceChange = $pending(PartnerSubmission::SUBJECT_SERVICE);
    $priceChange = $pending(PartnerSubmission::SUBJECT_PRICE);
    $profileChange = $pending(PartnerSubmission::SUBJECT_PROFILE);

    // Nothing is public yet.
    $this->get('/en/poojas/varalakshmi-vratham-at-home')->assertNotFound();
    expect($pandit->fresh()->translations['te']['headline'])->toBe($teluguBefore['headline']);

    // 2. The admin reviews each diff.
    $this->actingAs($admin)->get('/admin/partner-changes')->assertOk()->assertSee('Varalakshmi Vratham at home');
    $this->get("/admin/partner-changes/{$profileChange->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.decide', true)
            ->where('diff', fn ($rows) => collect($rows)->contains(fn ($row) => $row['field'] === 'translations.te.headline' && $row['changed'] === true)
                && collect($rows)->doesntContain(fn ($row) => $row['field'] === 'translations.te.name' && $row['changed'] === true)));
    $this->get("/admin/partner-changes/{$priceChange->id}")
        ->assertInertia(fn (Assert $page) => $page->where('diff', fn ($rows) => collect($rows)->contains(fn ($row) => $row['changed'] && str_contains((string) $row['after'], '5,500'))));
    $this->get("/admin/partner-changes/{$serviceChange->id}")->assertInertia(fn (Assert $page) => $page->where('change.is_new', true));

    // 3. Approve the price and the service; reject the profile with a note.
    $this->post("/admin/partner-changes/{$priceChange->id}/approve", ['note' => 'Matches the regional rate.'])->assertSessionHasNoErrors();
    $this->post("/admin/partner-changes/{$serviceChange->id}/approve")->assertSessionHasNoErrors();
    $this->post("/admin/partner-changes/{$profileChange->id}/reject", ['note' => 'Please keep the Telugu headline aligned with the English one.'])->assertSessionHasNoErrors();

    expect(AuditEvent::query()->where('action', 'partner.submission_approved')->count())->toBe(2)
        ->and(AuditEvent::query()->where('action', 'partner.submission_rejected')->count())->toBe(1);

    // 4. The pandit sees each outcome, with the reviewer's note, in Requests.
    $requests = collect(pageProps($this->actingAs($panditUser)->get('/partner/requests'))['requests'])->keyBy('id');
    expect($requests[$serviceChange->id]['status'])->toBe('approved')
        ->and($requests[$priceChange->id]['status'])->toBe('approved')
        ->and($requests[$profileChange->id]['status'])->toBe('rejected')
        ->and($requests[$profileChange->id]['review_note'])->toBe('Please keep the Telugu headline aligned with the English one.');
    $this->get('/partner/profile')->assertInertia(fn (Assert $page) => $page->where('rejected.id', $profileChange->id)->where('pending', null));

    // The rejected profile left every Telugu field as it was.
    expect($pandit->fresh()->translations['te'])->toBe($teluguBefore);

    // 5. The new service is live, in Telugu too, and bookable from the public pages. Left without
    //    languages of its own, it is offered in the pandit's languages.
    $service = Service::query()->where('slug', 'varalakshmi-vratham-at-home')->firstOrFail();
    expect($service->languages)->toBe($pandit->fresh()->languages);
    auth()->logout();
    $this->get('/en/poojas/varalakshmi-vratham-at-home')->assertOk();
    $this->get('/te/poojas/varalakshmi-vratham-at-home')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('service.title', 'ఇంటి వద్ద వరలక్ష్మీ వ్రతం')->where('service.accepting_requests', true));
    $this->get("/en/priests/{$pandit->slug}")
        ->assertInertia(fn (Assert $page) => $page->where('offers', fn ($offers) => collect($offers)->contains(fn ($offer) => $offer['id'] === $service->id)
            && str_contains((string) collect($offers)->firstWhere('id', $homam->id)['price_label'], '5,500')));

    $devotee = demoUser('devotee');
    $this->actingAs($devotee)->get("/en/book/{$service->id}/details?provider={$pandit->id}")->assertOk();
    $this->post("/en/book/{$service->id}/details", [
        'mode' => 'home',
        'contact_name' => 'Ananya Sharma',
        'contact_phone' => '+91 98480 12345',
        'language' => 'Telugu',
        'city_id' => $hyderabad->id,
        'postcode' => '500081',
        'address' => 'Plot 9, Jubilee Enclave, Hitech City',
        'participants' => [['name' => 'Ananya Sharma', 'relation' => 'Self', 'gotra' => null, 'gotra_unknown' => true]],
    ])->assertSessionHasNoErrors();
    $this->post("/en/book/{$service->id}/schedule", [
        'preferred_date' => Carbon::now('Asia/Kolkata')->addDays(5)->toDateString(),
        'preferred_window' => 'morning',
        'requested_provider_id' => $pandit->id,
    ])->assertSessionHasNoErrors();
    $key = pageProps($this->get("/en/book/{$service->id}/review"))['submissionKey'];
    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true, 'participant_permission' => true])
        ->assertSessionHasNoErrors();
    expect(Booking::query()->where('service_id', $service->id)->where('requested_provider_id', $pandit->id)->exists())->toBeTrue();

    // 6. A Telugu-only headline change sent again and approved keeps the other Telugu fields.
    $form = pageProps($this->actingAs($panditUser)->get('/partner/profile'))['profile'];
    $this->post('/partner/profile', [
        ...collect($form)->except('te')->all(),
        'te_name' => $form['te']['name'],
        'te_headline' => 'హోమాలు, వ్రతాలు మరియు సంస్కారాలకు స్మార్త పురోహితులు',
        'te_bio' => $form['te']['bio'],
    ])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post('/admin/partner-changes/'.$pending(PartnerSubmission::SUBJECT_PROFILE)->id.'/approve')->assertSessionHasNoErrors();

    $telugu = $pandit->fresh()->translations['te'];
    expect($telugu['headline'])->toBe('హోమాలు, వ్రతాలు మరియు సంస్కారాలకు స్మార్త పురోహితులు')
        ->and($telugu['name'])->toBe($teluguBefore['name'])
        ->and($telugu['bio'])->toBe($teluguBefore['bio'])
        ->and($pandit->fresh()->headline)->toBe($form['headline']);
});

test('a service that lists no languages can be requested without choosing one', function () {
    $service = Service::query()->where('slug', 'ganapathi-homam')->firstOrFail();
    $service->forceFill(['languages' => []])->save();
    $hyderabad = City::query()->where('slug', 'hyderabad')->firstOrFail();

    $this->actingAs(demoUser('devotee'))->get("/en/book/{$service->id}/details")
        ->assertInertia(fn (Assert $page) => $page->where('service.languages', []));

    $this->post("/en/book/{$service->id}/details", [
        'mode' => 'home',
        'contact_name' => 'Ananya Sharma',
        'contact_phone' => '+91 98480 12345',
        'city_id' => $hyderabad->id,
        'postcode' => '500081',
        'address' => 'Plot 9, Jubilee Enclave, Hitech City',
        'participants' => [['name' => 'Ananya Sharma', 'relation' => 'Self', 'gotra' => null, 'gotra_unknown' => true]],
    ])->assertSessionHasNoErrors()->assertRedirect("/en/book/{$service->id}/schedule");
});
