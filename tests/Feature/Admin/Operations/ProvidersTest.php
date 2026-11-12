<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\City;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use App\Services\Bookings\QuoteService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * @return array<string, mixed>
 */
function opsCatProviderPayload(array $overrides = []): array
{
    return [
        'type' => ProviderType::Priest->value,
        'name' => 'Vedamurthy Sastry',
        'slug' => '',
        'headline' => 'Smarta priest for homams',
        'bio' => 'Twenty years of practice.',
        'languages' => ['Telugu', 'Sanskrit'],
        'specializations' => ['Homam'],
        'traditions' => ['Smarta'],
        'credentials' => [['title' => 'Veda Pathashala', 'issuer' => 'TTD', 'year' => 2004]],
        'experience_years' => 20,
        'city_id' => null,
        'service_city_ids' => [],
        'delivery_modes' => ['home', 'online'],
        'timezone' => 'Asia/Kolkata',
        'accent' => '#FFC53D',
        'contact_email' => 'priest@example.test',
        'contact_phone' => '+91 90000 00000',
        'consent_recorded' => true,
        'evidence_notes' => 'Aadhaar seen; pathashala certificate verified by call.',
        'private_notes' => null,
        'service_ids' => [],
        ...$overrides,
    ];
}

test('an operator drafts a provider and submits it, and only an approver can approve it', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $admin = User::factory()->staff(Role::Admin)->create();
    $pooja = Service::factory()->create();
    $astrology = Service::factory()->create(['domain' => 'astrology', 'slug' => 'astro-reading']);

    $this->actingAs($operator)
        ->post('/admin/providers', opsCatProviderPayload(['service_ids' => [$pooja->id, $astrology->id]]))
        ->assertSessionHasNoErrors();

    $provider = Provider::where('slug', 'vedamurthy-sastry')->firstOrFail();

    expect($provider->verification_status)->toBe(VerificationStatus::Draft)
        ->and($provider->is_published)->toBeFalse()
        ->and($provider->consent_recorded_at)->not->toBeNull()
        ->and($provider->services()->pluck('services.id')->all())->toBe([$pooja->id]);

    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/submit")->assertSessionHasNoErrors();
    expect($provider->refresh()->verification_status)->toBe(VerificationStatus::InReview);

    $approval = [
        'verification_method' => 'Document review and reference call',
        'verification_scope' => 'Homams in Hyderabad',
        'verification_expires_at' => now()->addYear()->toDateString(),
    ];

    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/approve", $approval)->assertForbidden();

    $this->actingAs($admin)
        ->post("/admin/providers/{$provider->id}/approve", [...$approval, 'verification_expires_at' => now()->subDay()->toDateString()])
        ->assertSessionHasErrors('verification_expires_at');

    $this->actingAs($admin)->post("/admin/providers/{$provider->id}/approve", $approval)->assertSessionHasNoErrors();

    $provider->refresh();
    expect($provider->verification_status)->toBe(VerificationStatus::Approved)
        ->and($provider->verified_by)->toBe($admin->id)
        ->and($provider->verified_at)->not->toBeNull()
        ->and($provider->isBookable())->toBeFalse();

    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/publish")->assertSessionHasNoErrors();

    expect($provider->refresh()->isBookable())->toBeTrue()
        ->and(AuditEvent::where('action', 'provider.approved')->where('actor_id', $admin->id)->exists())->toBeTrue();
});

test('a draft without consent and evidence cannot be submitted for verification', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['verification_status' => VerificationStatus::Draft, 'is_published' => false, 'consent_recorded_at' => null, 'evidence_notes' => null]);

    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/submit")->assertSessionHasErrors('domain');

    expect($provider->refresh()->verification_status)->toBe(VerificationStatus::Draft);
});

test('suspension blocks new assignments and lists upcoming bookings needing reassignment', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create();
    $upcoming = Booking::factory()->status(BookingStatus::Confirmed)->create([
        'assigned_provider_id' => $provider->id,
        'scheduled_start' => now()->addDays(3),
    ]);
    $past = Booking::factory()->status(BookingStatus::Completed)->create(['assigned_provider_id' => $provider->id, 'scheduled_start' => now()->subDays(3)]);

    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/suspend", ['reason' => ''])->assertSessionHasErrors('reason');

    $this->actingAs($operator)
        ->post("/admin/providers/{$provider->id}/suspend", ['reason' => 'Evidence complaint under review'])
        ->assertSessionHasNoErrors();

    $provider->refresh();
    expect($provider->verification_status)->toBe(VerificationStatus::Suspended)
        ->and($provider->is_published)->toBeFalse()
        ->and($provider->isBookable())->toBeFalse()
        ->and(AuditEvent::where('action', 'provider.suspended')->where('reason', 'Evidence complaint under review')->exists())->toBeTrue();

    $request = Booking::factory()->status(BookingStatus::UnderReview)->create();

    expect(fn () => app(QuoteService::class)->issue($request, [
        'provider_id' => $provider->id,
        'starts_at' => now()->addDays(5)->toDateTimeString(),
        'base_minor' => 300000,
    ], $operator))->toThrow(fn (DomainRuleException $e) => expect($e->errorCode)->toBe('PROVIDER_UNAVAILABLE'));

    $this->actingAs($operator)
        ->get("/admin/providers/{$provider->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/providers/Edit')
            ->where('provider.bookable', false)
            ->has('upcomingBookings', 1)
            ->where('upcomingBookings.0.reference', $upcoming->reference)
            ->where('provider.contact_email', $provider->contact_email));

    expect($past->reference)->not->toBe($upcoming->reference);
});

test('reinstating a provider with expired evidence returns it to re-verification', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create([
        'verification_status' => VerificationStatus::Suspended,
        'is_published' => false,
        'verification_expires_at' => now()->subDay(),
    ]);

    $this->actingAs($operator)
        ->post("/admin/providers/{$provider->id}/reinstate", ['reason' => 'Complaint resolved'])
        ->assertSessionHasNoErrors();

    expect($provider->refresh()->verification_status)->toBe(VerificationStatus::Expired)
        ->and($provider->is_published)->toBeFalse();

    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/publish")->assertSessionHasErrors('domain');
});

test('the directory filters by expiring evidence and city', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $city = City::factory()->create();
    $expiring = Provider::factory()->create(['verification_expires_at' => now()->addDays(10), 'city_id' => $city->id]);
    Provider::factory()->create(['verification_expires_at' => now()->addYear()]);

    $this->actingAs($operator)
        ->get('/admin/providers?verification=expiring')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/providers/Index')
            ->has('providers.data', 1)
            ->where('providers.data.0.id', $expiring->id)
            ->where('providers.data.0.evidence_flag', 'expiring'));

    $this->actingAs($operator)
        ->get("/admin/providers?city={$city->id}")
        ->assertInertia(fn (Assert $page) => $page->has('providers.data', 1));
});

test('staff without provider permissions cannot open or change provider records', function () {
    $provider = Provider::factory()->create();

    foreach ([Role::SupportAgent, Role::FinanceApprover, Role::ContentEditor] as $role) {
        $user = User::factory()->staff($role)->create();

        $this->actingAs($user)->get('/admin/providers')->assertForbidden();
        $this->actingAs($user)->put("/admin/providers/{$provider->id}", opsCatProviderPayload())->assertForbidden();
    }
});

test('an operator sets a consented profile photo that shows on the public card', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['name' => 'Vedamurthy Sastry', 'slug' => 'vedamurthy-sastry']);

    $this->actingAs($operator)
        ->put("/admin/providers/{$provider->id}", opsCatProviderPayload(['slug' => 'vedamurthy-sastry', 'photo_path' => 'storage/media/12/portrait.webp']))
        ->assertSessionHasNoErrors();

    expect($provider->refresh()->photo_path)->toBe('storage/media/12/portrait.webp')
        ->and($provider->toCard()['photo_url'])->toBe(asset('storage/media/12/portrait.webp'));

    $this->actingAs($operator)->get("/admin/providers/{$provider->id}")
        ->assertInertia(fn (Assert $page) => $page->where('provider.photo_path', 'storage/media/12/portrait.webp'));

    $this->actingAs($operator)
        ->put("/admin/providers/{$provider->id}", opsCatProviderPayload(['slug' => 'vedamurthy-sastry', 'photo_path' => 'http://tracker.test/me.jpg']))
        ->assertSessionHasErrors('photo_path');

    expect($provider->refresh()->photo_path)->toBe('storage/media/12/portrait.webp');
});
