<?php

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\RefundStatus;
use App\Enums\SlotStatus;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\City;
use App\Models\NotificationLog;
use App\Models\Refund;
use App\Models\Service;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedJourneyWorld();
});

test('an online astrology consultation is booked, rescheduled once, cancelled and refunded through maker/checker', function () {
    $devotee = demoUser('srinivas');
    $operator = demoUser('operator');
    $finance = demoUser('finance');
    $superAdmin = demoUser('superadmin');
    $astrologerUser = demoUser('astrologer');
    $astrologer = $astrologerUser->provider;
    $service = Service::query()->where('slug', 'birth-chart-consultation')->firstOrFail();
    $hyderabad = City::query()->where('slug', 'hyderabad')->firstOrFail();

    $slots = AvailabilitySlot::query()
        ->where('provider_id', $astrologer->id)
        ->where('status', SlotStatus::Open)
        ->where('starts_at', '>', now()->addDays(5))
        ->orderBy('starts_at')
        ->get();
    $firstSlot = $slots->first();
    $laterSlot = $slots->first(fn (AvailabilitySlot $slot) => $slot->starts_at->gt($firstSlot->starts_at->copy()->addDays(3)));
    $local = fn (AvailabilitySlot $slot) => $slot->starts_at->copy()->setTimezone('Asia/Kolkata');

    // 1. The Telugu-speaking devotee books an online consultation with the astrologer, with birth details.
    $this->get("/te/astrology/experts/{$astrologer->slug}")->assertOk();
    // The Telugu form submits the language option it rendered (its label is translated, its value is not).
    $languages = pageProps($this->actingAs($devotee)->get("/te/book/{$service->id}/details?provider={$astrologer->id}")->assertOk())['service']['languages'];
    expect($languages)->toContain('Telugu');
    $this->post("/te/book/{$service->id}/details", [
        'mode' => 'online',
        'contact_name' => 'Srinivas Murthy',
        'contact_phone' => '+91 99490 54321',
        'language' => $languages[array_search('Telugu', $languages, true)],
        'goal' => 'Career direction for the next two years',
        'questions' => ['Is a job change this year wise?', 'Which months suit a move?'],
        'participant' => [
            'name' => 'Srinivas Murthy',
            'relation' => 'Self',
            'birth_date' => '1984-03-12',
            'birth_time_certainty' => 'known',
            'birth_time' => '05:40',
            'birth_place_city_id' => $hyderabad->id,
        ],
        'for_another_adult' => false,
    ])->assertSessionHasNoErrors()->assertRedirect("/te/book/{$service->id}/schedule");

    $this->get("/te/book/{$service->id}/schedule")
        ->assertInertia(fn (Assert $page) => $page->where('availability', fn ($hints) => collect($hints)->contains(fn ($hint) => $hint['provider_id'] === $astrologer->id && $hint['date'] === $local($firstSlot)->toDateString())));
    $this->post("/te/book/{$service->id}/schedule", [
        'preferred_date' => $local($firstSlot)->toDateString(),
        'preferred_window' => $local($firstSlot)->hour < 12 ? 'morning' : ($local($firstSlot)->hour < 16 ? 'afternoon' : 'evening'),
        'requested_provider_id' => $astrologer->id,
    ])->assertSessionHasNoErrors();

    $key = pageProps($this->get("/te/book/{$service->id}/review"))['submissionKey'];
    $this->post("/te/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true])->assertSessionHasNoErrors();

    $booking = Booking::query()->where('user_id', $devotee->id)->where('service_id', $service->id)->latest()->firstOrFail();
    expect($booking->participants[0]['birth_place'])->toBe('Hyderabad')
        ->and($booking->participants[0]['birth_timezone'])->toBe('Asia/Kolkata');

    // 2. The operator offers the astrologer's exact slot.
    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/offer", [
        'version' => $booking->fresh()->version,
        'provider_id' => $astrologer->id,
        'slot_id' => $firstSlot->id,
        'mode' => 'online',
        'base' => 1500,
        'expires_in_hours' => 24,
    ])->assertSessionHasNoErrors();

    // 3. The devotee accepts; while payment is pending the astrologer sees the booking but no birth details.
    $attempt = acceptOpenOffer($booking);
    expect($booking->fresh()->status)->toBe(BookingStatus::AwaitingPayment);

    $this->actingAs($astrologerUser)->get("/partner/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('booking.details_shared', false)->where('booking.birth_details', null)->where('booking.questions', []));

    captureSandboxPayment($attempt);
    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);

    // 4. After confirmation the astrologer sees the birth details and acknowledges.
    $this->actingAs($astrologerUser)->get("/partner/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('booking.birth_details.birth_date', '1984-03-12')
            ->where('booking.birth_details.birth_time', '05:40')
            ->where('booking.birth_details.birth_place', 'Hyderabad')
            ->where('booking.questions', ['Is a job change this year wise?', 'Which months suit a move?']));
    $this->post("/partner/bookings/{$booking->id}/acknowledge")->assertSessionHasNoErrors();

    // 5. The devotee asks to move it once; the operator proposes the later slot and the devotee accepts.
    $this->actingAs($devotee)->get("/te/account/bookings/{$booking->id}/reschedule")
        ->assertInertia(fn (Assert $page) => $page->where('eligible', true));
    $this->post("/te/account/bookings/{$booking->id}/reschedule", [
        'preferred_date' => $local($laterSlot)->toDateString(),
        'preferred_window' => 'evening',
        'note' => 'Office travel that week',
        'confirm' => true,
        'version' => $booking->fresh()->version,
    ])->assertSessionHasNoErrors();
    expect($booking->fresh()->status)->toBe(BookingStatus::RescheduleRequested);

    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/reschedule", [
        'version' => $booking->fresh()->version,
        'slot_id' => $laterSlot->id,
        'notes' => 'Sarada garu is free that day.',
    ])->assertSessionHasNoErrors();

    $proposal = pageProps($this->actingAs($devotee)->get("/te/account/bookings/{$booking->id}"))['rescheduleProposal'];
    $this->post("/te/account/bookings/{$booking->id}/reschedule/accept", ['quote_id' => $proposal['id']])->assertSessionHasNoErrors();

    $booking->refresh();
    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->scheduled_start->equalTo($laterSlot->starts_at))->toBeTrue()
        ->and($booking->holds()->where('availability_slot_id', $firstSlot->id)->value('status'))->toBe(HoldStatus::Released)
        ->and($booking->holds()->where('availability_slot_id', $laterSlot->id)->value('status'))->toBe(HoldStatus::Committed)
        ->and(bookingTemplates($booking))->toContain('reschedule_proposed', 'provider_update');

    // The astrologer is told about the new time and acknowledges it again.
    $this->actingAs($astrologerUser)->get('/partner/bookings?tab=action')
        ->assertInertia(fn (Assert $page) => $page->where('bookings.0.reference', $booking->reference));
    $this->post("/partner/bookings/{$booking->id}/acknowledge")->assertSessionHasNoErrors();

    // 6. Two days before, the devotee cancels after seeing the 50% refund preview.
    $this->travelTo($laterSlot->starts_at->copy()->subHours(48));
    $cancelPage = pageProps($this->actingAs($devotee)->get("/te/account/bookings/{$booking->id}/cancel"));
    $estimate = $cancelPage['estimate'];
    expect($cancelPage['policy']['title'])->toBe('రద్దు మరియు వాపసు')
        ->and($estimate['reason'])->toBe('ప్రారంభానికి 24 నుండి 72 గంటల మధ్య రద్దు చేస్తే 50% రీఫండ్.')
        ->and($estimate['mode'])->toBe('cancel')
        ->and($estimate['percent'])->toBe(50)
        ->and($estimate['refund_minor'])->toBe(intdiv($booking->capturedPayment()->amount_minor, 2));

    $this->post("/te/account/bookings/{$booking->id}/cancel", [
        'reason' => 'schedule_conflict',
        'confirm' => true,
        'version' => $booking->fresh()->version,
        'expected_refund_minor' => $estimate['refund_minor'],
        'expected_mode' => 'cancel',
    ])->assertSessionHasNoErrors();

    $booking->refresh();
    $refund = Refund::query()->where('booking_id', $booking->id)->sole();
    expect($booking->status)->toBe(BookingStatus::Cancelled)
        ->and($refund->status)->toBe(RefundStatus::Requested)
        ->and($refund->amount_minor)->toBe($estimate['refund_minor'])
        ->and(bookingTemplates($booking))->toContain('booking_cancelled')
        ->and(array_count_values(bookingTemplates($booking))['provider_update'])->toBe(2);

    // 7. Finance (checker) approves the devotee's refund; it is recorded as sent.
    $this->actingAs($finance)->get('/admin/refunds')->assertOk()->assertSee($refund->reference);
    $this->post("/admin/refunds/{$refund->id}/approve", ['note' => 'Within the 24–72 hour tier.'])->assertSessionHasNoErrors();
    expect($refund->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->fresh()->approved_by)->toBe($finance->id);

    // 8. A goodwill top-up raised by one finance-capable staff member needs a different one to approve it.
    $this->actingAs($superAdmin)->post("/admin/bookings/{$booking->id}/refunds", [
        'version' => $booking->fresh()->version,
        'amount' => $booking->fresh()->refundableBalance() / 100,
        'reason' => 'goodwill',
        'detail' => 'Devotee travelling for work; refund the balance as goodwill.',
    ])->assertSessionHasNoErrors();
    $goodwill = Refund::query()->where('booking_id', $booking->id)->where('reason', 'goodwill')->sole();

    $this->post("/admin/refunds/{$goodwill->id}/approve", ['note' => 'Approving my own request'])
        ->assertSessionHas('error_code', 'SELF_APPROVAL');
    expect($goodwill->fresh()->status)->toBe(RefundStatus::Requested);

    $this->actingAs($finance)->post("/admin/refunds/{$goodwill->id}/approve", ['note' => 'Goodwill approved.'])->assertSessionHasNoErrors();
    expect($goodwill->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($booking->fresh()->refundableBalance())->toBe(0)
        ->and(array_count_values(bookingTemplates($booking))['refund_sent'])->toBe(2);

    // The Telugu-speaking devotee is told in Telugu that each refund was sent.
    expect(NotificationLog::query()->where('booking_id', $booking->id)->where('template', 'refund_sent')->value('subject'))
        ->toBe("{$booking->reference} కోసం రీఫండ్ పంపబడింది");

    // The devotee's booking page shows both refunds and the chosen reason in Telugu.
    $this->actingAs($devotee)->get("/te/account/bookings/{$booking->id}")->assertOk()
        ->assertSee($refund->reference)->assertSee($goodwill->reference)
        ->assertInertia(fn (Assert $page) => $page->where('booking.cancellation_reason', 'ఆ సమయం ఇక సరిపోదు'));
});
