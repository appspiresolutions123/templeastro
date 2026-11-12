<?php

use App\Enums\ProviderType;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use App\Services\Partners\PartnerSubmissions;

function partnerAccount(ProviderType $type = ProviderType::Astrologer, bool $enabled = true): array
{
    $user = User::factory()->create(['email' => fake()->unique()->safeEmail()]);
    $provider = Provider::factory()->ofType($type)->create(['user_id' => $user->id, 'portal_enabled' => $enabled]);

    return [$user, $provider];
}

test('partners sign in through the shared login and land on the partner portal', function () {
    $this->withoutVite();
    [$user] = partnerAccount();

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/partner');
    $this->get('/partner')->assertOk();
    $this->get('/admin')->assertForbidden();
});

test('partners with portal access disabled cannot sign in and devotees cannot open the portal', function () {
    [$user] = partnerAccount(enabled: false);

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertGuest();

    $this->actingAs(User::factory()->create())->get('/partner')->assertForbidden();
});

test('a partner price change only goes live after an admin approves it', function () {
    [$user, $provider] = partnerAccount();
    $service = Service::factory()->create();
    $provider->services()->attach($service->id, ['price_minor' => 150000]);

    $submission = app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_PRICE, $service->id, 'update', ['price_minor' => 180000]);

    expect($provider->services()->first()->pivot->price_minor)->toBe(150000);

    app(PartnerSubmissions::class)->approve($submission, User::factory()->staff(Role::Admin)->create());

    expect($provider->services()->first()->pivot->price_minor)->toBe(180000)
        ->and($submission->refresh()->status)->toBe('approved');
});

test('an approved new service is published, owned by and linked to the partner', function () {
    [$user, $provider] = partnerAccount(ProviderType::VastuExpert);

    $submission = app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_SERVICE, null, 'create', [
        'title' => 'Shop Vastu walkthrough', 'summary' => 'On-site review of a small shop.', 'delivery_modes' => ['on_site'],
        'duration_minutes' => 90, 'price_minor' => 300000, 'status' => 'published', 'domain' => 'pooja',
    ]);

    expect(Service::where('title', 'Shop Vastu walkthrough')->exists())->toBeFalse();

    app(PartnerSubmissions::class)->approve($submission, User::factory()->staff(Role::Admin)->create());
    $service = Service::where('title', 'Shop Vastu walkthrough')->firstOrFail();

    expect($service->domain->value)->toBe('vastu')
        ->and($service->owner_provider_id)->toBe($provider->id)
        ->and($service->providers()->whereKey($provider->id)->exists())->toBeTrue()
        ->and($service->versions()->count())->toBe(1);
});

test('partners cannot change services they do not offer and reviewers cannot approve their own submissions', function () {
    [$user, $provider] = partnerAccount();
    $foreign = Service::factory()->create();

    expect(fn () => app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_SERVICE, $foreign->id, 'update', ['title' => 'Hijack']))
        ->toThrow(DomainRuleException::class);

    $admin = User::factory()->staff(Role::Admin)->create();
    $provider->update(['user_id' => $admin->id]);
    $submission = app(PartnerSubmissions::class)->submit($provider->refresh(), $admin, PartnerSubmission::SUBJECT_PROFILE, null, 'update', ['headline' => 'Self']);

    expect(fn () => app(PartnerSubmissions::class)->approve($submission, $admin))->toThrow(DomainRuleException::class, 'own submission');
});

test('approving a partial Telugu profile edit keeps the other Telugu fields', function () {
    [$user, $provider] = partnerAccount();
    $provider->update(['translations' => ['te' => ['name' => 'శారద', 'bio' => 'పాత వివరణ', 'approved' => true]]]);

    $submission = app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_PROFILE, null, 'update', [
        'translations' => ['te' => ['headline' => 'కొత్త శీర్షిక', 'approved' => true]],
    ]);
    app(PartnerSubmissions::class)->approve($submission, User::factory()->staff(Role::Admin)->create());

    expect($provider->refresh()->translations['te'])->toMatchArray([
        'name' => 'శారద', 'bio' => 'పాత వివరణ', 'headline' => 'కొత్త శీర్షిక',
    ]);
});
