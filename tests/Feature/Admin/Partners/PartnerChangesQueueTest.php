<?php

use App\Enums\ProviderType;
use App\Enums\Role;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use App\Services\Partners\PartnerSubmissions;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * @return array{0: User, 1: Provider}
 */
function queuePartner(ProviderType $type = ProviderType::Astrologer): array
{
    $user = User::factory()->create();
    $provider = Provider::factory()->ofType($type)->create(['user_id' => $user->id, 'portal_enabled' => true]);

    return [$user, $provider];
}

function queuePriceChange(int $from = 150000, int $to = 180000): PartnerSubmission
{
    [$user, $provider] = queuePartner();
    $service = Service::factory()->create(['title' => 'Birth chart consultation']);
    $provider->services()->attach($service->id, ['price_minor' => $from]);

    return app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_PRICE, $service->id, 'update', ['price_minor' => $to]);
}

test('the queue lists partner changes with filters', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $price = queuePriceChange();
    [$user, $provider] = queuePartner(ProviderType::Priest);
    app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_PROFILE, null, 'update', ['headline' => 'New headline']);

    $this->actingAs($admin)->get('/admin/partner-changes?status=pending')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/partner-changes/Index')
            ->has('changes.data', 2)
            ->where('counts.pending', 2));

    $this->actingAs($admin)->get('/admin/partner-changes?type=price')
        ->assertInertia(fn (Assert $page) => $page->has('changes.data', 1)->where('changes.data.0.id', $price->id));

    $this->actingAs($admin)->get("/admin/partner-changes?provider={$provider->id}")
        ->assertInertia(fn (Assert $page) => $page->has('changes.data', 1)->where('changes.data.0.subject_type', 'profile'));
});

test('the detail shows a formatted diff between the live record and the proposal', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $price = queuePriceChange(150000, 180000);
    [$user, $provider] = queuePartner(ProviderType::Priest);
    $provider->update(['headline' => 'Old headline', 'languages' => ['Telugu']]);
    $profile = app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_PROFILE, null, 'update', [
        'headline' => 'New headline',
        'languages' => ['Telugu', 'Hindi'],
        'translations' => ['te' => ['headline' => 'కొత్త శీర్షిక']],
    ]);

    $this->actingAs($admin)->get("/admin/partner-changes/{$price->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/partner-changes/Show')
            ->where('diff.1.field', 'price_minor')
            ->where('diff.1.before', '₹1,500')
            ->where('diff.1.after', '₹1,800')
            ->where('diff.1.changed', true)
            ->where('can.decide', true));

    $this->actingAs($admin)->get("/admin/partner-changes/{$profile->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('diff.0.before', 'Old headline')
            ->where('diff.0.after', 'New headline')
            ->where('diff.1.after', ['Telugu', 'Hindi'])
            ->where('diff.2.label', 'Headline (Telugu)')
            ->where('diff.2.after', 'కొత్త శీర్షిక'));
});

test('a new service proposal is compared with an empty live record', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    [$user, $provider] = queuePartner(ProviderType::VastuExpert);
    $submission = app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_SERVICE, null, 'create', [
        'title' => 'Shop Vastu walkthrough', 'price_minor' => 300000, 'delivery_modes' => ['on_site'],
    ]);

    $this->actingAs($admin)->get("/admin/partner-changes/{$submission->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('change.is_new', true)
            ->where('change.subject', 'New service · Shop Vastu walkthrough')
            ->where('diff.0.before', null)
            ->where('diff.1.after', '₹3,000')
            ->where('diff.2.after', ['On-site visit']));
});

test('admins approve with an optional note and reject with a required note', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $price = queuePriceChange(150000, 180000);

    $this->actingAs($admin)->post("/admin/partner-changes/{$price->id}/approve")->assertSessionHasNoErrors();

    expect($price->refresh()->status)->toBe('approved')
        ->and($price->reviewer_id)->toBe($admin->id)
        ->and($price->provider->services()->first()->pivot->price_minor)->toBe(180000);

    $other = queuePriceChange(100000, 90000);
    $this->actingAs($admin)->post("/admin/partner-changes/{$other->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
    expect($other->refresh()->status)->toBe('pending');

    $this->actingAs($admin)->post("/admin/partner-changes/{$other->id}/reject", ['note' => 'Price is below the catalog floor.'])->assertSessionHasNoErrors();
    expect($other->refresh()->status)->toBe('rejected')
        ->and($other->review_note)->toBe('Price is below the catalog floor.')
        ->and($other->provider->services()->first()->pivot->price_minor)->toBe(100000);

    $this->actingAs($admin)->post("/admin/partner-changes/{$other->id}/approve")->assertSessionHasErrors('domain');
});

test('reviewers cannot approve their own submission', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $provider = Provider::factory()->create(['user_id' => $admin->id, 'portal_enabled' => true]);
    $submission = app(PartnerSubmissions::class)->submit($provider, $admin, PartnerSubmission::SUBJECT_PROFILE, null, 'update', ['headline' => 'Self']);

    $this->actingAs($admin)->get("/admin/partner-changes/{$submission->id}")
        ->assertInertia(fn (Assert $page) => $page->where('can.decide', false)->where('can.is_own', true));

    $this->actingAs($admin)->post("/admin/partner-changes/{$submission->id}/approve")->assertSessionHasErrors('domain');
    expect($submission->refresh()->status)->toBe('pending');
});

test('the queue requires partners.review', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $price = queuePriceChange();

    $this->actingAs($operator)->get('/admin/partner-changes')->assertForbidden();
    $this->actingAs($operator)->get("/admin/partner-changes/{$price->id}")->assertForbidden();
    $this->actingAs($operator)->post("/admin/partner-changes/{$price->id}/approve")->assertForbidden();
    expect($price->refresh()->status)->toBe('pending');
});

test('the dashboard shows partner changes awaiting approval to reviewers only', function () {
    queuePriceChange();

    $this->actingAs(User::factory()->staff(Role::Admin)->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('partnerChanges.count', 1));

    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('partnerChanges', null));
});
