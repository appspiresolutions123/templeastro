<?php

use App\Enums\Role;
use App\Models\User;
use App\Providers\FortifyServiceProvider;

beforeEach(fn () => $this->withoutVite());

test('the staff passkey component targets the /admin passkey routes', function () {
    $component = file_get_contents(resource_path('js/components/PasskeyRegister.vue'));
    $login = file_get_contents(resource_path('js/pages/auth/Login.vue'));

    expect(route('passkey.registration-options', absolute: false))->toBe('/admin/user/passkeys/options')
        ->and(route('passkey.store', absolute: false))->toBe('/admin/user/passkeys')
        ->and(route('passkey.login-options', absolute: false))->toBe('/admin/passkeys/login/options')
        ->and($component)->toContain('registrationOptions.url()')->toContain('store.url()')
        ->and($login)->toContain('loginOptions()');
});

test('passkey registration endpoints respond for a signed-in staff member', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($staff)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->getJson('/admin/user/passkeys/options')
        ->assertOk()
        ->assertJsonStructure(['options' => ['challenge']]);

    $this->postJson('/admin/user/passkeys', ['name' => 'Laptop', 'credential' => []])
        ->assertUnprocessable();
});

test('passkey sign-in options are served under /admin and sign-in follows the staff rule', function () {
    $this->getJson('/admin/passkeys/login/options')->assertOk()->assertJsonStructure(['options' => ['challenge']]);

    $active = User::factory()->staff(Role::SupportAgent)->create();
    $suspended = User::factory()->staff(Role::SupportAgent)->create(['status' => 'suspended']);
    $devotee = User::factory()->create();

    expect(FortifyServiceProvider::mayUseStaffSignIn($active))->toBeTrue()
        ->and(FortifyServiceProvider::mayUseStaffSignIn($suspended->refresh()))->toBeFalse()
        ->and(FortifyServiceProvider::mayUseStaffSignIn($devotee))->toBeFalse();
});
