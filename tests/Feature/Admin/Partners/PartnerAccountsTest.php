<?php

use App\Enums\ProviderType;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Models\AuditEvent;
use App\Models\City;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('admins create a partner login with a one-time temporary password', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $provider = Provider::factory()->ofType(ProviderType::Astrologer)->create();

    $this->actingAs($admin)
        ->post("/admin/providers/{$provider->id}/portal/login", ['name' => 'Sarada Devi', 'email' => 'Sarada@Example.com'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('partnerCredentials.email', 'sarada@example.com');

    $partner = User::query()->where('email', 'sarada@example.com')->firstOrFail();
    $password = session('inertia.flash_data.partnerCredentials.password');

    expect($partner->is_staff)->toBeFalse()
        ->and($provider->refresh()->user_id)->toBe($partner->id)
        ->and($provider->portal_enabled)->toBeTrue()
        ->and($password)->toBeString()
        ->and(Hash::check($password, $partner->password))->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'partner.login_created')->where('subject_id', (string) $provider->id)->exists())->toBeTrue();

    expect($partner->must_change_password)->toBeTrue();

    auth()->logout();
    $this->post('/admin/login', ['email' => 'sarada@example.com', 'password' => $password])->assertRedirect('/password/change');
});

test('partner login emails must be new and staff accounts cannot be linked', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $provider = Provider::factory()->create();
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($admin)
        ->post("/admin/providers/{$provider->id}/portal/login", ['name' => 'Someone', 'email' => $staff->email])
        ->assertSessionHasErrors('email');

    $this->actingAs($admin)
        ->post("/admin/providers/{$provider->id}/portal/link", ['email' => $staff->email, 'reason' => 'Uses this email'])
        ->assertSessionHasErrors('domain');

    expect($provider->refresh()->user_id)->toBeNull();
});

test('admins link an existing devotee account to a provider', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $provider = Provider::factory()->create();
    $devotee = User::factory()->create();

    $this->actingAs($admin)
        ->post("/admin/providers/{$provider->id}/portal/link", ['email' => $devotee->email, 'reason' => 'Partner already has an account'])
        ->assertSessionHasNoErrors();

    expect($provider->refresh()->user_id)->toBe($devotee->id)
        ->and($provider->portal_enabled)->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'partner.login_linked')->value('reason'))->toBe('Partner already has an account');

    $other = Provider::factory()->create();
    $this->actingAs($admin)
        ->post("/admin/providers/{$other->id}/portal/link", ['email' => $devotee->email, 'reason' => 'Second provider'])
        ->assertSessionHasErrors('domain');
});

test('disabling portal access ends sessions and blocks sign-in until enabled again', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $partner = User::factory()->create();
    $provider = Provider::factory()->create(['user_id' => $partner->id, 'portal_enabled' => true]);
    DB::table('sessions')->insert(['id' => 'partner-session', 'user_id' => $partner->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($admin)->post("/admin/providers/{$provider->id}/portal/disable", ['reason' => 'Contract paused'])->assertSessionHasNoErrors();

    expect($provider->refresh()->portal_enabled)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $partner->id)->exists())->toBeFalse()
        ->and(AuditEvent::query()->where('action', 'partner.portal_disabled')->value('reason'))->toBe('Contract paused');

    auth()->logout();
    $this->post('/admin/login', ['email' => $partner->email, 'password' => 'password']);
    $this->assertGuest();

    $this->actingAs($admin)->post("/admin/providers/{$provider->id}/portal/enable", ['reason' => 'Contract resumed'])->assertSessionHasNoErrors();
    auth()->logout();

    $this->post('/admin/login', ['email' => $partner->email, 'password' => 'password'])->assertRedirect('/partner');
});

test('regenerating the temporary password replaces the old one and signs the partner out', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $partner = User::factory()->create();
    $provider = Provider::factory()->create(['user_id' => $partner->id, 'portal_enabled' => true]);
    DB::table('sessions')->insert(['id' => 'partner-session', 'user_id' => $partner->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($admin)->post("/admin/providers/{$provider->id}/portal/password", ['reason' => 'Partner forgot password'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('password', $partner->refresh()->password))->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $partner->id)->exists())->toBeFalse()
        ->and(AuditEvent::query()->where('action', 'partner.password_regenerated')->exists())->toBeTrue();
});

test('partner logins require partners.manage', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create();

    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/portal/login", ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
    $this->actingAs($operator)->post("/admin/providers/{$provider->id}/portal/disable", ['reason' => 'Nope'])->assertForbidden();
    $this->actingAs($operator)->post('/admin/partners', ['type' => 'priest', 'name' => 'New Pandit'])->assertForbidden();

    $this->actingAs($operator)->get("/admin/providers/{$provider->id}")
        ->assertInertia(fn (Assert $page) => $page->where('partnerAccess', null));
});

test('add partner creates a draft provider and login that still needs verification', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $city = City::factory()->create();

    $response = $this->actingAs($admin)->post('/admin/partners', [
        'type' => 'vastu_expert',
        'name' => 'Lakshmi Vastu Studio',
        'city_id' => $city->id,
        'create_login' => true,
        'login_name' => 'Lakshmi',
        'login_email' => 'lakshmi@example.com',
    ]);

    $provider = Provider::query()->where('name', 'Lakshmi Vastu Studio')->firstOrFail();
    $response->assertRedirect("/admin/providers/{$provider->id}");

    expect($provider->type)->toBe(ProviderType::VastuExpert)
        ->and($provider->verification_status)->toBe(VerificationStatus::Draft)
        ->and($provider->is_published)->toBeFalse()
        ->and($provider->isBookable())->toBeFalse()
        ->and($provider->user?->email)->toBe('lakshmi@example.com')
        ->and($provider->portal_enabled)->toBeTrue();
});

test('the provider directory filters by portal login and the record shows last sign-in', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $partner = User::factory()->create();
    $partner->forceFill(['last_login_at' => now()->subDay()])->save();
    $withLogin = Provider::factory()->create(['name' => 'Has Login', 'user_id' => $partner->id, 'portal_enabled' => true]);
    Provider::factory()->create(['name' => 'No Login']);

    $this->actingAs($admin)->get('/admin/providers?portal=yes')
        ->assertInertia(fn (Assert $page) => $page->has('providers.data', 1)->where('providers.data.0.name', 'Has Login'));

    $this->actingAs($admin)->get("/admin/providers/{$withLogin->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('partnerAccess.user.email', $partner->email)
            ->where('partnerAccess.portal_enabled', true)
            ->whereNot('partnerAccess.user.last_login_at', null));
});
