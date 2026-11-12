<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

test('the staff profile page is displayed inside the console', function () {
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Profile'));
});

test('settings are staff-only', function () {
    $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('appearance.edit'))->assertForbidden();
});

test('guests are asked to sign in before settings', function () {
    auth()->logout();

    $this->get(route('profile.edit'))->assertRedirect();
    $this->assertGuest();
});

test('profile information can be updated and an email change is audited', function () {
    $staff = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($staff)
        ->patch(route('profile.update'), ['name' => 'Test User', 'email' => 'test@templeastro.test'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $staff->refresh();

    expect($staff->name)->toBe('Test User')
        ->and($staff->email)->toBe('test@templeastro.test')
        ->and(AuditEvent::where('action', 'staff.email_changed')->where('subject_id', $staff->id)->exists())->toBeTrue();
});

test('profile email must be unique', function () {
    $other = User::factory()->create();
    $staff = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($staff)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), ['name' => 'Test User', 'email' => $other->email])
        ->assertSessionHasErrors('email');
});

test('staff cannot delete their own account', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    expect(Route::has('profile.destroy'))->toBeFalse();

    $this->actingAs($staff)->delete('/settings/profile', ['password' => 'password'])->assertStatus(405);

    expect($staff->fresh())->not->toBeNull();
});
