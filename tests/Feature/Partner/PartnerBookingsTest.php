<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Enums\ScanStatus;
use App\Enums\ServiceDomain;
use App\Models\Attachment;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Service;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

/**
 * A home pooja booking assigned to the provider.
 *
 * @param  array<string, mixed>  $attributes
 */
function portalHomeBooking(Provider $provider, BookingStatus $status, array $attributes = []): Booking
{
    return Booking::factory()->status($status)->create([
        'service_id' => Service::factory()->inDomain(ServiceDomain::Pooja)->create()->id,
        'assigned_provider_id' => $provider->id,
        'mode' => 'home',
        'contact_name' => 'Lakshmi Prasanna Rao',
        'contact_phone' => '+91 90000 12345',
        'address' => '12-4 Temple Street, Ameerpet',
        'postcode' => '500016',
        'participants' => [['name' => 'Lakshmi', 'relation' => 'Self', 'gotra' => 'Kashyapa']],
        'intake' => ['purpose' => 'Gruhapravesam', 'notes' => 'Bring kalasam'],
        'scheduled_start' => now()->addDays(2),
        'scheduled_end' => now()->addDays(2)->addHours(2),
        ...$attributes,
    ]);
}

test('a confirmed booking shows the least data needed and never contact or payment details', function () {
    [$user, $provider] = portalPartner();
    $booking = portalHomeBooking($provider, BookingStatus::Confirmed);

    $this->actingAs($user)->get("/partner/bookings/{$booking->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('partner/bookings/Show')
            ->where('booking.contact_first_name', 'Lakshmi')
            ->where('booking.address', '12-4 Temple Street, Ameerpet')
            ->where('booking.participants', [['name' => 'Lakshmi', 'gotra' => 'Kashyapa']])
            ->where('booking.intake.0.value', 'Gruhapravesam')
            ->missing('booking.contact_phone')
            ->missing('booking.email')
            ->missing('booking.payments'))
        ->assertDontSee('90000 12345')
        ->assertDontSee($booking->user->email)
        ->assertDontSee('Prasanna');

    expect(AuditEvent::where('action', 'partner.booking_viewed')->exists())->toBeTrue();
});

test('the venue address appears only within 72 hours of the start', function () {
    [$user, $provider] = portalPartner();
    $booking = portalHomeBooking($provider, BookingStatus::Confirmed, ['scheduled_start' => now()->addDays(5), 'scheduled_end' => now()->addDays(5)->addHours(2)]);

    $this->actingAs($user)->get("/partner/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('booking.address', null)->where('booking.postcode', null)->whereType('booking.address_hidden_reason', 'string'))
        ->assertDontSee('Temple Street');
});

test('bookings that are not yet confirmed share no personal details', function () {
    [$user, $provider] = portalPartner();
    $booking = portalHomeBooking($provider, BookingStatus::OfferIssued);

    $this->actingAs($user)->get("/partner/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('booking.details_shared', false)
            ->where('booking.contact_first_name', null)
            ->where('booking.address', null)
            ->where('booking.participants', [])
            ->where('booking.can_acknowledge', false))
        ->assertDontSee('Kashyapa');
});

test('astrology bookings share birth details and questions after confirmation', function () {
    [$user, $provider] = portalPartner(ProviderType::Astrologer);
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create([
        'service_id' => Service::factory()->inDomain(ServiceDomain::Astrology)->create()->id,
        'assigned_provider_id' => $provider->id,
        'mode' => 'online',
        'meeting_url' => 'https://meet.example.test/abc',
        'participants' => [['name' => 'Ravi', 'birth_date' => '1990-04-12', 'birth_time' => '05:40', 'birth_time_certainty' => 'exact', 'birth_place' => 'Guntur', 'birth_timezone' => 'Asia/Kolkata']],
        'intake' => ['goal' => 'Career', 'questions' => ['Is this a good year to change jobs?']],
        'scheduled_start' => now()->addDays(3),
    ]);

    $this->actingAs($user)->get("/partner/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('booking.birth_details.birth_place', 'Guntur')
            ->where('booking.questions', ['Is this a good year to change jobs?'])
            ->where('booking.meeting_url', 'https://meet.example.test/abc')
            ->where('booking.address', null));
});

test('partners acknowledge confirmed assignments once, with an internal booking event', function () {
    [$user, $provider] = portalPartner();
    $booking = portalHomeBooking($provider, BookingStatus::Confirmed);
    $pending = portalHomeBooking($provider, BookingStatus::UnderReview);

    $this->actingAs($user)->post("/partner/bookings/{$booking->id}/acknowledge")->assertSessionHasNoErrors();

    $booking->refresh();
    $event = $booking->events()->where('type', 'provider_acknowledged')->sole();
    expect($booking->provider_acknowledged_at)->not->toBeNull()
        ->and($event->visibility)->toBe('internal')
        ->and($event->meta)->toBe(['provider_id' => $provider->id, 'channel' => 'portal'])
        ->and(AuditEvent::where('action', 'partner.booking_acknowledged')->exists())->toBeTrue();

    $this->actingAs($user)->post("/partner/bookings/{$booking->id}/acknowledge")->assertSessionHasErrors('domain');
    $this->actingAs($user)->post("/partner/bookings/{$pending->id}/acknowledge")->assertSessionHasErrors('domain');

    expect($pending->fresh()->provider_acknowledged_at)->toBeNull();
});

test('the assigned partner can download clean floor plans of confirmed Vastu bookings', function () {
    Storage::fake('local');
    [$user, $provider] = portalPartner(ProviderType::VastuExpert);
    [$otherUser] = portalPartner(ProviderType::VastuExpert);
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create([
        'service_id' => Service::factory()->inDomain(ServiceDomain::Vastu)->create()->id,
        'assigned_provider_id' => $provider->id,
        'scheduled_start' => now()->addDays(3),
    ]);
    Storage::disk('local')->put('attachments/plan/file', '%PDF-1.4 plan');
    $plan = Attachment::create([
        'booking_id' => $booking->id, 'user_id' => $booking->user_id, 'kind' => 'floor_plan', 'disk' => 'local', 'path' => 'attachments/plan/file',
        'original_name' => 'plan.pdf', 'mime' => 'application/pdf', 'size' => 13, 'scan_status' => ScanStatus::Clean, 'uploaded_by' => $booking->user_id,
    ]);
    $quarantined = Attachment::create([
        'booking_id' => $booking->id, 'user_id' => $booking->user_id, 'kind' => 'floor_plan', 'disk' => 'local', 'path' => 'attachments/bad/file',
        'original_name' => 'bad.pdf', 'mime' => 'application/pdf', 'size' => 13, 'scan_status' => ScanStatus::Rejected, 'uploaded_by' => $booking->user_id,
    ]);

    $this->actingAs($user)->get("/partner/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->has('booking.floor_plans', 1)->where('booking.floor_plans.0.name', 'plan.pdf'));

    $url = URL::temporarySignedRoute('attachments.download', now()->addMinutes(10), ['attachment' => $plan->id]);
    $this->actingAs($user)->get($url)->assertOk();
    $this->actingAs($otherUser)->get($url)->assertNotFound();
    $this->actingAs($user)->get(URL::temporarySignedRoute('attachments.download', now()->addMinutes(10), ['attachment' => $quarantined->id]))->assertNotFound();

    expect(AuditEvent::where('action', 'attachment.downloaded')->where('actor_id', $user->id)->count())->toBe(1);

    $booking->update(['status' => BookingStatus::Completed]);
    $this->actingAs($user)->get($url)->assertNotFound();
});
