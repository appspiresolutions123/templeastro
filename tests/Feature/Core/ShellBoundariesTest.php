<?php

use App\Enums\Role;
use App\Models\City;
use App\Models\User;

test('the root redirects to the saved or default locale', function () {
    $this->get('/')->assertRedirect('/en');
    $this->withUnencryptedCookie('locale', 'te')->get('/')->assertRedirect('/te');
});

test('unsupported locales are not found', function () {
    $this->get('/fr/preferences')->assertNotFound();
});

test('saving preferences stays on site and swaps the locale segment', function () {
    City::factory()->create(['slug' => 'hyderabad']);

    $this->post('/en/preferences', ['locale' => 'te', 'city' => 'hyderabad', 'return' => '/en/temples?city=hyderabad'])
        ->assertRedirect('/te/temples?city=hyderabad')
        ->assertCookie('city', 'hyderabad', false)
        ->assertCookie('locale', 'te', false);

    $this->post('/en/preferences', ['locale' => 'en', 'return' => '//evil.example/steal'])
        ->assertRedirect('/en');
});

test('the admin console is a separate staff-only boundary', function () {
    $this->get('/admin')->assertRedirect('/admin/login');

    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();

    $staff = User::factory()->staff(Role::SupportAgent)->create();
    $this->actingAs($staff)->get('/admin')->assertOk();

    $staff->roleGrants()->update(['revoked_at' => now()]);
    $this->actingAs($staff->fresh())->get('/admin')->assertForbidden();
});
