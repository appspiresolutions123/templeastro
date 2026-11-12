<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\RoleGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('non-sensitive roles are granted immediately with an audit record', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($admin)->post('/admin/access', [
        'mode' => 'existing', 'user_id' => $staff->id, 'role' => 'content_editor', 'reason' => 'Covering library edits', 'expires_at' => now()->addMonth()->toDateString(),
    ])->assertSessionHasNoErrors();

    expect($staff->fresh()->hasRole(Role::ContentEditor))->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'access.granted')->value('reason'))->toBe('Covering library edits');
});

test('sensitive grants stay pending until a different authorized approver approves', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $otherAdmin = User::factory()->staff(Role::Admin)->create();
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($admin)->post('/admin/access', ['mode' => 'existing', 'user_id' => $staff->id, 'role' => 'finance_approver', 'reason' => 'Month-end reconciliation'])
        ->assertSessionHasNoErrors();

    $grant = RoleGrant::query()->where('role', 'finance_approver')->sole();
    expect($grant->status)->toBe('pending')->and($staff->fresh()->hasRole(Role::FinanceApprover))->toBeFalse();

    $this->actingAs($admin)->post("/admin/access/{$grant->id}/approve")->assertSessionHasErrors('domain');
    expect($grant->refresh()->status)->toBe('pending');

    $this->actingAs($otherAdmin)->post("/admin/access/{$grant->id}/approve")->assertSessionHasNoErrors();
    expect($grant->refresh()->status)->toBe('active')
        ->and($grant->approved_by)->toBe($otherAdmin->id)
        ->and($staff->fresh()->hasRole(Role::FinanceApprover))->toBeTrue();
});

test('admin grants require a super admin approver and self grants are refused', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $otherAdmin = User::factory()->staff(Role::Admin)->create();
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($admin)->post('/admin/access', ['mode' => 'existing', 'user_id' => $admin->id, 'role' => 'super_admin', 'reason' => 'Self escalation'])
        ->assertSessionHasErrors('domain');

    $this->actingAs($admin)->post('/admin/access', ['mode' => 'existing', 'user_id' => $staff->id, 'role' => 'admin', 'reason' => 'New operations lead']);
    $grant = RoleGrant::query()->where('role', 'admin')->where('user_id', $staff->id)->sole();

    $this->actingAs($otherAdmin)->post("/admin/access/{$grant->id}/approve")->assertSessionHasErrors('domain');
    $this->actingAs($superAdmin)->post("/admin/access/{$grant->id}/approve")->assertSessionHasNoErrors();

    expect($grant->refresh()->status)->toBe('active');
});

test('inviting by email creates a staff account and a reset link', function () {
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->post('/admin/access', ['mode' => 'invite', 'name' => 'Lakshmi', 'email' => 'Lakshmi@TempleAstro.test', 'role' => 'content_reviewer', 'reason' => 'Telugu locale reviewer'])
        ->assertSessionHasNoErrors();

    $invitee = User::query()->where('email', 'lakshmi@templeastro.test')->sole();
    expect($invitee->is_staff)->toBeTrue()
        ->and($invitee->hasRole(Role::ContentReviewer))->toBeFalse()
        ->and($invitee->roleGrants()->where('role', 'content_reviewer')->value('status'))->toBe('pending')
        ->and(DB::table('password_reset_tokens')->where('email', $invitee->email)->exists())->toBeTrue();
});

test('revoking a role removes access on the next request and ends stored sessions', function () {
    config(['session.driver' => 'database']);
    $admin = User::factory()->staff(Role::Admin)->create();
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $editor->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($editor)->get('/admin/content')->assertOk();

    $grant = $editor->roleGrants()->sole();
    $this->actingAs($admin)->post("/admin/access/{$grant->id}/revoke", ['reason' => 'Left the content team'])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $editor->id)->exists())->toBeFalse()
        ->and(AuditEvent::query()->where('action', 'access.revoked')->exists())->toBeTrue();

    $this->actingAs($editor->fresh())->get('/admin/content')->assertForbidden();
    $this->actingAs($editor->fresh())->get('/admin')->assertForbidden();
});

test('the last super admin cannot be revoked', function () {
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();
    $admin = User::factory()->staff(Role::Admin)->create();
    $grant = $superAdmin->roleGrants()->sole();

    $this->actingAs($admin)->post("/admin/access/{$grant->id}/revoke", ['reason' => 'Rotation'])->assertSessionHasErrors('domain');

    expect($grant->refresh()->revoked_at)->toBeNull();
});

test('the directory shows expired grants', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $staff = User::factory()->staff(Role::SupportAgent)->create();
    $staff->roleGrants()->create(['role' => Role::ContentEditor, 'status' => 'active', 'expires_at' => now()->subDay()]);

    $this->actingAs($admin)->get('/admin/access?search='.urlencode($staff->email))
        ->assertInertia(fn (Assert $page) => $page->component('admin/access/Index')
            ->where('staff.data.0.grants', fn ($grants) => collect($grants)->contains(fn ($g) => $g['role'] === 'content_editor' && $g['state'] === 'expired')));
});
