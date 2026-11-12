<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\PilgrimageDeparture;
use App\Models\User;
use App\Services\Partners\PartnerSubmissions;
use App\Services\Pilgrimage\TripRequestService;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';
require_once __DIR__.'/../Partner/Support.php';

beforeEach(fn () => $this->withoutVite());

test('tour operators get packages, departures and trips instead of services, prices and availability', function () {
    [$user] = tourOperatorPartner();

    $this->actingAs($user)->get('/partner')->assertOk()->assertInertia(fn (Assert $page) => $page->component('partner/pilgrimage/Dashboard'));

    foreach (['/partner/packages', '/partner/packages/create', '/partner/departures', '/partner/trips'] as $path) {
        $this->actingAs($user)->get($path)->assertOk();
    }

    foreach (['/partner/services', '/partner/prices', '/partner/availability'] as $path) {
        $this->actingAs($user)->get($path)->assertNotFound();
    }
});

test('pandits and other service partners cannot open operator pages', function () {
    [$user] = portalPartner(ProviderType::Priest);

    foreach (['/partner/packages', '/partner/departures', '/partner/trips'] as $path) {
        $this->actingAs($user)->get($path)->assertNotFound();
    }

    $this->actingAs($user)->get('/partner/services')->assertOk();
});

test('operators cannot propose catalog services through the submission service', function () {
    [$user, $operator] = tourOperatorPartner();

    expect(fn () => app(PartnerSubmissions::class)->submit($operator, $user, 'service', null, 'create', ['title' => 'x']))
        ->toThrow(DomainRuleException::class);
});

test('operators record compliance details and editing a verified detail clears the verification', function () {
    [$user, $operator] = tourOperatorPartner();

    expect($operator->operatorProfile->isVerified())->toBeTrue();

    $this->actingAs($user)->put('/partner/compliance', [
        'licence_number' => 'NEW-LICENCE-1',
        'tax_registration' => $operator->operatorProfile->tax_registration,
        'insurance_note' => $operator->operatorProfile->insurance_note,
    ])->assertSessionHasNoErrors();

    expect($operator->operatorProfile->refresh()->verified_at)->toBeNull()
        ->and(AuditEvent::query()->where('action', 'pilgrimage.operator_compliance_updated')->exists())->toBeTrue();
});

test('departure changes are immediate, audited and never release seats taken by confirmed travellers', function () {
    [$user, $operator] = tourOperatorPartner();
    [$package, $departure] = pilgrimagePackage($operator, seats: 20);

    $this->actingAs($user)->post('/partner/departures', [
        'package_id' => $package->id,
        'starts_on' => now()->addDays(40)->toDateString(),
        'reporting_time' => '05:30',
        'seats_total' => 25,
    ])->assertSessionHasNoErrors();

    $created = PilgrimageDeparture::query()->where('pilgrimage_package_id', $package->id)->latest('id')->first();
    expect($created->seats_left)->toBe(25)->and($created->reporting_time)->toBe('05:30');

    $devotee = User::factory()->create();
    $booking = app(TripRequestService::class)->submit($devotee, $departure, tripPayload($departure), 'trip-1');
    $booking->trip->forceFill(['seats_committed_at' => now()])->save();
    $departure->update(['seats_left' => 17]);

    $this->actingAs($user)->put("/partner/departures/{$departure->id}", ['seats_total' => 2])->assertSessionHasErrors('domain');
    $this->actingAs($user)->put("/partner/departures/{$departure->id}", ['seats_total' => 30])->assertSessionHasNoErrors();

    expect($departure->refresh()->seats_total)->toBe(30)->and($departure->seats_left)->toBe(27)
        ->and(AuditEvent::query()->where('action', 'pilgrimage.departure_updated')->exists())->toBeTrue();
});

test('operators cannot touch departures of another operator', function () {
    [$user] = tourOperatorPartner();
    [, $departure] = pilgrimagePackage();

    $this->actingAs($user)->put("/partner/departures/{$departure->id}", ['seats_total' => 5])->assertNotFound();
});

test('operators see trip requests with the least data: no names or phone before confirmation', function () {
    [$user, $operator] = tourOperatorPartner();
    [, $departure] = pilgrimagePackage($operator);
    $booking = app(TripRequestService::class)->submit(User::factory()->create(), $departure, tripPayload($departure), 'trip-least');

    $this->actingAs($user)->get("/partner/trips/{$booking->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('partner/pilgrimage/TripShow')
            ->where('trip.adults', 2)
            ->where('trip.children', 1)
            ->where('trip.details_shared', false)
            ->where('trip.travellers', [])
            ->where('trip.contact_phone', null)
            ->where('trip.contact_first_name', null)
            ->missing('trip.contact_email')
            ->missing('trip.payments'));

    $booking->forceFill(['status' => BookingStatus::Confirmed])->save();

    $this->actingAs($user)->get("/partner/trips/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('trip.details_shared', true)
            ->where('trip.contact_first_name', 'Ravi')
            ->has('trip.travellers', 2)
            ->where('trip.contact_phone', null));

    [$other] = tourOperatorPartner();
    $this->actingAs($other)->get("/partner/trips/{$booking->id}")->assertNotFound();
});

test('operators acknowledge confirmed trips once', function () {
    [$user, $operator] = tourOperatorPartner();
    [, $departure] = pilgrimagePackage($operator);
    $booking = app(TripRequestService::class)->submit(User::factory()->create(), $departure, tripPayload($departure), 'trip-ack');

    $this->actingAs($user)->post("/partner/trips/{$booking->id}/acknowledge")->assertSessionHasErrors('domain');

    $booking->forceFill(['status' => BookingStatus::Confirmed])->save();
    $this->actingAs($user)->post("/partner/trips/{$booking->id}/acknowledge")->assertSessionHasNoErrors();

    expect($booking->refresh()->provider_acknowledged_at)->not->toBeNull();
});
