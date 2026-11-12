<?php

use App\Enums\Role;
use App\Enums\ServiceDomain;
use App\Enums\SlotStatus;
use App\Models\AuditEvent;
use App\Models\AvailabilitySlot;
use App\Models\LibraryCategory;
use App\Models\NotificationLog;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('service catalog filters by linked providers, featured and search, ignoring pilgrimage packages', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $linked = Service::factory()->create(['title' => 'Ganapathi Homam', 'is_featured' => true]);
    $linked->providers()->attach(Provider::factory()->create());
    $orphan = Service::factory()->create(['title' => 'Navagraha Shanti']);
    Service::factory()->inDomain(ServiceDomain::Pilgrimage)->create(['title' => 'Kashi Yatra']);

    $titles = fn (array $query) => collect($this->actingAs($admin)->get('/admin/services?'.http_build_query($query))
        ->assertOk()
        ->viewData('page')['props']['services']['data'])->pluck('title')->all();

    expect($titles([]))->toEqualCanonicalizing(['Ganapathi Homam', 'Navagraha Shanti'])
        ->and($titles(['providers' => 'none']))->toBe(['Navagraha Shanti'])
        ->and($titles(['providers' => 'linked']))->toBe(['Ganapathi Homam'])
        ->and($titles(['featured' => 'yes']))->toBe(['Ganapathi Homam'])
        ->and($titles(['q' => 'navagraha']))->toBe(['Navagraha Shanti'])
        ->and($titles(['domain' => 'pilgrimage']))->toEqualCanonicalizing(['Ganapathi Homam', 'Navagraha Shanti']);

    $this->actingAs($admin)->get('/admin/services')
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.no_providers', 1)
            ->where('catalogEmpty', false));
});

test('service catalog sorts by column, validates the sort and honours rows per page', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    Service::factory()->create(['title' => 'Cheap', 'price_minor' => 50000]);
    Service::factory()->create(['title' => 'Dear', 'price_minor' => 900000]);
    Service::factory()->create(['title' => 'Middle', 'price_minor' => 300000]);

    $this->actingAs($admin)->get('/admin/services?sort=-price&per_page=10')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', '-price')
            ->where('services.per_page', 10)
            ->where('services.data.0.title', 'Dear')
            ->where('services.data.2.title', 'Cheap'));

    $this->actingAs($admin)->get('/admin/services?sort=password&per_page=7')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', '')
            ->where('services.per_page', 25));
});

test('the catalog CSV export follows the filters, is audited and needs services access', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    Service::factory()->create(['title' => 'Exported Homam', 'status' => 'paused']);
    Service::factory()->create(['title' => 'Live Homam', 'status' => 'published']);

    $response = $this->actingAs($admin)->get('/admin/services/export?status=paused');
    $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $csv = $response->streamedContent();

    expect($csv)->toContain('Exported Homam')->not->toContain('Live Homam')
        ->and(AuditEvent::query()->where('action', 'services.exported')->exists())->toBeTrue();

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get('/admin/services/export')->assertForbidden();
});

test('outbox filters by status, ignores unknown templates and sorts oldest first on request', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $old = NotificationLog::create(['template' => 'booking_confirmed', 'destination' => 'a', 'status' => 'failed']);
    $new = NotificationLog::create(['template' => 'request_received', 'destination' => 'b', 'status' => 'sent']);

    $ids = fn (array $query) => collect($this->actingAs($admin)->get('/admin/outbox?'.http_build_query($query))
        ->assertOk()
        ->viewData('page')['props']['messages']['data'])->pluck('id')->all();

    expect($ids(['status' => 'failed']))->toBe([$old->id])
        ->and($ids([]))->toBe([$new->id, $old->id])
        ->and($ids(['sort' => 'created']))->toBe([$old->id, $new->id]);

    $this->actingAs($admin)->get('/admin/outbox?template=not_a_template&from=garbage&per_page=50')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.template', '')
            ->where('filters.from', '')
            ->where('messages.per_page', 50)
            ->where('counts.failed', 1));
});

test('categories can be searched and narrowed to entries missing a Telugu name', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();
    ServiceCategory::factory()->create(['name' => 'Homams', 'slug' => 'homams', 'domain' => ServiceDomain::Pooja, 'translations' => ['te' => ['name' => 'హోమాలు']]]);
    ServiceCategory::factory()->create(['name' => 'Vratams', 'slug' => 'vratams', 'domain' => ServiceDomain::Pooja, 'translations' => null]);
    LibraryCategory::factory()->create(['name' => 'Festivals explained', 'slug' => 'festivals-explained']);

    $names = function (array $query) use ($admin): array {
        $props = $this->actingAs($admin)->get('/admin/categories?'.http_build_query($query))->assertOk()->viewData('page')['props'];

        return collect($props['serviceGroups'])->flatMap(fn (array $group) => collect($group['categories'])->pluck('name'))->all();
    };

    expect($names(['q' => 'homa']))->toBe(['Homams'])
        ->and($names(['telugu' => 'missing']))->toBe(['Vratams'])
        ->and($names(['domain' => 'astrology']))->toBe([]);

    $this->actingAs($admin)->get('/admin/categories?tab=library&q=festival')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', 'festival')
            ->has('libraryCategories', 1));
});

test('availability week can be filtered by slot status with counts for the whole week', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-11 06:00', 'UTC'));
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $provider = Provider::factory()->create(['timezone' => 'Asia/Kolkata']);
    AvailabilitySlot::factory()->create(['provider_id' => $provider->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
    AvailabilitySlot::factory()->create(['provider_id' => $provider->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'status' => SlotStatus::Blocked]);

    $this->actingAs($operator)->get("/admin/availability?provider={$provider->id}&week=2026-11-11&status=blocked")
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.status', 'blocked')
            ->where('statusCounts.open', 1)
            ->where('statusCounts.blocked', 1)
            ->where('totalSlots', 2)
            ->has('slots', 1)
            ->where('slots.0.status', 'blocked'));

    $this->actingAs($operator)->get("/admin/availability?provider={$provider->id}&status=sideways")
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', '')->has('slots', 2));

    Carbon::setTestNow();
});
