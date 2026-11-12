<?php

use App\Enums\ProviderType;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Models\AuditEvent;
use App\Models\Provider;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * A draft provider ready to be submitted for verification.
 */
function mcDraftProvider(): Provider
{
    return Provider::factory()->create([
        'verification_status' => VerificationStatus::Draft,
        'is_published' => false,
        'verified_at' => null,
        'verified_by' => null,
        'evidence_notes' => 'Certificate checked by call.',
        'consent_recorded_at' => now(),
    ]);
}

/**
 * @return array<string, string>
 */
function mcApproval(): array
{
    return [
        'verification_method' => 'Document review and reference call',
        'verification_scope' => 'Homams in Hyderabad',
        'verification_expires_at' => now()->addYear()->toDateString(),
    ];
}

test('the person who submitted a provider cannot approve it', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $provider = mcDraftProvider();

    $this->actingAs($admin)->post("/admin/providers/{$provider->id}/submit")->assertSessionHasNoErrors();

    expect($provider->refresh()->submitted_by)->toBe($admin->id)
        ->and($provider->submitted_at)->not->toBeNull();

    $this->actingAs($admin)
        ->get("/admin/providers/{$provider->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('isOwnSubmission', true)
            ->where('provider.submitted_by', $admin->name));

    $this->actingAs($admin)
        ->post("/admin/providers/{$provider->id}/approve", mcApproval())
        ->assertSessionHasErrors('domain');

    expect($provider->refresh()->verification_status)->toBe(VerificationStatus::InReview)
        ->and(AuditEvent::where('action', 'provider.approved')->exists())->toBeFalse()
        ->and(session('error_code'))->toBe('SELF_APPROVAL');
});

test('a different approver can approve a submitted provider', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $admin = User::factory()->staff(Role::Admin)->create();
    $provider = mcDraftProvider();

    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/submit")->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->get("/admin/providers/{$provider->id}")
        ->assertInertia(fn (Assert $page) => $page->where('isOwnSubmission', false));

    $this->actingAs($admin)->post("/admin/providers/{$provider->id}/approve", mcApproval())->assertSessionHasNoErrors();

    expect($provider->refresh()->verification_status)->toBe(VerificationStatus::Approved)
        ->and($provider->verified_by)->toBe($admin->id);
});

test('self approval is also blocked for records submitted before the submitter column existed', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $provider = Provider::factory()->pending()->create(['submitted_by' => null]);
    AuditEvent::record('provider.submitted', $provider, null, [], $admin);

    $this->actingAs($admin)
        ->post("/admin/providers/{$provider->id}/approve", mcApproval())
        ->assertSessionHasErrors('domain');

    expect($provider->refresh()->verification_status)->toBe(VerificationStatus::InReview);
});

test('Telugu name, headline and bio are stored as an approved variant and shown in Telugu', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['name' => 'Ravi Sastry']);

    $payload = [
        'type' => ProviderType::Priest->value,
        'name' => 'Ravi Sastry',
        'slug' => $provider->slug,
        'headline' => 'Homam specialist',
        'bio' => 'Twenty years.',
        'languages' => ['Telugu'],
        'delivery_modes' => ['home'],
        'timezone' => 'Asia/Kolkata',
        'consent_recorded' => true,
        'evidence_notes' => 'Checked.',
        'translation_te' => ['name' => 'రవి శాస్త్రి', 'headline' => 'హోమ నిపుణులు', 'bio' => ''],
    ];

    $this->actingAs($operator)->put("/admin/providers/{$provider->id}", $payload)->assertSessionHasNoErrors();

    $provider->refresh();

    expect($provider->translations['te'])->toBe(['name' => 'రవి శాస్త్రి', 'headline' => 'హోమ నిపుణులు', 'approved' => true])
        ->and($provider->translated('name', 'te'))->toBe('రవి శాస్త్రి')
        ->and($provider->translated('bio', 'te'))->toBe('Twenty years.')
        ->and(AuditEvent::where('action', 'provider.updated')->latest('id')->first()->meta['fields'])->toContain('translations');

    $this->actingAs($operator)->put("/admin/providers/{$provider->id}", [...$payload, 'translation_te' => ['name' => '', 'headline' => '', 'bio' => '']]);

    expect($provider->refresh()->translations)->toBeNull();
});

test('the directory filters by language', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    Provider::factory()->create(['name' => 'Kannada Priest', 'languages' => ['Kannada']]);
    Provider::factory()->create(['name' => 'Telugu Priest', 'languages' => ['Telugu', 'Sanskrit']]);

    $this->actingAs($operator)
        ->get('/admin/providers?language=Kannada')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.language', 'Kannada')
            ->has('providers.data', 1)
            ->where('providers.data.0.name', 'Kannada Priest')
            ->where('options.languages', fn ($options) => collect($options)->pluck('value')->contains('Sanskrit')));
});
