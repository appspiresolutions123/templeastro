<?php

use App\Enums\ProviderType;
use App\Enums\ScanStatus;
use App\Enums\ServiceDomain;
use App\Models\AuditEvent;
use App\Models\City;
use App\Models\MediaAsset;
use App\Models\PartnerSubmission;
use App\Models\Service;
use App\Models\ServiceCategory;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

/**
 * @return array<string, mixed>
 */
function portalProfilePayload(array $overrides = []): array
{
    return [
        'name' => 'Venkata Sarma',
        'headline' => 'Purohit for homams',
        'bio' => 'Twenty years of household rituals.',
        'languages' => ['Telugu', 'Sanskrit'],
        'specializations' => ['Homam'],
        'traditions' => ['Smarta'],
        'experience_years' => 20,
        'service_city_ids' => [],
        'delivery_modes' => ['home', 'online'],
        'photo_path' => null,
        'te_name' => '',
        'te_headline' => '',
        'te_bio' => '',
        ...$overrides,
    ];
}

/**
 * @return array<string, mixed>
 */
function portalServicePayload(array $overrides = []): array
{
    return [
        'title' => 'Satyanarayana Vratham at home',
        'service_category_id' => null,
        'summary' => 'Full vratham with katha in Telugu.',
        'description' => 'The purohit brings the kalasam and performs the full katha.',
        'steps' => ['Sankalpam', 'Pooja', '', 'Katha'],
        'preparation' => [],
        'inclusions' => ['Purohit dakshina'],
        'exclusions' => [],
        'materials' => ['Kalasam'],
        'deliverables' => [],
        'limitations' => null,
        'delivery_modes' => ['home'],
        'languages' => ['Telugu'],
        'tradition' => 'Smarta',
        'duration_minutes' => 120,
        'lead_time_hours' => 48,
        'pricing_type' => 'fixed',
        'price_rupees' => '2501',
        'price_note' => null,
        'service_city_ids' => [],
        'image_path' => null,
        'te_title' => 'ఇంటి వద్ద సత్యనారాయణ వ్రతం',
        'te_summary' => '',
        'te_description' => '',
        ...$overrides,
    ];
}

test('a profile change becomes a pending proposal with only the changed fields and leaves the live profile alone', function () {
    [$user, $provider] = portalPartner(attributes: portalProfilePayloadToProvider());

    $this->actingAs($user)
        ->post('/partner/profile', portalProfilePayload(['headline' => 'Smarta purohit for homams', 'te_name' => 'వెంకట శర్మ', 'te_bio' => 'ఇరవై ఏళ్ల అనుభవం.']))
        ->assertSessionHasNoErrors();

    $submission = PartnerSubmission::sole();

    expect($submission->status)->toBe('pending')
        ->and($submission->subject_type)->toBe(PartnerSubmission::SUBJECT_PROFILE)
        ->and($submission->data)->toBe([
            'headline' => 'Smarta purohit for homams',
            'translations' => ['te' => ['name' => 'వెంకట శర్మ', 'headline' => null, 'bio' => 'ఇరవై ఏళ్ల అనుభవం.', 'approved' => true]],
        ])
        ->and($provider->fresh()->headline)->toBe('Purohit for homams')
        ->and(AuditEvent::where('action', 'partner.submitted')->exists())->toBeTrue();
});

test('an unchanged profile is not sent for approval', function () {
    [$user] = portalPartner(attributes: portalProfilePayloadToProvider());

    $this->actingAs($user)->post('/partner/profile', portalProfilePayload())->assertSessionHasErrors('name');

    expect(PartnerSubmission::count())->toBe(0);
});

test('profile proposals only accept delivery modes and service cities the partner may use', function () {
    [$user] = portalPartner(ProviderType::Astrologer, attributes: portalProfilePayloadToProvider());
    $notServiceZone = City::factory()->create(['is_service_zone' => false]);

    $this->actingAs($user)
        ->post('/partner/profile', portalProfilePayload(['delivery_modes' => ['home'], 'service_city_ids' => [$notServiceZone->id]]))
        ->assertSessionHasErrors(['delivery_modes.0', 'service_city_ids.0']);
});

test('partners can only use images they uploaded themselves', function () {
    [$user, $provider] = portalPartner(attributes: portalProfilePayloadToProvider());
    $foreign = MediaAsset::create(['disk' => 'public', 'path' => 'media/9/other.jpg', 'original_name' => 'other.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'scan_status' => ScanStatus::Clean]);
    $own = MediaAsset::create(['disk' => 'public', 'path' => 'media/10/mine.jpg', 'original_name' => 'mine.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'scan_status' => ScanStatus::Clean, 'uploaded_by' => $user->id]);

    $this->actingAs($user)->post('/partner/profile', portalProfilePayload(['photo_path' => 'storage/'.$foreign->path]))->assertSessionHasErrors('photo_path');
    $this->actingAs($user)->post('/partner/profile', portalProfilePayload(['photo_path' => 'storage/'.$own->path]))->assertSessionHasNoErrors();

    expect(PartnerSubmission::sole()->data)->toBe(['photo_path' => 'storage/media/10/mine.jpg'])
        ->and($provider->fresh()->photo_path)->toBeNull();
});

test('a new service is proposed in paise with its Telugu title and nothing is published', function () {
    [$user] = portalPartner();
    $category = ServiceCategory::factory()->create(['domain' => ServiceDomain::Pooja]);

    $this->actingAs($user)
        ->post('/partner/services', portalServicePayload(['service_category_id' => $category->id]))
        ->assertRedirect('/partner/services');

    $submission = PartnerSubmission::sole();

    expect($submission->action)->toBe('create')
        ->and($submission->subject_id)->toBeNull()
        ->and($submission->data['price_minor'])->toBe(250100)
        ->and($submission->data['steps'])->toBe(['Sankalpam', 'Pooja', 'Katha'])
        ->and($submission->data['service_category_id'])->toBe($category->id)
        ->and($submission->data['translations'])->toBe(['te' => ['title' => 'ఇంటి వద్ద సత్యనారాయణ వ్రతం', 'summary' => null, 'description' => null, 'approved' => true]])
        ->and(Service::where('title', 'Satyanarayana Vratham at home')->exists())->toBeFalse();
});

test('service categories and delivery modes must match the partner type', function () {
    [$user] = portalPartner(ProviderType::VastuExpert);
    $poojaCategory = ServiceCategory::factory()->create(['domain' => ServiceDomain::Pooja]);

    $this->actingAs($user)
        ->post('/partner/services', portalServicePayload(['service_category_id' => $poojaCategory->id, 'delivery_modes' => ['home']]))
        ->assertSessionHasErrors(['service_category_id', 'delivery_modes.0']);

    $this->actingAs($user)
        ->post('/partner/services', portalServicePayload(['delivery_modes' => ['on_site'], 'pricing_type' => 'quote', 'price_rupees' => null, 'price_note' => '']))
        ->assertSessionHasErrors('price_note');

    expect(PartnerSubmission::count())->toBe(0);
});

test('partners can propose changes to services they own but not to catalog services', function () {
    [$user, $provider] = portalPartner();
    $owned = Service::factory()->create(['owner_provider_id' => $provider->id, 'title' => 'My homam', 'delivery_modes' => ['home'], 'price_minor' => 300000]);
    $provider->services()->attach($owned->id);
    $catalog = Service::factory()->create();
    $provider->services()->attach($catalog->id, ['price_minor' => 200000]);

    $this->actingAs($user)->get("/partner/services/{$owned->id}/edit")->assertOk();
    $this->actingAs($user)
        ->put("/partner/services/{$owned->id}", portalServicePayload(['title' => 'My homam', 'summary' => $owned->summary, 'price_rupees' => '3500']))
        ->assertRedirect('/partner/services');

    $submission = PartnerSubmission::sole();
    expect($submission->subject_id)->toBe($owned->id)
        ->and($submission->action)->toBe('update')
        ->and($submission->data['price_minor'])->toBe(350000)
        ->and($submission->data)->not->toHaveKey('title')
        ->and($owned->fresh()->price_minor)->toBe(300000);

    $this->actingAs($user)->get("/partner/services/{$catalog->id}/edit")->assertNotFound();
    $this->actingAs($user)->put("/partner/services/{$catalog->id}", portalServicePayload())->assertNotFound();

    expect(PartnerSubmission::count())->toBe(1);
});

test('personal prices are proposed for offered services only and the live price stays until approval', function () {
    [$user, $provider] = portalPartner();
    $offered = Service::factory()->create();
    $provider->services()->attach($offered->id, ['price_minor' => 150000]);
    $notOffered = Service::factory()->create();

    $this->actingAs($user)->post("/partner/prices/{$offered->id}", ['price_rupees' => '1800'])->assertSessionHasNoErrors();
    $this->actingAs($user)->post("/partner/prices/{$offered->id}", ['price_rupees' => '1500'])->assertSessionHasErrors('price_rupees');
    $this->actingAs($user)->post("/partner/prices/{$notOffered->id}", ['price_rupees' => '1800'])->assertNotFound();

    $submission = PartnerSubmission::sole();
    expect($submission->subject_type)->toBe(PartnerSubmission::SUBJECT_PRICE)
        ->and($submission->data)->toBe(['price_minor' => 180000])
        ->and($provider->services()->first()->pivot->price_minor)->toBe(150000);
});

test('partners can withdraw their own pending request but not a reviewed one', function () {
    [$user, $provider] = portalPartner(attributes: portalProfilePayloadToProvider());

    $this->actingAs($user)->post('/partner/profile', portalProfilePayload(['headline' => 'New headline']));
    $submission = PartnerSubmission::sole();

    $this->actingAs($user)->post("/partner/requests/{$submission->id}/withdraw")->assertSessionHasNoErrors();
    expect($submission->fresh()->status)->toBe('withdrawn');

    $this->actingAs($user)->post("/partner/requests/{$submission->id}/withdraw")->assertSessionHasErrors('domain');
});

/**
 * Provider attributes matching portalProfilePayload().
 *
 * @return array<string, mixed>
 */
function portalProfilePayloadToProvider(): array
{
    return [
        'name' => 'Venkata Sarma',
        'headline' => 'Purohit for homams',
        'bio' => 'Twenty years of household rituals.',
        'languages' => ['Telugu', 'Sanskrit'],
        'specializations' => ['Homam'],
        'traditions' => ['Smarta'],
        'experience_years' => 20,
        'service_city_ids' => [],
        'delivery_modes' => ['home', 'online'],
        'photo_path' => null,
        'translations' => null,
    ];
}
