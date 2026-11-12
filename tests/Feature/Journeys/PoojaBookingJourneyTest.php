<?php

use App\Enums\BookingStatus;
use App\Enums\ReviewStatus;
use App\Enums\SlotStatus;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\City;
use App\Models\NotificationLog;
use App\Models\Review;
use App\Models\Service;
use App\Services\Reviews\ReviewService;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedJourneyWorld();
});

test('a home pooja goes from request to a moderated public review across devotee, staff and pandit', function () {
    $devotee = demoUser('devotee');
    $operator = demoUser('operator');
    $support = demoUser('support');
    $panditUser = demoUser('pandit');
    $pandit = $panditUser->provider;
    $service = Service::query()->where('slug', 'ganapathi-homam')->firstOrFail();
    $hyderabad = City::query()->where('slug', 'hyderabad')->firstOrFail();

    // The pandit is listed on the pooja and can be pre-selected from the public pages.
    $this->get('/en/poojas/ganapathi-homam')->assertOk();
    $this->get("/en/priests/{$pandit->slug}")->assertOk();

    // 1. Devotee requests a home pooja in Hyderabad with the pandit pre-selected.
    $this->actingAs($devotee)->get("/en/book/{$service->id}/details?provider={$pandit->id}")->assertOk();
    $this->post("/en/book/{$service->id}/details", [
        'mode' => 'home',
        'contact_name' => 'Ananya Sharma',
        'contact_phone' => '+91 98480 12345',
        'language' => $service->languages[0] ?? 'Telugu',
        'city_id' => $hyderabad->id,
        'postcode' => '500032',
        'address' => 'Flat 402, Lotus Residency, Madhapur',
        'participants' => [['name' => 'Ananya Sharma', 'relation' => 'Self', 'gotra' => 'Bharadwaja', 'gotra_unknown' => false]],
        'purpose' => 'New business',
    ])->assertSessionHasNoErrors()->assertRedirect("/en/book/{$service->id}/schedule");

    $slot = AvailabilitySlot::query()
        ->where('provider_id', $pandit->id)
        ->where('status', SlotStatus::Open)
        ->where('starts_at', '>', now()->addDays(6))
        ->orderBy('starts_at')
        ->firstOrFail();
    $preferredDate = $slot->starts_at->copy()->setTimezone('Asia/Kolkata')->toDateString();

    $this->get("/en/book/{$service->id}/schedule")
        ->assertInertia(fn (Assert $page) => $page->component('booking/Schedule')->where('schedule.requested_provider_id', $pandit->id));
    $this->post("/en/book/{$service->id}/schedule", [
        'preferred_date' => $preferredDate,
        'preferred_window' => 'morning',
        'requested_provider_id' => $pandit->id,
    ])->assertSessionHasNoErrors()->assertRedirect("/en/book/{$service->id}/review");

    $key = pageProps($this->get("/en/book/{$service->id}/review"))['submissionKey'];
    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true, 'participant_permission' => true])
        ->assertSessionHasNoErrors();

    $booking = Booking::query()->where('user_id', $devotee->id)->where('service_id', $service->id)->latest()->firstOrFail();
    expect($booking->status)->toBe(BookingStatus::Submitted)
        ->and($booking->requested_provider_id)->toBe($pandit->id)
        ->and(bookingTemplates($booking))->toBe(['request_received']);

    // 2. A booking operator sees it in the queue, takes it and starts the review.
    $this->actingAs($operator)->get('/admin/bookings')->assertOk()->assertSee($booking->reference);
    $this->get("/admin/bookings/{$booking->id}")->assertOk();
    $this->post("/admin/bookings/{$booking->id}/assign", ['operator_id' => $operator->id, 'version' => $booking->fresh()->version])
        ->assertSessionHasNoErrors();
    $this->post("/admin/bookings/{$booking->id}/review", ['version' => $booking->fresh()->version])->assertSessionHasNoErrors();

    // 3. The operator assigns the pandit through an exact offer on his open slot.
    $this->post("/admin/bookings/{$booking->id}/offer", [
        'version' => $booking->fresh()->version,
        'provider_id' => $pandit->id,
        'slot_id' => $slot->id,
        'mode' => 'home',
        'base' => 5100,
        'materials' => 600,
        'travel' => 300,
        'expires_in_hours' => 48,
        'notes' => 'Includes the full homam kit.',
    ])->assertSessionHasNoErrors();

    $booking->refresh();
    expect($booking->status)->toBe(BookingStatus::OfferIssued)
        ->and($booking->openQuote()->total_minor)->toBe(600000)
        ->and(bookingTemplates($booking))->toBe(['request_received', 'offer_issued']);

    // Nothing reaches the pandit before the devotee pays.
    $this->actingAs($panditUser)->get("/partner/bookings/{$booking->id}")->assertNotFound();

    // 4. The devotee sees the offer, accepts and pays through the sandbox gateway.
    $this->actingAs($devotee)->get("/en/checkout/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->component('booking/Checkout')->where('state', 'offer')->where('quote.total_minor', 600000));
    payOpenOffer($booking);

    $booking->refresh();
    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->assigned_provider_id)->toBe($pandit->id)
        ->and($booking->scheduled_start->equalTo($slot->starts_at))->toBeTrue()
        ->and(bookingTemplates($booking))->toBe(['request_received', 'offer_issued', 'booking_confirmed', 'provider_assignment']);

    $assignment = NotificationLog::query()->where('booking_id', $booking->id)->where('template', 'provider_assignment')->sole();
    expect($assignment->user_id)->toBeNull()
        ->and($assignment->body)->toContain($booking->reference)
        ->and($assignment->body)->not->toContain('Lotus Residency');

    // The devotee's dev inbox and the admin outbox both show the notices.
    $inbox = pageProps($this->actingAs($devotee)->get('/en/account/dev-inbox'))['messages'];
    expect(collect($inbox)->pluck('template_label')->all())->toContain('Booking confirmed', 'Offer issued', 'Request received');
    $this->actingAs(demoUser('admin'))->get('/admin/outbox?q='.$booking->reference)->assertOk();

    // 5. The pandit sees the confirmed booking and acknowledges it; the address stays hidden until 72 hours before.
    $this->actingAs($panditUser)->get('/partner')->assertOk();
    $this->get('/partner/bookings?tab=action')
        ->assertInertia(fn (Assert $page) => $page->where('bookings.0.reference', $booking->reference)->where('bookings.0.can_acknowledge', true));
    $this->get("/partner/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('booking.details_shared', true)
            ->where('booking.address', null)
            ->whereNot('booking.address_hidden_reason', null));
    $this->post("/partner/bookings/{$booking->id}/acknowledge")->assertSessionHasNoErrors();
    expect($booking->fresh()->provider_acknowledged_at)->not->toBeNull();

    $this->travelTo($slot->starts_at->copy()->subHours(48));
    $this->get("/partner/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('booking.address', 'Flat 402, Lotus Residency, Madhapur'));

    // 6. Completion cannot be recorded before the pooja; afterwards staff marks it completed with evidence.
    $this->actingAs($operator)->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('actions.complete', false));
    $this->post("/admin/bookings/{$booking->id}/complete", [
        'version' => $booking->fresh()->version,
        'evidence_method' => 'provider_call',
        'note' => 'Marked too early by mistake.',
    ])->assertSessionHas('error_code', 'NOT_STARTED');

    $this->travelTo($slot->ends_at->copy()->addHour());
    $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('actions.complete', true));
    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/complete", [
        'version' => $booking->fresh()->version,
        'evidence_method' => 'provider_call',
        'note' => 'Pandit called after the homam; family confirmed.',
    ])->assertSessionHasNoErrors();

    $booking->refresh();
    expect($booking->status)->toBe(BookingStatus::Completed)
        ->and($booking->completion_evidence['method'])->toBe('provider_call')
        ->and(bookingTemplates($booking))->toContain('booking_completed');

    // 7. The devotee writes a review, which stays private until moderated.
    $this->actingAs($devotee)->get("/en/account/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('reviewEligibility.can_create', true));
    $this->post("/en/account/bookings/{$booking->id}/review", [
        'rating' => 5,
        'title' => 'Calm and thorough homam',
        'body' => 'Panditji explained every step of the homam in Telugu and finished on time.',
        'confirm' => true,
    ])->assertSessionHasNoErrors();

    $review = Review::query()->where('booking_id', $booking->id)->sole();
    expect($review->status)->toBe(ReviewStatus::Pending)
        ->and($review->provider_id)->toBe($pandit->id);
    $this->get("/en/priests/{$pandit->slug}")->assertInertia(fn (Assert $page) => $page->where('reviews.count', 0));

    // 8. A moderator approves it and relays the pandit's reply.
    $this->actingAs($support)->get('/admin/reviews-moderation')->assertOk()->assertSee('Calm and thorough homam');
    $this->post("/admin/reviews-moderation/{$review->id}/approve", [
        'guidelines' => array_fill_keys(array_keys(ReviewService::GUIDELINES), true),
    ])->assertSessionHasNoErrors();
    $this->post("/admin/reviews-moderation/{$review->id}/reply", ['reply' => 'Dhanyavadalu! It was a blessing to perform the homam for your family.'])
        ->assertSessionHasNoErrors();

    expect($review->fresh()->status)->toBe(ReviewStatus::Approved);

    // 9. The review and reply show on the pandit's public profile.
    auth()->logout();
    $this->get("/en/priests/{$pandit->slug}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('reviews.count', 1)
            ->where('reviews.items.0.title', 'Calm and thorough homam')
            ->where('reviews.items.0.provider_reply', 'Dhanyavadalu! It was a blessing to perform the homam for your family.'));

    Carbon::setTestNow();
});
