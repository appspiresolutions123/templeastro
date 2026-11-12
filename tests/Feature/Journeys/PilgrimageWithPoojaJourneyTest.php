<?php

use App\Enums\BookingStatus;
use App\Enums\ServiceDomain;
use App\Models\Booking;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Services\Pilgrimage\PilgrimagePackages;
use Database\Seeders\ContentTempleSeeder;
use Database\Seeders\PilgrimageSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedJourneyWorld([ContentTempleSeeder::class, PilgrimageSeeder::class]);
});

test('a family trip with a pooja at the destination temple is offered, paid, seated and handed to staff for a priest', function () {
    $devotee = demoUser('meera');
    $travel = demoUser('travel');
    $admin = demoUser('admin');
    $operator = demoUser('operator');
    $package = PilgrimagePackage::query()->where('slug', 'tirupati-tirumala-2n-3d-from-hyderabad')->firstOrFail();
    expect($package->provider_id)->toBe($travel->provider->id);

    // 1. The family picks an open departure and a pooja offered at one of the temples on the trip.
    $props = pageProps($this->get("/en/pilgrimages/{$package->slug}")->assertOk());
    $option = collect($props['poojaOptions'])->first(fn (array $option) => $option['services'] !== [] && $option['services'][0]['priests'] !== []);
    expect($option)->not->toBeNull();

    $departure = PilgrimageDeparture::query()
        ->where('pilgrimage_package_id', $package->id)
        ->where('status', 'open')
        ->where('seats_left', '>=', 3)
        ->where('starts_on', '>', now()->addHours(PilgrimagePackages::LEAD_TIME_HOURS + 24)->toDateString())
        ->orderBy('starts_on')
        ->firstOrFail();
    $seatsBefore = $departure->seats_left;
    $service = $option['services'][0];
    $priestId = $service['priests'][0]['id'];

    $this->actingAs($devotee)->post("/en/pilgrimages/{$package->slug}/request", [
        'departure_id' => $departure->id,
        'adults' => 2,
        'children' => 1,
        'seniors' => 0,
        'needs' => [],
        'travellers' => [['name' => 'Meera Krishnan', 'age' => 41], ['name' => 'Arjun Krishnan', 'age' => 44], ['name' => 'Diya Krishnan', 'age' => 9]],
        'contact_name' => 'Meera Krishnan',
        'contact_phone' => '+91 90000 11122',
        'notes' => 'Vegetarian meals please.',
        'pooja' => ['temple_id' => $option['temple_id'], 'service_id' => $service['id'], 'provider_id' => $priestId, 'day' => 2, 'gotra' => 'Kashyapa'],
        'consent' => true,
        'submission_key' => (string) Str::ulid(),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $trip = Booking::query()->where('user_id', $devotee->id)->where('domain', ServiceDomain::Pilgrimage)->latest()->firstOrFail();
    $pooja = Booking::query()->findOrFail($trip->trip->pooja_booking_id);
    expect($trip->status)->toBe(BookingStatus::Submitted)
        ->and($pooja->status)->toBe(BookingStatus::Submitted)
        ->and($pooja->requested_provider_id)->toBe($priestId)
        ->and(bookingTemplates($trip))->toBe(['request_received'])
        ->and(bookingTemplates($pooja))->toBe(['request_received']);

    // 2. The tour operator (travel@) sees the request and sends an exact offer: 2 adults + 1 child.
    $this->actingAs($travel)->get('/partner/trips')->assertOk()->assertSee($trip->reference);
    $this->get("/partner/trips/{$trip->id}")->assertOk();
    $this->post("/partner/trips/{$trip->id}/offer", ['base_rupees' => 16000, 'tax_rupees' => 800, 'notes' => 'Twin sharing with one extra bed.'])
        ->assertSessionHasNoErrors();

    $trip->refresh();
    expect($trip->status)->toBe(BookingStatus::OfferIssued)
        ->and($trip->openQuote()->total_minor)->toBe(1680000)
        ->and(bookingTemplates($trip))->toBe(['request_received', 'offer_issued']);

    // 3. The family accepts and pays; the booking is confirmed and three seats are taken.
    $this->actingAs($devotee)->get("/en/checkout/{$trip->id}")->assertInertia(fn (Assert $page) => $page->where('state', 'offer'));
    payOpenOffer($trip);

    $trip->refresh();
    expect($trip->status)->toBe(BookingStatus::Confirmed)
        ->and($trip->assigned_provider_id)->toBe($travel->provider->id)
        ->and($departure->refresh()->seats_left)->toBe($seatsBefore - 3)
        ->and(bookingTemplates($trip))->toContain('booking_confirmed');

    $this->actingAs($travel)->get("/partner/trips/{$trip->id}")
        ->assertInertia(fn (Assert $page) => $page->where('trip.has_pooja', true));

    // 4. The admin trips queue shows the paid trip with its linked pooja.
    $this->actingAs($admin)->get('/admin/trips')
        ->assertInertia(fn (Assert $page) => $page->where('trips.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['reference'] === $trip->reference && $row['pooja']['reference'] === $pooja->reference)));
    $this->get("/admin/trips/{$trip->id}")
        ->assertInertia(fn (Assert $page) => $page->where('trip.pooja_detail.reference', $pooja->reference));

    // 5. The linked pooja waits in the bookings queue for staff to assign the priest.
    $this->actingAs($operator)->get('/admin/bookings')->assertOk()->assertSee($pooja->reference);
    $this->get("/admin/bookings/{$pooja->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('booking.requested_provider.id', $priestId)
            ->where('linkedTrip.reference', $trip->reference)
            ->where('offerOptions.providers.0.id', $priestId)
            ->where('offerOptions.providers.0.serves_city', true)
            ->where('offerOptions.providers', fn ($providers) => collect($providers)->contains('serves_city', false)));

    $poojaDay = $departure->starts_on->copy()->addDay()->toDateString();
    $this->post("/admin/bookings/{$pooja->id}/offer", [
        'version' => $pooja->fresh()->version,
        'provider_id' => $priestId,
        'starts_on' => $poojaDay,
        'starts_time' => '07:00',
        'base' => 2500,
        'expires_in_hours' => 48,
    ])->assertSessionHasNoErrors();

    $pooja->refresh();
    expect($pooja->status)->toBe(BookingStatus::OfferIssued)
        ->and($pooja->openQuote()->provider_id)->toBe($priestId);
});
