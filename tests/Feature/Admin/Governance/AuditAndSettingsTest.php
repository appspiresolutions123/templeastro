<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\City;
use App\Models\NotificationTemplate;
use App\Models\Setting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('the audit log filters by action prefix and actor', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    AuditEvent::record('content.approved', null, null, [], $admin);
    AuditEvent::record('access.granted', null, null, [], $admin);

    $this->actingAs($admin)->get('/admin/audit?action=content&actor='.$admin->id)
        ->assertInertia(fn (Assert $page) => $page->component('admin/audit/Index')->has('events.data', 1)->where('events.data.0.action', 'content.approved'));
});

test('exporting the audit log needs the audit permission and a purpose, and is itself audited', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    AuditEvent::record('content.approved', null, '=HYPERLINK("x")', [], $admin);

    $this->actingAs($operator)->post('/admin/audit/export', ['purpose' => 'Quarterly review'])->assertForbidden();
    $this->actingAs($admin)->post('/admin/audit/export', [])->assertSessionHasErrors('purpose');

    $response = $this->actingAs($admin)->post('/admin/audit/export', ['purpose' => 'Quarterly access review']);
    $response->assertOk()->assertDownload();
    $csv = $response->streamedContent();

    expect($csv)->toContain('content.approved')->toContain("'=HYPERLINK")
        ->and(AuditEvent::query()->where('action', 'audit.exported')->value('reason'))->toBe('Quarterly access review');
});

test('toggling a feature flag requires a reason and is audited', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $flag = Setting::create(['group' => 'feature', 'key' => 'feature.paid_checkout', 'value' => true, 'label' => 'Paid checkout']);

    $this->actingAs($admin)->put("/admin/settings/flags/{$flag->id}", ['value' => false])->assertSessionHasErrors('reason');
    $this->actingAs($admin)->put("/admin/settings/flags/{$flag->id}", ['value' => false, 'reason' => 'Gateway incident'])->assertSessionHasNoErrors();

    $event = AuditEvent::query()->where('action', 'settings.flag_changed')->sole();
    expect(Setting::enabled('paid_checkout'))->toBeFalse()
        ->and($event->reason)->toBe('Gateway incident')
        ->and($event->meta)->toMatchArray(['key' => 'feature.paid_checkout', 'from' => true, 'to' => false]);
});

test('vendor settings cannot be toggled as flags', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $vendor = Setting::create(['group' => 'vendor', 'key' => 'vendor.payment_gateway', 'value' => ['status' => 'sandbox']]);

    $this->actingAs($admin)->put("/admin/settings/flags/{$vendor->id}", ['value' => true, 'reason' => 'Trying'])->assertSessionHasErrors('domain');
});

test('cities can be added and edited with coverage flags', function () {
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->post('/admin/settings/locations', [
        'name' => 'Tirupati', 'state' => 'Andhra Pradesh', 'timezone' => 'Asia/Kolkata', 'aliases' => 'Tirupathi, Tirumala',
        'postcode_prefixes' => '5175', 'is_service_zone' => false, 'is_panchangam_supported' => true, 'name_te' => 'తిరుపతి',
    ])->assertSessionHasNoErrors();

    $city = City::query()->where('slug', 'tirupati')->sole();
    expect($city->aliases)->toBe(['Tirupathi', 'Tirumala'])
        ->and($city->state_slug)->toBe('andhra-pradesh')
        ->and($city->translations['te']['name'])->toBe('తిరుపతి');

    $this->actingAs($admin)->put("/admin/settings/locations/{$city->id}", ['name' => 'Tirupati', 'state' => 'Andhra Pradesh', 'timezone' => 'Not/AZone'])
        ->assertSessionHasErrors('timezone');
});

test('editing a notification template creates a new active version', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $template = NotificationTemplate::create(['key' => 'booking_confirmed', 'locale' => 'en', 'version' => 1, 'subject' => 'Confirmed', 'body' => 'Hi {name} {link}', 'is_active' => true]);

    $this->actingAs($admin)->put("/admin/settings/templates/{$template->id}", ['locale' => 'en', 'subject' => 'Confirmed: {service}', 'body' => 'Namaste {name}', 'reason' => 'Clearer subject'])
        ->assertSessionHasErrors('body');

    $this->actingAs($admin)->put("/admin/settings/templates/{$template->id}", ['locale' => 'en', 'subject' => 'Confirmed: {service}', 'body' => 'Namaste {name}. {link}', 'reason' => 'Clearer subject'])
        ->assertSessionHasNoErrors();

    expect($template->refresh()->is_active)->toBeFalse()
        ->and(NotificationTemplate::active('booking_confirmed')->version)->toBe(2);
});
