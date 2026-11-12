<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\RoleGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->withoutVite());

function emergencySession(User $user): void
{
    DB::table('sessions')->insert(['id' => (string) str()->random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
}

function withTwoFactor(User $user): User
{
    $user->forceFill(['two_factor_secret' => 'secret', 'two_factor_recovery_codes' => 'codes', 'two_factor_confirmed_at' => now()])->save();

    return $user;
}

test('booking operator, content reviewer and finance grants need a second approver; support and editor do not', function (string $role, bool $pending) {
    $admin = User::factory()->staff(Role::Admin)->create();
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($admin)->post('/admin/access', ['mode' => 'existing', 'user_id' => $staff->id, 'role' => $role, 'reason' => 'Rota cover'])
        ->assertSessionHasNoErrors();

    expect(RoleGrant::query()->where('user_id', $staff->id)->where('role', $role)->value('status'))->toBe($pending ? 'pending' : 'active');
})->with([
    'booking operator' => ['booking_operator', true],
    'content reviewer' => ['content_reviewer', true],
    'finance approver' => ['finance_approver', true],
    'content editor' => ['content_editor', false],
]);

test('only a super admin can revoke an admin grant and nobody can revoke their own', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $otherAdmin = User::factory()->staff(Role::Admin)->create();
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();
    $grant = $otherAdmin->roleGrants()->sole();

    $this->actingAs($admin)->post("/admin/access/{$grant->id}/revoke", ['reason' => 'Rotation of duties'])->assertSessionHasErrors('domain');
    expect($grant->refresh()->revoked_at)->toBeNull();

    $own = $superAdmin->roleGrants()->sole();
    $this->actingAs($superAdmin)->post("/admin/access/{$own->id}/revoke", ['reason' => 'Stepping down'])->assertSessionHasErrors('domain');
    expect($own->refresh()->revoked_at)->toBeNull();

    $this->actingAs($superAdmin)->post("/admin/access/{$grant->id}/revoke", ['reason' => 'Rotation of duties'])->assertSessionHasNoErrors();
    expect($grant->refresh()->status)->toBe('revoked');
});

test('a super admin resets another staff member’s two-factor and ends their sessions', function () {
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();
    $operator = withTwoFactor(User::factory()->staff(Role::BookingOperator)->create());
    emergencySession($operator);

    $this->actingAs($superAdmin)->post("/admin/access/users/{$operator->id}/reset-two-factor", ['reason' => ''])->assertSessionHasErrors('reason');

    $this->actingAs($superAdmin)->post("/admin/access/users/{$operator->id}/reset-two-factor", ['reason' => 'Lost phone, verified by video call'])
        ->assertSessionHasNoErrors();

    $operator->refresh();
    expect($operator->two_factor_secret)->toBeNull()
        ->and($operator->two_factor_confirmed_at)->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $operator->id)->count())->toBe(0)
        ->and(AuditEvent::where('action', 'access.two_factor_reset')->where('reason', 'Lost phone, verified by video call')->exists())->toBeTrue();
});

test('admins cannot reset two-factor and super admins cannot reset their own', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $superAdmin = withTwoFactor(User::factory()->staff(Role::SuperAdmin)->create());
    $operator = withTwoFactor(User::factory()->staff(Role::BookingOperator)->create());

    $this->actingAs($admin)->post("/admin/access/users/{$operator->id}/reset-two-factor", ['reason' => 'Lost phone'])->assertSessionHasErrors('domain');
    $this->actingAs($superAdmin)->post("/admin/access/users/{$superAdmin->id}/reset-two-factor", ['reason' => 'My own phone'])->assertSessionHasErrors('domain');

    expect($operator->refresh()->two_factor_confirmed_at)->not->toBeNull()
        ->and($superAdmin->refresh()->two_factor_confirmed_at)->not->toBeNull();
});

test('emergency recovery restores a locked-out super admin after typed confirmation', function () {
    $locked = withTwoFactor(User::factory()->staff(Role::Admin)->suspended()->create(['email' => 'ravi@templeastro.test']));
    emergencySession($locked);
    $auditCount = AuditEvent::count();

    $this->artisan('access:recover', ['email' => 'Ravi@TempleAstro.test', '--reset-mfa' => true, '--grant-super-admin' => true, '--reason' => 'Only super admin lost device'])
        ->expectsQuestion('Type the account email to confirm', 'ravi@templeastro.test')
        ->assertSuccessful();

    $locked->refresh();
    expect($locked->status)->toBe('active')
        ->and($locked->two_factor_secret)->toBeNull()
        ->and($locked->hasRole(Role::SuperAdmin))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $locked->id)->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('email', $locked->email)->exists())->toBeTrue()
        ->and(AuditEvent::count())->toBe($auditCount + 1);

    $event = AuditEvent::where('action', 'access.emergency_recovery')->sole();
    expect($event->reason)->toBe('Only super admin lost device')
        ->and($event->meta)->toMatchArray(['reactivated' => true, 'reset_mfa' => true, 'granted_super_admin' => true]);
});

test('emergency recovery changes nothing without a matching confirmation or a reason', function () {
    $staff = withTwoFactor(User::factory()->staff(Role::Admin)->create(['email' => 'meena@templeastro.test']));

    $this->artisan('access:recover', ['email' => 'meena@templeastro.test', '--reset-mfa' => true, '--reason' => 'Lost authenticator app'])
        ->expectsQuestion('Type the account email to confirm', 'someone@else.test')
        ->assertFailed();

    $this->artisan('access:recover', ['email' => 'meena@templeastro.test', '--reset-mfa' => true, '--reason' => 'short'])
        ->assertFailed();

    $this->artisan('access:recover', ['email' => 'devotee@example.com', '--reason' => 'Not a staff account'])
        ->assertFailed();

    expect($staff->refresh()->two_factor_confirmed_at)->not->toBeNull()
        ->and(AuditEvent::where('action', 'access.emergency_recovery')->exists())->toBeFalse();
});

test('the PRD sign-in path redirects permanently to the admin login', function () {
    $this->get('/admin/sign-in')->assertStatus(301)->assertRedirect('/admin/login');
});
