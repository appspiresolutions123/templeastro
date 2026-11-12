<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function protSession(User $user): void
{
    DB::table('sessions')->insert([
        'id' => (string) str()->random(40), 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
        'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->timestamp,
    ]);
}

test('an admin cannot suspend, reactivate or sign out another admin or a super admin', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $otherAdmin = User::factory()->staff(Role::Admin)->create();
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();
    $suspendedAdmin = User::factory()->staff(Role::Admin)->suspended()->create();
    protSession($otherAdmin);

    $this->actingAs($admin)->post("/admin/users/{$otherAdmin->id}/suspend", ['reason' => 'Testing limits'])->assertSessionHasErrors('domain');
    $this->actingAs($admin)->post("/admin/users/{$superAdmin->id}/suspend", ['reason' => 'Testing limits'])->assertSessionHasErrors('domain');
    $this->actingAs($admin)->post("/admin/users/{$suspendedAdmin->id}/reactivate", ['reason' => 'Testing limits'])->assertSessionHasErrors('domain');
    $this->actingAs($admin)->post("/admin/users/{$otherAdmin->id}/sessions/revoke")->assertSessionHasErrors('domain');

    expect($otherAdmin->refresh()->status)->toBe('active')
        ->and($superAdmin->refresh()->status)->toBe('active')
        ->and($suspendedAdmin->refresh()->status)->toBe('suspended')
        ->and(DB::table('sessions')->where('user_id', $otherAdmin->id)->count())->toBe(1);
});

test('a super admin can suspend an admin, and an admin can still manage lower roles', function () {
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();
    $admin = User::factory()->staff(Role::Admin)->create();
    $support = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($superAdmin)->post("/admin/users/{$admin->id}/suspend", ['reason' => 'Lost laptop'])->assertSessionHasNoErrors();
    $this->actingAs($admin->fresh())->post("/admin/users/{$support->id}/suspend", ['reason' => 'Left'])->assertForbidden();

    $otherAdmin = User::factory()->staff(Role::Admin)->create();
    $this->actingAs($otherAdmin)->post("/admin/users/{$support->id}/suspend", ['reason' => 'Left the team'])->assertSessionHasNoErrors();

    expect($admin->refresh()->status)->toBe('suspended')
        ->and($support->refresh()->status)->toBe('suspended');
});

test('nobody can end their own sessions or suspend themselves here', function () {
    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();

    $this->actingAs($superAdmin)->post("/admin/users/{$superAdmin->id}/suspend", ['reason' => 'Oops'])->assertSessionHasErrors('domain');
    $this->actingAs($superAdmin)->post("/admin/users/{$superAdmin->id}/sessions/revoke")->assertSessionHasErrors('domain');

    expect($superAdmin->refresh()->status)->toBe('active');
});

test('contact details stay masked until a purpose is chosen, and the purpose is audited', function () {
    $devotee = User::factory()->create(['email' => 'kavya@example.com', 'phone' => '+91 90000 12345']);
    $operator = User::factory()->staff(Role::SupportAgent, Role::BookingOperator)->create();

    $this->actingAs($operator)->get("/admin/users/{$devotee->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('account.email', $devotee->maskedEmail())
            ->where('account.phone', '••••••45')
            ->where('contactAccess.can_unmask', true)
            ->where('contactAccess.unmasked', false)
            ->has('contactAccess.purposes', 4));

    $this->actingAs($operator)->get("/admin/users/{$devotee->id}?purpose=payment_issue")
        ->assertInertia(fn (Assert $page) => $page
            ->where('account.email', 'kavya@example.com')
            ->where('account.phone', '+91 90000 12345')
            ->where('contactAccess.purpose_label', 'Payment issue'));

    $event = AuditEvent::where('action', 'user.viewed')->latest('id')->first();
    expect($event->reason)->toBe('Payment issue')
        ->and($event->meta)->toMatchArray(['purpose' => 'payment_issue', 'contact_unmasked' => true]);
});

test('an unknown purpose or a viewer without sensitive access never unmasks', function () {
    $devotee = User::factory()->create(['email' => 'kavya@example.com']);

    $this->actingAs(User::factory()->staff(Role::SupportAgent, Role::BookingOperator)->create())->get("/admin/users/{$devotee->id}?purpose=curiosity")
        ->assertInertia(fn (Assert $page) => $page->where('account.email', $devotee->maskedEmail()));

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->get("/admin/users/{$devotee->id}?purpose=support_case")
        ->assertInertia(fn (Assert $page) => $page
            ->where('account.email', $devotee->maskedEmail())
            ->where('contactAccess.can_unmask', false));

    expect(AuditEvent::where('action', 'user.viewed')->where('reason', 'Support case')->value('meta'))
        ->toMatchArray(['contact_unmasked' => false]);
});

test('admins can unmask contact details after choosing a purpose', function () {
    $devotee = User::factory()->create(['email' => 'kavya@example.com', 'phone' => '+91 90000 12345']);
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->get("/admin/users/{$devotee->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('account.email', $devotee->maskedEmail())
            ->where('contactAccess.can_unmask', true));

    $this->actingAs($admin)->get("/admin/users/{$devotee->id}?purpose=privacy_request")
        ->assertInertia(fn (Assert $page) => $page
            ->where('account.email', 'kavya@example.com')
            ->where('account.phone', '+91 90000 12345'));
});
