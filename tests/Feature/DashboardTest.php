<?php

use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the staff sign-in page', function () {
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
});

test('staff can visit the console dashboard', function () {
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Dashboard'));
});

test('devotees cannot visit the console dashboard', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.dashboard'))->assertForbidden();
});
