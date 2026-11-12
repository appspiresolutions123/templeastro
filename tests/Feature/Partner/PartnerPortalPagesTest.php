<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

test('every partner page renders with the partner shell', function (string $path, string $component) {
    [$user, $provider] = portalPartner();
    $owned = Service::factory()->create(['owner_provider_id' => $provider->id]);
    $provider->services()->attach($owned->id);
    Booking::factory()->status(BookingStatus::Confirmed)->create(['assigned_provider_id' => $provider->id, 'scheduled_start' => now()->addDays(2)]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(str_replace('{service}', (string) $owned->id, $path))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component)
            ->where('partner.provider_id', $provider->id)
            ->where('partner.type', 'priest'));
})->with([
    ['/partner', 'partner/Dashboard'],
    ['/partner/profile', 'partner/Profile'],
    ['/partner/services', 'partner/services/Index'],
    ['/partner/services/create', 'partner/services/Form'],
    ['/partner/services/{service}/edit', 'partner/services/Form'],
    ['/partner/prices', 'partner/Prices'],
    ['/partner/availability', 'partner/Availability'],
    ['/partner/bookings', 'partner/bookings/Index'],
    ['/partner/bookings?tab=past', 'partner/bookings/Index'],
    ['/partner/calendar', 'partner/bookings/Calendar'],
    ['/partner/reviews', 'partner/Reviews'],
    ['/partner/requests', 'partner/Requests'],
    ['/partner/account', 'partner/Account'],
]);

test('the portal renders in Telugu for partners who prefer it and the switch is saved', function () {
    [$user] = portalPartner();
    $user->update(['preferred_locale' => 'te']);

    $this->actingAs($user)->get('/partner')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('partner/Dashboard')
            ->where('locale', 'te')
            ->where('checklist.0.label', 'చిన్న శీర్షిక జోడించండి'));

    $this->actingAs($user)->put('/partner/locale', ['locale' => 'en'])->assertRedirect();
    expect($user->fresh()->preferred_locale)->toBe('en');

    $this->actingAs($user)->put('/partner/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');
});

test('the account page asks for the password first and partners can change it', function () {
    [$user] = portalPartner();

    $this->actingAs($user)->get('/partner/account')->assertRedirect();

    $this->actingAs($user)->put('/partner/account/password', [
        'current_password' => 'password',
        'password' => 'A-much-longer-passphrase-2026',
        'password_confirmation' => 'A-much-longer-passphrase-2026',
    ])->assertSessionHasNoErrors();

    expect(password_verify('A-much-longer-passphrase-2026', $user->fresh()->password))->toBeTrue();
});

test('partners sign out from the portal and return to the staff and partner sign-in', function () {
    [$user] = portalPartner();

    $this->actingAs($user)
        ->postJson('/admin/logout')
        ->assertNoContent();

    $this->assertGuest();
    $this->get('/admin/login')->assertOk();
    $this->get('/partner')->assertRedirect();
});

test('the account page offers two-factor and lists only the partner\'s own passkeys', function () {
    [$user] = portalPartner();
    $other = User::factory()->create();
    $user->passkeys()->create(['name' => 'My phone', 'credential' => ['id' => 'abc', 'publicKey' => 'x'], 'credential_id' => 'abc']);
    $other->passkeys()->create(['name' => 'Not mine', 'credential' => ['id' => 'def', 'publicKey' => 'y'], 'credential_id' => 'def']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get('/partner/account')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('partner/Account')
            ->where('canManageTwoFactor', true)
            ->where('twoFactorEnabled', false)
            ->where('canManagePasskeys', true)
            ->has('passkeys', 1)
            ->where('passkeys.0.name', 'My phone')
            ->missing('passkeys.0.credential'));
});
