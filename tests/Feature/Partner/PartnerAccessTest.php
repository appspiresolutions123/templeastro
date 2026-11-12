<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Enums\Role;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\PartnerSubmission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

test('devotees and staff without a provider profile cannot open the partner portal', function (string $path) {
    $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
    $this->actingAs(User::factory()->staff(Role::Admin)->create())->get($path)->assertForbidden();
})->with(['/partner', '/partner/bookings', '/partner/services', '/partner/availability']);

test('guests are sent to the staff and partner sign-in', function () {
    $this->get('/partner/profile')->assertRedirect(route('login'));
});

test('partners whose portal access is disabled are refused', function () {
    [$user] = portalPartner(enabled: false);

    $this->actingAs($user)->get('/partner')->assertForbidden();
    $this->actingAs($user)->post('/partner/availability/slots', [])->assertForbidden();
});

test('partners only see bookings assigned to them', function () {
    [$user, $provider] = portalPartner();
    [, $otherProvider] = portalPartner();

    $mine = Booking::factory()->status(BookingStatus::Confirmed)->create(['assigned_provider_id' => $provider->id, 'scheduled_start' => now()->addDays(2)]);
    $theirs = Booking::factory()->status(BookingStatus::Confirmed)->create(['assigned_provider_id' => $otherProvider->id, 'scheduled_start' => now()->addDays(2)]);
    $unassigned = Booking::factory()->status(BookingStatus::Submitted)->create(['requested_provider_id' => $provider->id]);

    $this->actingAs($user)->get('/partner/bookings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('partner/bookings/Index')
            ->has('bookings', 1)
            ->where('bookings.0.id', $mine->id));

    $this->actingAs($user)->get("/partner/bookings/{$theirs->id}")->assertNotFound();
    $this->actingAs($user)->get("/partner/bookings/{$unassigned->id}")->assertNotFound();
    $this->actingAs($user)->post("/partner/bookings/{$theirs->id}/acknowledge")->assertNotFound();
});

test('partners cannot act on another partner slots or requests', function () {
    [$user] = portalPartner();
    [$otherUser, $otherProvider] = portalPartner(ProviderType::Astrologer);

    $slot = AvailabilitySlot::factory()->create(['provider_id' => $otherProvider->id]);
    $submission = PartnerSubmission::create([
        'provider_id' => $otherProvider->id, 'submitted_by' => $otherUser->id, 'subject_type' => PartnerSubmission::SUBJECT_PROFILE,
        'action' => 'update', 'data' => ['headline' => 'Theirs'], 'status' => 'pending',
    ]);

    $this->actingAs($user)->post("/partner/availability/slots/{$slot->id}/block", ['note' => 'Mine now'])->assertNotFound();
    $this->actingAs($user)->delete("/partner/availability/slots/{$slot->id}")->assertNotFound();
    $this->actingAs($user)->post("/partner/requests/{$submission->id}/withdraw")->assertNotFound();

    expect($slot->fresh())->not->toBeNull()
        ->and($submission->fresh()->status)->toBe('pending');
});
