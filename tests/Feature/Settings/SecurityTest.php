<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('security page shows two-factor and passkey management', function () {
    $staff = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($staff)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Security')
            ->where('canManagePasskeys', true)
            ->where('passkeys', [])
            ->where('canManageTwoFactor', true)
            ->where('twoFactorEnabled', false),
        );
});

test('security page requires password confirmation', function () {
    $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->get(route('security.edit'))
        ->assertRedirect(route('password.confirm'));
});

test('security page renders without two factor when the feature is disabled', function () {
    config(['fortify.features' => []]);

    $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Security')
            ->where('canManagePasskeys', false)
            ->where('canManageTwoFactor', false)
            ->missing('twoFactorEnabled')
            ->missing('requiresConfirmation'),
        );
});

test('password can be updated', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($staff)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $staff->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('security.edit'));
});

test('when MFA is required, staff without two-factor are sent to enrol', function () {
    config(['temple.admin_requires_mfa' => true]);

    $staff = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($staff)->get('/admin')->assertRedirect(route('security.edit'));
    $this->actingAs($staff)->get(route('profile.edit'))->assertOk();
    $this->actingAs($staff)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk();

    $enrolled = User::factory()->staff(Role::BookingOperator)->withTwoFactor()->create();
    $this->actingAs($enrolled)->get('/admin')->assertOk();
});
