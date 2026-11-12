<?php

use App\Enums\BookingStatus;
use App\Enums\QuoteStatus;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Services\Bookings\BookingRequestService;

beforeEach(fn () => $this->withoutVite());

/**
 * Full editor payload for an existing service, with overrides.
 *
 * @return array<string, mixed>
 */
function opsCatServicePayload(Service $service, array $overrides = []): array
{
    return [
        'domain' => $service->domain->value,
        'service_category_id' => $service->service_category_id,
        'title' => $service->title,
        'slug' => $service->slug,
        'summary' => $service->summary,
        'description' => $service->description,
        'steps' => $service->steps ?? [],
        'preparation' => $service->preparation ?? [],
        'inclusions' => $service->inclusions ?? [],
        'exclusions' => $service->exclusions ?? [],
        'materials' => $service->materials ?? [],
        'deliverables' => $service->deliverables ?? [],
        'limitations' => $service->limitations,
        'delivery_modes' => $service->delivery_modes,
        'languages' => $service->languages ?? [],
        'tradition' => $service->tradition,
        'property_type' => $service->property_type,
        'duration_minutes' => $service->duration_minutes,
        'capacity' => $service->capacity,
        'lead_time_hours' => $service->lead_time_hours,
        'pricing_type' => $service->pricing_type->value,
        'price_rupees' => $service->price_minor !== null ? $service->price_minor / 100 : null,
        'price_note' => $service->price_note,
        'assignment_model' => $service->assignment_model,
        'service_city_ids' => [],
        'policy_version_id' => $service->policy_version_id,
        'accepts_attachments' => (bool) $service->accepts_attachments,
        'requires_birth_details' => (bool) $service->requires_birth_details,
        'is_featured' => (bool) $service->is_featured,
        'accent' => $service->accent,
        'image_path' => $service->image_path,
        'provider_ids' => [],
        ...$overrides,
    ];
}

test('changing the price creates a new version while accepted quotes keep their amount', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create(['price_minor' => 350000])->refresh();
    $booking = Booking::factory()->status(BookingStatus::AwaitingPayment)->create(['service_id' => $service->id]);
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'base_minor' => 350000, 'total_minor' => 350000, 'status' => QuoteStatus::Accepted]);

    $this->actingAs($admin)
        ->put("/admin/services/{$service->id}", opsCatServicePayload($service, ['price_rupees' => 4100.5]))
        ->assertSessionHasNoErrors();

    $service->refresh();
    $version = $service->versions()->where('version', 2)->sole();

    expect($service->current_version)->toBe(2)
        ->and($service->price_minor)->toBe(410050)
        ->and($version->snapshot['price_minor'])->toBe(410050)
        ->and($version->created_by)->toBe($admin->id)
        ->and($quote->refresh()->total_minor)->toBe(350000);
});

test('non-commercial edits keep the current version', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create()->refresh();

    $this->actingAs($admin)
        ->put("/admin/services/{$service->id}", opsCatServicePayload($service, ['is_featured' => true, 'accent' => '#FFC53D']))
        ->assertSessionHasNoErrors();

    expect($service->refresh()->current_version)->toBe(1)
        ->and($service->is_featured)->toBeTrue()
        ->and($service->versions()->count())->toBe(0);
});

test('a new service starts as a draft with a version 1 snapshot and fixed prices are required', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $template = Service::factory()->make(['title' => 'Kalyanam Puja', 'slug' => '']);

    $this->actingAs($admin)
        ->post('/admin/services', opsCatServicePayload($template, ['price_rupees' => null]))
        ->assertSessionHasErrors('price_rupees');

    $this->actingAs($admin)
        ->post('/admin/services', opsCatServicePayload($template, ['price_rupees' => 2500]))
        ->assertSessionHasNoErrors();

    $service = Service::where('slug', 'kalyanam-puja')->sole();

    expect($service->status)->toBe('draft')
        ->and($service->price_minor)->toBe(250000)
        ->and($service->versions()->sole()->version)->toBe(1);

    $this->actingAs($admin)
        ->post('/admin/services', opsCatServicePayload($template, ['slug' => 'quoted-vastu', 'pricing_type' => 'quote', 'price_rupees' => 999]))
        ->assertSessionHasNoErrors();

    expect(Service::where('slug', 'quoted-vastu')->sole()->price_minor)->toBeNull();
});

test('pausing needs a reason and stops new requests', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create(['lead_time_hours' => 24]);

    $this->actingAs($admin)->post("/admin/services/{$service->id}/status", ['status' => 'paused', 'reason' => ''])->assertSessionHasErrors('reason');
    expect($service->refresh()->status)->toBe('published');

    $this->actingAs($admin)
        ->post("/admin/services/{$service->id}/status", ['status' => 'paused', 'reason' => 'Priest supply gap for Karthika'])
        ->assertSessionHasNoErrors();

    expect($service->refresh()->acceptsRequests())->toBeFalse()
        ->and(AuditEvent::where('action', 'service.paused')->where('reason', 'Priest supply gap for Karthika')->exists())->toBeTrue();

    expect(fn () => app(BookingRequestService::class)->submit(User::factory()->create(), $service, [
        'mode' => 'online',
        'preferred_date' => now()->addDays(5)->toDateString(),
        'preferred_window' => 'morning',
        'contact_name' => 'Ananya',
        'intake' => [],
    ], 'paused-key'))->toThrow(fn (DomainRuleException $e) => expect($e->errorCode)->toBe('SERVICE_PAUSED'));
});

test('publishing requires a cancellation policy', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create(['status' => 'draft', 'policy_version_id' => null]);

    $this->actingAs($admin)
        ->post("/admin/services/{$service->id}/status", ['status' => 'published', 'reason' => 'Ready for launch'])
        ->assertSessionHas('error_code', 'POLICY_REQUIRED');

    expect($service->refresh()->status)->toBe('draft');
});

test('support agents, operators and finance cannot open or edit the catalog', function () {
    $service = Service::factory()->create()->refresh();

    foreach ([Role::SupportAgent, Role::BookingOperator, Role::FinanceApprover] as $role) {
        $user = User::factory()->staff($role)->create();

        $this->actingAs($user)->get('/admin/services')->assertForbidden();
        $this->actingAs($user)->put("/admin/services/{$service->id}", opsCatServicePayload($service, ['price_rupees' => 1]))->assertForbidden();
        $this->actingAs($user)->post("/admin/services/{$service->id}/status", ['status' => 'paused', 'reason' => 'Not allowed'])->assertForbidden();
    }

    expect($service->refresh()->price_minor)->toBe(350000);
});

test('a media library image is saved on the service and shown on its card, and unsafe paths are rejected', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create()->refresh();

    $this->actingAs($admin)
        ->put("/admin/services/{$service->id}", opsCatServicePayload($service, ['image_path' => 'storage/media/stock/ganesha.webp']))
        ->assertSessionHasNoErrors();

    expect($service->refresh()->image_path)->toBe('storage/media/stock/ganesha.webp')
        ->and($service->toCard()['image_url'])->toBe(asset('storage/media/stock/ganesha.webp'))
        ->and($service->current_version)->toBe(1);

    foreach (['https://evil.test/x.webp', 'storage/../.env', '/etc/passwd', 'javascript:alert(1)'] as $path) {
        $this->actingAs($admin)
            ->put("/admin/services/{$service->id}", opsCatServicePayload($service, ['image_path' => $path]))
            ->assertSessionHasErrors('image_path');
    }

    $this->actingAs($admin)
        ->put("/admin/services/{$service->id}", opsCatServicePayload($service, ['image_path' => null]))
        ->assertSessionHasNoErrors();

    expect($service->refresh()->image_path)->toBeNull()
        ->and($service->toCard()['image_url'])->toBeNull();
});
