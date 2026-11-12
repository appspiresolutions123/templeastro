<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Models\Booking;
use App\Models\City;
use App\Models\PaymentAttempt;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Temple;
use App\Models\User;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Payments\SandboxGateway;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    $this->withoutVite();
    Setting::create(['group' => 'feature', 'key' => 'feature.paid_checkout', 'value' => true]);
});

/**
 * A temple town with a published pooja and a priest who serves it.
 *
 * @return array{0: Temple, 1: Service, 2: Provider}
 */
function poojaTown(): array
{
    $city = City::factory()->create();
    $temple = Temple::factory()->create(['city_id' => $city->id]);
    $service = Service::factory()->inDomain(ServiceDomain::Pooja)->create(['status' => 'published', 'lead_time_hours' => 24, 'delivery_modes' => ['home', 'on_site']]);
    $priest = Provider::factory()->ofType(ProviderType::Priest)->create(['city_id' => $city->id, 'service_city_ids' => [$city->id]]);
    $priest->services()->attach($service->id);

    return [$temple, $service, $priest];
}

function capture(PaymentAttempt $attempt): void
{
    $raw = (string) json_encode(['event_id' => 'evt_'.$attempt->id, 'type' => 'payment.captured', 'payload' => ['order_id' => $attempt->gateway_order_id, 'payment_id' => 'pay_'.$attempt->id, 'method' => 'upi']]);

    test()->call('POST', '/webhooks/payments/sandbox', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SANDBOX_SIGNATURE' => SandboxGateway::sign($raw),
    ], $raw)->assertOk();
}

test('a devotee requests a trip with a pooja, the operator sends an exact offer, and payment confirms seats', function () {
    [$temple, $service, $priest] = poojaTown();
    [$operatorUser, $operator] = tourOperatorPartner();
    [$package, $departure] = pilgrimagePackage($operator, [$temple], seats: 10);
    $devotee = User::factory()->create();

    $this->get("/en/pilgrimages/{$package->slug}")->assertInertia(fn (Assert $page) => $page
        ->where('poojaOptions.0.temple_id', $temple->id)
        ->where('poojaOptions.0.services.0.id', $service->id)
        ->where('poojaOptions.0.services.0.priests.0.id', $priest->id));

    $this->actingAs($devotee)->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure, [
        'submission_key' => 'trip-combined',
        'pooja' => ['temple_id' => $temple->id, 'service_id' => $service->id, 'provider_id' => $priest->id, 'day' => 2, 'gotra' => 'Kashyapa'],
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $trip = Booking::query()->where('submission_key', 'trip-combined')->sole();
    $pooja = Booking::query()->where('submission_key', 'trip-combined-pooja')->sole();

    expect($trip->domain)->toBe(ServiceDomain::Pilgrimage)
        ->and($trip->status)->toBe(BookingStatus::Submitted)
        ->and($trip->service_id)->toBe($package->service_id)
        ->and($trip->requested_provider_id)->toBe($operator->id)
        ->and($trip->trip->adults)->toBe(2)
        ->and($trip->trip->pooja_booking_id)->toBe($pooja->id)
        ->and($pooja->service_id)->toBe($service->id)
        ->and($pooja->requested_provider_id)->toBe($priest->id)
        ->and($pooja->preferred_date->toDateString())->toBe($departure->starts_on->copy()->addDay()->toDateString())
        ->and($pooja->status)->toBe(BookingStatus::Submitted);

    $this->actingAs($devotee)->get("/en/account/bookings/{$trip->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('trip.role', 'trip')->where('trip.linked.reference', $pooja->reference));
    $this->actingAs($devotee)->get("/en/account/bookings/{$pooja->id}")
        ->assertInertia(fn (Assert $page) => $page->where('trip.role', 'pooja')->where('trip.linked.reference', $trip->reference));

    // Operator sends the exact offer from the portal: 2 adults × 6,500 + 1 child × 4,500 = 17,500 + 5% GST.
    $this->actingAs($operatorUser)->post("/partner/trips/{$trip->id}/offer", [
        'base_rupees' => 17500,
        'tax_rupees' => 875,
        'notes' => 'Twin sharing',
    ])->assertSessionHasNoErrors();

    $trip->refresh();
    $quote = $trip->openQuote();
    expect($trip->status)->toBe(BookingStatus::OfferIssued)
        ->and($quote->total_minor)->toBe(1837500)
        ->and($quote->provider_id)->toBe($operator->id)
        ->and($quote->starts_at->toIso8601String())->toBe($departure->startsAt()->toIso8601String());

    // Devotee accepts and pays through the shared checkout.
    $this->actingAs($devotee)->post("/en/checkout/{$trip->id}", ['quote_id' => $quote->id, 'accept' => true])->assertRedirect();
    expect($trip->refresh()->status)->toBe(BookingStatus::AwaitingPayment);

    capture($trip->payments()->firstOrFail());

    expect($trip->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($trip->assigned_provider_id)->toBe($operator->id)
        ->and($departure->refresh()->seats_left)->toBe(7)
        ->and($trip->trip->refresh()->seats_committed_at)->not->toBeNull();

    // A cancellation gives the seats back.
    app(BookingWorkflow::class)->transition($trip, BookingStatus::Cancelled, null, 'Cancelled for test');
    expect($departure->refresh()->seats_left)->toBe(10);
});

test('accepting an offer is refused when the departure no longer has enough seats', function () {
    [$operatorUser, $operator] = tourOperatorPartner();
    [$package, $departure] = pilgrimagePackage($operator, seats: 5);
    $devotee = User::factory()->create();

    $this->actingAs($devotee)->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure, ['submission_key' => 'trip-seats']))->assertSessionHasNoErrors();
    $trip = Booking::query()->where('submission_key', 'trip-seats')->sole();

    $this->actingAs($operatorUser)->post("/partner/trips/{$trip->id}/offer", ['base_rupees' => 10000])->assertSessionHasNoErrors();
    $departure->update(['seats_left' => 2]);

    $this->actingAs($devotee)->post("/en/checkout/{$trip->id}", ['quote_id' => $trip->refresh()->openQuote()->id, 'accept' => true]);

    expect($trip->refresh()->status)->toBe(BookingStatus::OfferIssued);
});

test('a trip request needs enough seats, an open departure and a signed-in devotee', function () {
    [$package, $departure] = pilgrimagePackage(seats: 2);

    $this->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure))->assertRedirect();

    $devotee = User::factory()->create();
    $this->actingAs($devotee)->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure))->assertSessionHasErrors('domain');

    $departure->update(['seats_left' => 10, 'seats_total' => 10, 'status' => 'closed']);
    $this->actingAs($devotee)->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure))->assertSessionHasErrors('domain');

    $departure->update(['status' => 'open']);
    $this->actingAs($devotee)->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure, ['consent' => false]))->assertSessionHasErrors('consent');

    expect(Booking::count())->toBe(0);
});

test('a trip pooja is requested on site at the temple even when the service is usually done at home', function () {
    [$temple, $service, $priest] = poojaTown();
    $service->update(['delivery_modes' => ['home']]);
    [, $operator] = tourOperatorPartner();
    [$package, $departure] = pilgrimagePackage($operator, [$temple], seats: 10);

    $this->actingAs(User::factory()->create())->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure, [
        'submission_key' => 'trip-venue-temple',
        'pooja' => ['temple_id' => $temple->id, 'service_id' => $service->id, 'day' => 1],
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $pooja = Booking::query()->where('submission_key', 'trip-venue-temple-pooja')->sole();

    expect($pooja->mode)->toBe('on_site')
        ->and($pooja->address)->toContain($temple->name)
        ->and($pooja->intake['venue'])->toContain($temple->name)
        ->and($pooja->intake['venue'])->toContain('At or near');
});

test('a trip pooja can be requested where the group stays, and an unknown venue is rejected', function () {
    [$temple, $service] = poojaTown();
    [, $operator] = tourOperatorPartner();
    [$package, $departure] = pilgrimagePackage($operator, [$temple], seats: 10);
    $devotee = User::factory()->create();

    $this->actingAs($devotee)->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure, [
        'submission_key' => 'trip-venue-bad',
        'pooja' => ['temple_id' => $temple->id, 'service_id' => $service->id, 'venue' => 'home'],
    ]))->assertSessionHasErrors('pooja.venue');

    $this->actingAs($devotee)->post("/en/pilgrimages/{$package->slug}/request", tripPayload($departure, [
        'submission_key' => 'trip-venue-stay',
        'pooja' => ['temple_id' => $temple->id, 'service_id' => $service->id, 'venue' => 'stay'],
    ]))->assertSessionHasNoErrors();

    $pooja = Booking::query()->where('submission_key', 'trip-venue-stay-pooja')->sole();

    expect($pooja->mode)->toBe('on_site')
        ->and($pooja->address)->toContain('stays near')
        ->and($pooja->intake['venue'])->toContain('Where the group stays near');
});
