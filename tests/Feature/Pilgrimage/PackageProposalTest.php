<?php

use App\Enums\Role;
use App\Enums\ServiceDomain;
use App\Models\PartnerSubmission;
use App\Models\PilgrimagePackage;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

test('a package proposal waits for approval and approval publishes it for a verified operator', function () {
    [$user, $operator] = tourOperatorPartner();

    $this->actingAs($user)->post('/partner/packages', packagePayload())->assertSessionHasNoErrors()->assertRedirect('/partner/packages');

    $submission = PartnerSubmission::query()->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->sole();
    expect(PilgrimagePackage::count())->toBe(0)
        ->and($submission->data['price_adult_minor'])->toBe(499900)
        ->and($submission->data['itinerary'])->toHaveCount(2)
        ->and($submission->data['inclusions'])->toBe(['AC car'])
        ->and($submission->data['translations']['te']['title'])->toBe('హైదరాబాద్ నుండి శ్రీశైలం వారాంతం');

    $admin = User::factory()->staff(Role::Admin)->create();
    $this->actingAs($admin)->get("/admin/partner-changes/{$submission->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('change.subject_type', 'package')->where('change.is_new', true)->has('diff'));

    $this->actingAs($admin)->post("/admin/partner-changes/{$submission->id}/approve")->assertSessionHasNoErrors();

    $package = PilgrimagePackage::query()->sole();
    expect($package->status)->toBe('published')
        ->and($package->provider_id)->toBe($operator->id)
        ->and($package->isVisible())->toBeTrue()
        ->and($package->temples()->count())->toBe(1)
        ->and($package->translated('title', 'te'))->toBe('హైదరాబాద్ నుండి శ్రీశైలం వారాంతం')
        ->and($submission->refresh()->subject_id)->toBe($package->id);

    $service = Service::query()->find($package->service_id);
    expect($service->domain)->toBe(ServiceDomain::Pilgrimage)
        ->and($service->status)->toBe('unlisted')
        ->and(Service::query()->published()->whereKey($service->id)->exists())->toBeFalse();

    $this->get("/en/pilgrimages/{$package->slug}")->assertOk();
});

test('an approved package of an unverified operator stays a hidden draft', function () {
    [$user, $operator] = tourOperatorPartner(verified: false);

    $this->actingAs($user)->post('/partner/packages', packagePayload())->assertSessionHasNoErrors();
    $submission = PartnerSubmission::query()->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->sole();

    $this->actingAs(User::factory()->staff(Role::Admin)->create())->post("/admin/partner-changes/{$submission->id}/approve")->assertSessionHasNoErrors();

    $package = PilgrimagePackage::query()->sole();
    expect($package->status)->toBe('draft')->and($package->isVisible())->toBeFalse();
    $this->get("/en/pilgrimages/{$package->slug}")->assertNotFound();
});

test('package edits are proposals with only the changed fields', function () {
    [$user, $operator] = tourOperatorPartner();
    [$package] = pilgrimagePackage($operator);
    $payload = packagePayload([
        'title' => $package->title,
        'summary' => 'A new summary',
    ]);

    $this->actingAs($user)->put("/partner/packages/{$package->id}", $payload)->assertSessionHasNoErrors();

    $submission = PartnerSubmission::query()->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->sole();
    expect($submission->subject_id)->toBe($package->id)
        ->and($submission->data)->toHaveKey('summary')
        ->and($submission->data)->not->toHaveKey('title')
        ->and($package->refresh()->summary)->not->toBe('A new summary');
});

test('operators cannot edit another operator package', function () {
    [$user] = tourOperatorPartner();
    [$package] = pilgrimagePackage();

    $this->actingAs($user)->get("/partner/packages/{$package->id}/edit")->assertNotFound();
});
