<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('a regenerated temporary password forces the partner to choose their own at the next sign-in', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $partner = User::factory()->create();
    $provider = Provider::factory()->create(['user_id' => $partner->id, 'portal_enabled' => true]);

    $this->actingAs($admin)
        ->post("/admin/providers/{$provider->id}/portal/password", ['reason' => 'Partner forgot password'])
        ->assertSessionHasNoErrors();

    expect($partner->refresh()->must_change_password)->toBeTrue();

    $this->actingAs($partner)->get('/partner')->assertRedirect('/password/change');
    $this->get('/partner/bookings')->assertRedirect('/password/change');
    $this->getJson('/partner/bookings')->assertStatus(423)->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');

    $this->get('/password/change')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/ChangePassword')
        ->where('email', $partner->email));
});

test('the new password must differ from the temporary one and be confirmed', function () {
    $partner = User::factory()->create(['password' => 'Temporary-1234']);
    $partner->forceFill(['must_change_password' => true])->save();
    Provider::factory()->create(['user_id' => $partner->id, 'portal_enabled' => true]);

    $this->actingAs($partner)
        ->put('/password/change', ['password' => 'Temporary-1234', 'password_confirmation' => 'Temporary-1234'])
        ->assertSessionHasErrors('password');

    $this->put('/password/change', ['password' => 'My-own-secret-9', 'password_confirmation' => 'different'])
        ->assertSessionHasErrors('password');

    expect($partner->refresh()->must_change_password)->toBeTrue();
});

test('changing the password clears the flag, ends other sessions and is audited', function () {
    $partner = User::factory()->create();
    $partner->forceFill(['must_change_password' => true])->save();
    Provider::factory()->create(['user_id' => $partner->id, 'portal_enabled' => true]);
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $partner->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($partner)
        ->put('/password/change', ['password' => 'My-own-secret-9', 'password_confirmation' => 'My-own-secret-9'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/partner');

    $partner->refresh();
    $event = AuditEvent::query()->where('action', 'partner.password_changed')->firstOrFail();

    expect($partner->must_change_password)->toBeFalse()
        ->and(Hash::check('My-own-secret-9', $partner->password))->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'other-device')->exists())->toBeFalse()
        ->and($event->actor_id)->toBe($partner->id)
        ->and($event->meta)->toMatchArray(['forced' => true, 'other_sessions_ended' => 1]);

    $this->get('/partner')->assertOk();
    $this->get('/password/change')->assertRedirect('/partner');
});

test('staff with a temporary password see the change screen in the console layout first', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->create();
    $staff->forceFill(['must_change_password' => true])->save();

    $this->post('/admin/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect('/password/change');
    $this->get('/admin')->assertRedirect('/password/change');
    $this->get('/settings/profile')->assertRedirect('/password/change');
    $this->get('/password/change')->assertInertia(fn (Assert $page) => $page->component('admin/ChangePassword'));

    $this->put('/password/change', ['password' => 'Staff-own-secret-7', 'password_confirmation' => 'Staff-own-secret-7'])
        ->assertRedirect('/admin');

    expect(AuditEvent::query()->where('action', 'staff.password_changed')->where('actor_id', $staff->id)->exists())->toBeTrue();
    $this->get('/admin')->assertOk();
});

test('accounts without the flag cannot use the forced change form and guests are sent to sign in', function () {
    $staff = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($staff)->get('/password/change')->assertRedirect('/admin');
    $this->put('/password/change', ['password' => 'Whatever-123', 'password_confirmation' => 'Whatever-123'])->assertForbidden();

    auth()->logout();
    $this->get('/password/change')->assertRedirect('/admin/login');
});

test('choosing a password through a reset link clears the temporary-password flag', function () {
    $partner = User::factory()->create();
    $partner->forceFill(['must_change_password' => true])->save();
    Provider::factory()->create(['user_id' => $partner->id, 'portal_enabled' => true]);
    $token = Password::broker()->createToken($partner);

    $this->post('/admin/reset-password', [
        'token' => $token,
        'email' => $partner->email,
        'password' => 'Reset-own-secret-5',
        'password_confirmation' => 'Reset-own-secret-5',
    ])->assertSessionHasNoErrors();

    expect($partner->refresh()->must_change_password)->toBeFalse();
});
