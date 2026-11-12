<?php

use App\Enums\BookingStatus;
use App\Enums\QuoteStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PilgrimageDeparture;
use App\Models\User;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Bookings\QuoteService;
use App\Services\Pilgrimage\TripOffers;
use App\Services\Pilgrimage\TripRequestService;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

/**
 * A paid, confirmed trip for 3 seats (2 adults + 1 child) on a 10-seat departure, plus a second
 * departure of the same package.
 *
 * @return array{0: Booking, 1: User, 2: PilgrimageDeparture, 3: PilgrimageDeparture}
 */
function confirmedTripWithAlternative(int $alternativeSeats = 10): array
{
    [, $operator] = tourOperatorPartner();
    [$package, $departure] = pilgrimagePackage($operator, seats: 10);
    $alternative = PilgrimageDeparture::factory()->create([
        'pilgrimage_package_id' => $package->id,
        'departure_city_id' => $departure->departure_city_id,
        'starts_on' => now('Asia/Kolkata')->addDays(40)->toDateString(),
        'seats_total' => 10,
        'seats_left' => $alternativeSeats,
    ]);

    $devotee = User::factory()->create();
    $admin = User::factory()->staff(Role::Admin)->create();
    $booking = app(TripRequestService::class)->submit($devotee, $departure, tripPayload($departure), 'trip-move-'.$alternative->id);
    $quote = app(TripOffers::class)->issue($booking, ['base_minor' => 1500000], $admin);
    app(QuoteService::class)->accept($booking->refresh(), $quote, $devotee);
    app(BookingWorkflow::class)->transition($booking->refresh(), BookingStatus::Confirmed, null, 'Paid', [
        'scheduled_start' => $quote->starts_at,
        'scheduled_end' => $quote->ends_at,
        'confirmed_at' => now(),
    ]);

    return [$booking->refresh(), $devotee, $departure->refresh(), $alternative];
}

test('a trip reschedule moves the seats to another departure of the same package', function () {
    [$booking, $devotee, $departure, $alternative] = confirmedTripWithAlternative();
    $admin = User::factory()->staff(Role::Admin)->create();
    expect($departure->seats_left)->toBe(7);

    $this->actingAs($devotee)->get("/en/account/bookings/{$booking->id}/reschedule")
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/bookings/Reschedule')
            ->where('trip.current.id', $departure->id)
            ->where('trip.seats', 3)
            ->has('trip.departures', 1)
            ->where('trip.departures.0.id', $alternative->id)
            ->where('trip.departures.0.fits', true));

    $this->actingAs($devotee)->post("/en/account/bookings/{$booking->id}/reschedule", [
        'departure_id' => $alternative->id,
        'note' => 'Family function on the first date.',
        'confirm' => true,
        'version' => $booking->version,
    ])->assertSessionHasNoErrors();

    expect($booking->refresh()->status)->toBe(BookingStatus::RescheduleRequested)
        ->and($booking->trip->requested_departure_id)->toBe($alternative->id)
        ->and($departure->refresh()->seats_left)->toBe(7);

    $this->actingAs($admin)->get("/admin/trips/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('trip.reschedule.requested_departure.id', $alternative->id)
            ->where('trip.reschedule.can_propose', true)
            ->where('trip.reschedule.choices.0.id', $alternative->id));

    $this->actingAs($admin)->post("/admin/trips/{$booking->id}/reschedule", ['departure_id' => $alternative->id, 'notes' => 'Seats held for you.'])
        ->assertSessionHasNoErrors();

    $proposal = $booking->quotes()->where('status', QuoteStatus::Issued)->sole();
    expect($proposal->starts_at->toIso8601String())->toBe($alternative->startsAt()->toIso8601String())
        ->and($proposal->total_minor)->toBe($booking->acceptedQuote->total_minor)
        ->and($booking->trip->refresh()->proposed_departure_id)->toBe($alternative->id)
        ->and(AuditEvent::where('action', 'pilgrimage.trip_reschedule_proposed')->where('actor_id', $admin->id)->exists())->toBeTrue();

    $this->actingAs($devotee)->post("/en/account/bookings/{$booking->id}/reschedule/accept", ['quote_id' => $proposal->id])
        ->assertSessionHasNoErrors();

    $trip = $booking->trip->refresh();
    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->scheduled_start->toIso8601String())->toBe($alternative->startsAt()->toIso8601String())
        ->and($trip->pilgrimage_departure_id)->toBe($alternative->id)
        ->and($trip->requested_departure_id)->toBeNull()
        ->and($trip->proposed_departure_id)->toBeNull()
        ->and($departure->refresh()->seats_left)->toBe(10)
        ->and($alternative->refresh()->seats_left)->toBe(7);

    $audit = AuditEvent::where('action', 'pilgrimage.trip_rescheduled')->sole();
    expect($audit->actor_id)->toBe($devotee->id)
        ->and($audit->meta)->toMatchArray(['from_departure_id' => $departure->id, 'to_departure_id' => $alternative->id, 'seats' => 3, 'seats_moved' => true]);

    // Cancelling afterwards gives the seats back to the new departure.
    app(BookingWorkflow::class)->transition($booking, BookingStatus::Cancelled, null, 'Cancelled for test');
    expect($alternative->refresh()->seats_left)->toBe(10)->and($departure->refresh()->seats_left)->toBe(10);
});

test('departures without enough seats, from another package or already on the trip are refused', function () {
    [$booking, $devotee, $departure, $alternative] = confirmedTripWithAlternative(alternativeSeats: 2);
    [, $otherDeparture] = pilgrimagePackage();

    foreach ([$alternative->id, $otherDeparture->id, $departure->id] as $target) {
        $this->actingAs($devotee)->post("/en/account/bookings/{$booking->id}/reschedule", [
            'departure_id' => $target,
            'confirm' => true,
            'version' => $booking->version,
        ])->assertSessionHasErrors('domain');
    }

    $this->actingAs($devotee)->post("/en/account/bookings/{$booking->id}/reschedule", ['confirm' => true, 'version' => $booking->version])
        ->assertSessionHasErrors('departure_id');

    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->trip->requested_departure_id)->toBeNull();
});

test('accepting a proposal after the departure filled up keeps the original departure and seats', function () {
    [$booking, $devotee, $departure, $alternative] = confirmedTripWithAlternative();
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($devotee)->post("/en/account/bookings/{$booking->id}/reschedule", ['departure_id' => $alternative->id, 'confirm' => true, 'version' => $booking->version])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post("/admin/trips/{$booking->id}/reschedule", ['departure_id' => $alternative->id])->assertSessionHasNoErrors();
    $proposal = $booking->quotes()->where('status', QuoteStatus::Issued)->sole();

    $alternative->update(['seats_left' => 1]);

    $this->actingAs($devotee)->post("/en/account/bookings/{$booking->id}/reschedule/accept", ['quote_id' => $proposal->id])
        ->assertSessionHasErrors('domain');

    $trip = $booking->trip->refresh();
    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($proposal->refresh()->status)->toBe(QuoteStatus::Expired)
        ->and($trip->pilgrimage_departure_id)->toBe($departure->id)
        ->and($trip->proposed_departure_id)->toBeNull()
        ->and($departure->refresh()->seats_left)->toBe(7)
        ->and($alternative->refresh()->seats_left)->toBe(1)
        ->and(AuditEvent::where('action', 'pilgrimage.trip_rescheduled')->exists())->toBeFalse();
});

test('the team cannot propose a full departure and trips skip the generic time proposal', function () {
    [$booking, $devotee, , $alternative] = confirmedTripWithAlternative();
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->post("/admin/trips/{$booking->id}/reschedule", ['departure_id' => $alternative->id])->assertSessionHasErrors('domain');

    $this->actingAs($devotee)->post("/en/account/bookings/{$booking->id}/reschedule", ['departure_id' => $alternative->id, 'confirm' => true, 'version' => $booking->version])->assertSessionHasNoErrors();
    $alternative->update(['seats_left' => 2]);

    $this->actingAs($admin)->post("/admin/trips/{$booking->id}/reschedule", ['departure_id' => $alternative->id])->assertSessionHasErrors('domain');
    $this->actingAs($admin)->post("/admin/bookings/{$booking->id}/reschedule", [
        'version' => $booking->refresh()->version,
        'starts_on' => now('Asia/Kolkata')->addDays(30)->toDateString(),
        'starts_time' => '06:00',
    ])->assertSessionHasErrors('domain');

    expect($booking->quotes()->where('status', QuoteStatus::Issued)->exists())->toBeFalse();
});
