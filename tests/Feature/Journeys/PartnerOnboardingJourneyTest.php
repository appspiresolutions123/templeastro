<?php

use App\Enums\ServiceDomain;
use App\Enums\VerificationStatus;
use App\Models\City;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Models\ServiceCategory;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedJourneyWorld();
});

test('admin adds a Vastu expert with a login who completes the profile and appears in the public directory after verification', function () {
    $admin = demoUser('admin');
    $superAdmin = demoUser('superadmin');
    $hyderabad = City::query()->where('slug', 'hyderabad')->firstOrFail();
    $category = ServiceCategory::query()->where('domain', ServiceDomain::Vastu)->where('slug', 'residential')->firstOrFail();

    // 1. Admin uses "Add partner" to create the Vastu expert with a portal login.
    $this->actingAs($admin)->get('/admin/providers')->assertOk();
    $response = $this->post('/admin/partners', [
        'type' => 'vastu_expert',
        'name' => 'Bhargavi Vastu Consultancy',
        'city_id' => $hyderabad->id,
        'create_login' => true,
        'login_name' => 'Bhargavi Rao',
        'login_email' => 'bhargavi@vastu.example',
    ]);
    $provider = Provider::query()->where('name', 'Bhargavi Vastu Consultancy')->firstOrFail();
    $response->assertRedirect("/admin/providers/{$provider->id}")->assertInertiaFlash('partnerCredentials.email', 'bhargavi@vastu.example');
    $password = session('inertia.flash_data.partnerCredentials.password');

    // Assignment notices will reach the login email until operations records another contact address.
    expect($provider->contact_email)->toBe('bhargavi@vastu.example');

    // The temporary password is shown once and only its hash is stored.
    $this->get("/admin/providers/{$provider->id}")->assertOk();
    $this->get("/admin/providers/{$provider->id}")->assertInertia(fn (Assert $page) => $page->missing('flash.partnerCredentials'));
    expect($provider->user->password)->not->toBe($password)
        ->and(Hash::check($password, $provider->user->password))->toBeTrue();

    // 2. The partner signs in at /admin/login with the temporary password, must choose their own
    //    password first, then lands on /partner.
    auth()->logout();
    $this->post('/admin/login', ['email' => 'bhargavi@vastu.example', 'password' => $password])->assertRedirect('/password/change');
    $this->get('/partner')->assertRedirect('/password/change');
    $this->get('/password/change')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/ChangePassword'));
    $this->put('/password/change', ['password' => 'Bhargavi-own-2026', 'password_confirmation' => 'Bhargavi-own-2026'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/partner');
    $partner = $provider->user->refresh();
    expect($partner->must_change_password)->toBeFalse();
    $this->get('/partner')->assertOk()->assertInertia(fn (Assert $page) => $page->where('partner.provider_id', $provider->id));

    // 3. The partner completes the profile and proposes a first service.
    $this->get('/partner/profile')->assertOk();
    $this->post('/partner/profile', [
        'name' => 'Bhargavi Vastu Consultancy',
        'headline' => 'Practical Vastu reviews for apartments and independent homes',
        'bio' => 'Bhargavi has reviewed over 400 homes across Hyderabad with simple, non-structural suggestions.',
        'languages' => ['Telugu', 'English'],
        'specializations' => ['Apartments', 'Independent houses'],
        'traditions' => [],
        'experience_years' => 12,
        'service_city_ids' => [$hyderabad->id],
        'delivery_modes' => ['online'],
        'photo_path' => null,
        'te_name' => 'భార్గవి వాస్తు కన్సల్టెన్సీ',
        'te_headline' => 'అపార్ట్‌మెంట్లు మరియు ఇళ్లకు ఆచరణాత్మక వాస్తు పరిశీలన',
        'te_bio' => '',
    ])->assertSessionHasNoErrors();

    $this->post('/partner/services', [
        'title' => 'Apartment Vastu floor-plan review',
        'service_category_id' => $category->id,
        'summary' => 'A video review of your apartment floor plan with written, non-structural suggestions.',
        'description' => 'Share the floor plan and north direction; Bhargavi discusses observations on a 45-minute call.',
        'steps' => ['Share the floor plan', '45-minute video call', 'Written summary in 2 days'],
        'preparation' => [],
        'inclusions' => ['Written summary'],
        'exclusions' => ['Site visit'],
        'materials' => [],
        'deliverables' => [],
        'limitations' => null,
        'delivery_modes' => ['online'],
        'languages' => ['Telugu', 'English'],
        'tradition' => null,
        'duration_minutes' => 45,
        'lead_time_hours' => 24,
        'pricing_type' => 'fixed',
        'price_rupees' => '2500',
        'price_note' => null,
        'service_city_ids' => [],
        'image_path' => null,
        'te_title' => 'అపార్ట్‌మెంట్ వాస్తు ఫ్లోర్ ప్లాన్ పరిశీలన',
        'te_summary' => '',
        'te_description' => '',
    ])->assertSessionHasNoErrors();

    $this->get('/partner/requests')->assertInertia(fn (Assert $page) => $page->where('counts.pending', 2));

    // 4. Admin approves both proposals, records consent and evidence, and submits for verification.
    $this->actingAs($admin);
    foreach (PartnerSubmission::query()->pending()->where('provider_id', $provider->id)->get() as $submission) {
        $this->post("/admin/partner-changes/{$submission->id}/approve")->assertSessionHasNoErrors();
    }

    $record = pageProps($this->get("/admin/providers/{$provider->id}"))['provider'];
    expect($record['headline'])->toBe('Practical Vastu reviews for apartments and independent homes')
        ->and($record['services'])->toHaveCount(1);

    $this->put("/admin/providers/{$provider->id}", [
        ...collect($record)->only(['type', 'name', 'slug', 'headline', 'bio', 'languages', 'specializations', 'traditions', 'credentials', 'experience_years', 'city_id', 'service_city_ids', 'delivery_modes', 'timezone', 'accent', 'photo_path', 'translation_te', 'contact_email', 'contact_phone', 'private_notes', 'service_ids'])->all(),
        'consent_recorded' => true,
        'evidence_notes' => 'Video interview held; references from two builders checked.',
    ])->assertSessionHasNoErrors();
    $this->post("/admin/providers/{$provider->id}/submit")->assertSessionHasNoErrors();

    // The admin who submitted cannot also approve; a second approver verifies.
    $verification = [
        'verification_method' => 'Video interview and references',
        'verification_scope' => 'Identity, experience and service areas verified. Outcomes are not verified or guaranteed.',
        'verification_expires_at' => now()->addYear()->toDateString(),
    ];
    $this->post("/admin/providers/{$provider->id}/approve", $verification)->assertSessionHas('error_code', 'SELF_APPROVAL');
    $this->actingAs($superAdmin)->post("/admin/providers/{$provider->id}/approve", $verification)->assertSessionHasNoErrors();
    $this->actingAs($admin)->post("/admin/providers/{$provider->id}/publish")->assertSessionHasNoErrors();

    $provider->refresh();
    expect($provider->verification_status)->toBe(VerificationStatus::Approved)
        ->and($provider->is_published)->toBeTrue()
        ->and($provider->isBookable())->toBeTrue();

    // 5. The expert appears in the public Vastu directory with the approved service and Telugu name.
    auth()->logout();
    $this->get('/en/vastu/experts')
        ->assertInertia(fn (Assert $page) => $page->where('providers', fn ($providers) => collect($providers['data'] ?? $providers)->contains(fn ($card) => ($card['slug'] ?? $card['provider']['slug'] ?? null) === $provider->slug)));
    $this->get("/en/vastu/experts/{$provider->slug}")
        ->assertInertia(fn (Assert $page) => $page->where('offers', fn ($offers) => collect($offers)->contains(fn ($offer) => $offer['title'] === 'Apartment Vastu floor-plan review')));
    $this->get("/te/vastu/experts/{$provider->slug}")
        ->assertInertia(fn (Assert $page) => $page->where('provider.name', 'భార్గవి వాస్తు కన్సల్టెన్సీ'));
});
