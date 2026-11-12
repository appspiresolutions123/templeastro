<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Enums\Role;
use App\Models\PilgrimagePackage;
use App\Models\Provider;
use App\Models\User;
use App\Services\Pilgrimage\TripRequestService;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

test('admins manage packages, operators and trips; booking operators get only the trips queue', function () {
    [$package] = pilgrimagePackage();
    $booking = app(TripRequestService::class)->submit(User::factory()->create(), $package->departures()->first(), tripPayload($package->departures()->first()), 'admin-trip');

    $admin = User::factory()->staff(Role::Admin)->create();
    foreach (['/admin/pilgrimages', '/admin/pilgrimages/create', "/admin/pilgrimages/{$package->id}", '/admin/pilgrimages/operators', '/admin/trips', "/admin/trips/{$booking->id}"] as $path) {
        $this->actingAs($admin)->get($path)->assertOk();
    }

    $operatorStaff = User::factory()->staff(Role::BookingOperator)->create();
    $this->actingAs($operatorStaff)->get('/admin/trips')->assertOk();
    $this->actingAs($operatorStaff)->get("/admin/trips/{$booking->id}")->assertOk();
    $this->actingAs($operatorStaff)->get('/admin/pilgrimages')->assertForbidden();

    $support = User::factory()->staff(Role::SupportAgent)->create();
    $this->actingAs($support)->get('/admin/trips')->assertForbidden();
    $this->actingAs($support)->get('/admin/pilgrimages')->assertForbidden();

    [$partnerUser] = tourOperatorPartner();
    $this->actingAs($partnerUser)->get('/admin/trips')->assertForbidden();
});

test('the trips queue filters and the admin can review, offer and decline', function () {
    [$package, $departure] = pilgrimagePackage();
    $trips = app(TripRequestService::class);
    $first = $trips->submit(User::factory()->create(), $departure, tripPayload($departure), 'queue-1');
    $second = $trips->submit(User::factory()->create(), $departure, tripPayload($departure, ['adults' => 1, 'children' => 0, 'seniors' => 0]), 'queue-2');
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->get('/admin/trips?group=new&package='.$package->id)
        ->assertInertia(fn (Assert $page) => $page->component('admin/pilgrimages/Trips')->has('trips.data', 2)->where('counts.new', 2));

    $this->actingAs($admin)->post("/admin/trips/{$first->id}/review")->assertSessionHasNoErrors();
    expect($first->refresh()->status)->toBe(BookingStatus::UnderReview)->and($first->operator_id)->toBe($admin->id);

    $this->actingAs($admin)->post("/admin/trips/{$first->id}/offer", ['base_rupees' => 17500, 'tax_rupees' => 875])->assertSessionHasNoErrors();
    expect($first->refresh()->status)->toBe(BookingStatus::OfferIssued);

    $this->actingAs($admin)->post("/admin/trips/{$second->id}/reject", ['reason' => 'Departure is full for this date.'])->assertSessionHasNoErrors();
    expect($second->refresh()->status)->toBe(BookingStatus::Rejected);

    $this->actingAs($admin)->get('/admin/trips?group=offered')->assertInertia(fn (Assert $page) => $page->has('trips.data', 1));
});

test('admins create packages for an operator and publish only once the operator is verified', function () {
    $operator = Provider::factory()->ofType(ProviderType::TourOperator)->pending()->create(['delivery_modes' => []]);
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->post('/admin/pilgrimages', packagePayload(['provider_id' => $operator->id, 'cover_image_path' => 'images/stock/temple-towers.webp']))->assertSessionHasNoErrors();
    $package = PilgrimagePackage::query()->sole();
    expect($package->status)->toBe('draft');

    $this->actingAs($admin)->post("/admin/pilgrimages/{$package->id}/status", ['status' => 'published'])->assertSessionHasErrors('domain');

    $operator->update(['verification_status' => 'approved', 'is_published' => true, 'verified_at' => now()]);
    $this->actingAs($admin)->put("/admin/pilgrimages/operators/{$operator->id}", ['licence_number' => 'L-1', 'tax_registration' => 'GST-1', 'insurance_note' => 'Insured'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post("/admin/pilgrimages/operators/{$operator->id}/verify")->assertSessionHasNoErrors();
    $this->actingAs($admin)->post("/admin/pilgrimages/{$package->id}/status", ['status' => 'published'])->assertSessionHasNoErrors();

    expect($package->refresh()->isVisible())->toBeTrue();
});

test('the admin provider list filters tour operators and Add partner creates one', function () {
    Provider::factory()->ofType(ProviderType::TourOperator)->create(['name' => 'Kashi Yatra Co', 'delivery_modes' => []]);
    Provider::factory()->ofType(ProviderType::Priest)->create(['name' => 'Pandit Ramesh']);
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->get('/admin/providers?type=tour_operator')
        ->assertInertia(fn (Assert $page) => $page->has('providers.data', 1)->where('providers.data.0.name', 'Kashi Yatra Co')
            ->where('options.types', fn ($types) => collect($types)->contains('value', 'tour_operator')));

    $this->actingAs($admin)->post('/admin/partners', ['type' => 'tour_operator', 'name' => 'Godavari Tours', 'city_id' => null])->assertSessionHasNoErrors();
    expect(Provider::query()->where('name', 'Godavari Tours')->value('type'))->toBe(ProviderType::TourOperator);
});
