<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

test('the staff sign-in screen renders under /admin', function () {
    expect(route('login', absolute: false))->toBe('/admin/login');

    $this->get('/admin/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/Login')->where('canResetPassword', true));
});

test('active staff can sign in and land on the console', function () {
    $staff = User::factory()->staff(Role::BookingOperator)->create();

    $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'password'])
        ->assertRedirect('/admin');

    $this->assertAuthenticatedAs($staff);
    expect($staff->fresh()->last_login_at)->not->toBeNull()
        ->and(AuditEvent::where('action', 'staff.signed_in')->where('actor_id', $staff->id)->exists())->toBeTrue();
});

test('accounts that are not active staff get the generic failure', function (User $user) {
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
})->with([
    'devotee with a password' => fn () => User::factory()->create(),
    'suspended staff' => fn () => User::factory()->staff(Role::SupportAgent)->suspended()->create(),
    'staff without an effective role' => fn () => User::factory()->staff()->create(),
    'staff whose role was revoked' => function () {
        $staff = User::factory()->staff(Role::SupportAgent)->create();
        $staff->roleGrants()->update(['revoked_at' => now(), 'status' => 'revoked']);

        return $staff;
    },
]);

test('unknown emails and wrong passwords fail identically', function () {
    $staff = User::factory()->staff(Role::Admin)->create();

    $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->post(route('login.store'), ['email' => 'nobody@templeastro.test', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

test('staff with two-factor enabled are sent to the challenge', function () {
    $staff = User::factory()->staff(Role::FinanceApprover)->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $staff->id);

    $this->assertGuest();
});

test('suspending a signed-in staff member blocks the console on the next request', function () {
    $staff = User::factory()->staff(Role::BookingOperator)->create();
    $this->actingAs($staff)->get('/admin')->assertOk();

    $staff->forceFill(['status' => 'suspended'])->save();

    $this->actingAs($staff->fresh())->get('/admin')->assertForbidden();
    $this->actingAs($staff->fresh())->get('/admin/bookings')->assertForbidden();
});

test('a revoked role loses console access immediately (AC 11)', function () {
    $staff = User::factory()->staff(Role::FinanceApprover)->create();
    $this->actingAs($staff)->get('/admin')->assertOk();

    $staff->roleGrants()->update(['revoked_at' => now()]);

    $this->actingAs($staff->fresh())->get('/admin')->assertForbidden();
    $this->actingAs($staff->fresh())->get('/settings/profile')->assertForbidden();
});

test('expired role grants lose access', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->create();
    $staff->roleGrants()->update(['expires_at' => now()->subMinute()]);

    $this->actingAs($staff->fresh())->get('/admin')->assertForbidden();
});

test('staff can sign out', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($staff)->post(route('logout'))->assertRedirect('/admin/login')->assertSessionHas('status');

    $this->assertGuest();
});

test('sign-in attempts are rate limited', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    RateLimiter::increment(md5('login'.implode('|', [$staff->email, '127.0.0.1'])), amount: 5);

    $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'wrong-password'])
        ->assertTooManyRequests();
});
