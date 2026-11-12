<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\City;
use App\Models\NotificationTemplate;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('the audit log presets narrow to today, exports, access changes and sensitive reveals', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $this->travel(-3)->days();
    AuditEvent::record('content.approved', null, null, [], $admin);
    $this->travelBack();
    AuditEvent::record('payments.exported', null, 'Settlement', [], $admin);
    AuditEvent::record('access.revoked', null, 'Left team', [], $admin);
    AuditEvent::record('booking.intake_viewed', null, 'Fulfilment', [], $admin);

    $actions = fn (string $query) => collect($this->actingAs($admin)->get('/admin/audit?'.$query)->assertOk()
        ->viewData('page')['props']['events']['data'])->pluck('action')->all();

    expect($actions('preset=exports'))->toBe(['payments.exported'])
        ->and($actions('preset=access'))->toBe(['access.revoked'])
        ->and($actions('preset=sensitive'))->toBe(['booking.intake_viewed'])
        ->and($actions('preset=today'))->not->toContain('content.approved')
        ->and($actions('sort=time')[0])->toBe('content.approved')
        ->and($actions('')[0])->not->toBe('content.approved');

    $this->actingAs($admin)->get('/admin/audit?preset=everything')->assertSessionHasErrors('preset');
});

test('the audit log paginates with a validated rows-per-page and searches actions', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    collect(range(1, 12))->each(fn () => AuditEvent::record('media.updated', null, null, [], $admin));
    AuditEvent::record('template.versioned', null, 'Clearer subject', [], $admin);

    $this->actingAs($admin)->get('/admin/audit?per_page=10')
        ->assertInertia(fn (Assert $page) => $page->has('events.data', 10)->where('events.per_page', 10));
    $this->actingAs($admin)->get('/admin/audit?per_page=9999')
        ->assertInertia(fn (Assert $page) => $page->where('events.per_page', 25));
    $this->actingAs($admin)->get('/admin/audit?search=template')
        ->assertInertia(fn (Assert $page) => $page->has('events.data', 1)->where('events.data.0.action', 'template.versioned'));
});

test('the audit export applies the active preset', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    AuditEvent::record('payments.exported', null, 'Settlement', [], $admin);
    AuditEvent::record('content.approved', null, null, [], $admin);

    $csv = $this->actingAs($admin)->post('/admin/audit/export', ['purpose' => 'Export review', 'preset' => 'exports'])
        ->assertOk()->streamedContent();

    expect($csv)->toContain('payments.exported')->not->toContain('content.approved');
});

test('the staff directory filters by status and two-factor and sorts by name', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->withTwoFactor()->create(['name' => 'Mira Admin']);
    User::factory()->staff(Role::ContentEditor)->create(['name' => 'Zara Editor']);
    User::factory()->staff(Role::SupportAgent)->suspended()->create(['name' => 'Arun Agent']);

    $names = fn (string $query) => collect($this->actingAs($admin)->get('/admin/access?'.$query)->assertOk()
        ->viewData('page')['props']['staff']['data'])->pluck('name')->all();

    expect($names('status=suspended'))->toBe(['Arun Agent'])
        ->and($names('two_factor=on'))->toBe(['Mira Admin'])
        ->and($names('two_factor=off'))->toEqualCanonicalizing(['Zara Editor', 'Arun Agent'])
        ->and($names('sort=-name'))->toBe(['Zara Editor', 'Mira Admin', 'Arun Agent'])
        ->and($names('sort=bogus'))->toBe(['Arun Agent', 'Mira Admin', 'Zara Editor']);

    $this->actingAs($admin)->get('/admin/access?status=deleted')->assertSessionHasErrors('status');
});

test('locations filter by service zone and Panchangam coverage', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    City::factory()->create(['name' => 'Zone City', 'is_service_zone' => true, 'is_panchangam_supported' => false]);
    City::factory()->create(['name' => 'Almanac City', 'is_service_zone' => false, 'is_panchangam_supported' => true]);

    $names = fn (string $query) => collect($this->actingAs($admin)->get('/admin/settings/locations?'.$query)->assertOk()
        ->viewData('page')['props']['cities'])->pluck('name')->all();

    expect($names('zone=yes'))->toContain('Zone City')->not->toContain('Almanac City')
        ->and($names('panchangam=yes'))->toContain('Almanac City')->not->toContain('Zone City')
        ->and($names('search=almanac'))->toBe(['Almanac City']);
});

test('templates filter by search and missing locale', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    NotificationTemplate::create(['key' => 'booking_confirmed', 'locale' => 'en', 'version' => 1, 'subject' => 'Confirmed', 'body' => 'Hi {link}', 'is_active' => true]);
    NotificationTemplate::create(['key' => 'booking_confirmed', 'locale' => 'te', 'version' => 1, 'subject' => 'నిర్ధారణ', 'body' => 'Hi {link}', 'is_active' => true]);
    NotificationTemplate::create(['key' => 'offer_issued', 'locale' => 'en', 'version' => 1, 'subject' => 'Your offer', 'body' => 'Hi {link}', 'is_active' => true]);

    $keys = fn (string $query) => collect($this->actingAs($admin)->get('/admin/settings/templates?'.$query)->assertOk()
        ->viewData('page')['props']['groups'])->pluck('key')->all();

    expect($keys('missing=te'))->toBe(['offer_issued'])
        ->and($keys('search=offer'))->toBe(['offer_issued'])
        ->and($keys(''))->toBe(['booking_confirmed', 'offer_issued']);
});
