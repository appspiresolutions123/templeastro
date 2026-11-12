<?php

use App\Enums\BookingStatus;
use App\Enums\ScanStatus;
use App\Models\Attachment;
use App\Models\Booking;
use App\Models\Participant;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Account\DataExportService;
use App\Services\Bookings\AttachmentService;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Support/BookingFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->stranger = User::factory()->create();
});

test('another devotee cannot see or act on a booking, its receipt or its actions', function () {
    $booking = paidBookingFor($this->owner);
    $this->actingAs($this->stranger);

    $this->get("/en/account/bookings/{$booking->id}")->assertNotFound()->assertDontSee($booking->reference);
    $this->get("/en/account/bookings/{$booking->id}/receipt")->assertNotFound();
    $this->get("/en/account/bookings/{$booking->id}/cancel")->assertNotFound();
    $this->get("/en/account/bookings/{$booking->id}/reschedule")->assertNotFound();
    $this->post("/en/account/bookings/{$booking->id}/cancel", [
        'reason' => 'other', 'note' => 'x', 'confirm' => true, 'version' => $booking->version, 'expected_refund_minor' => 350000, 'expected_mode' => 'cancel',
    ])->assertNotFound();

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

test('a missing booking and someone else\'s booking look the same', function () {
    $booking = paidBookingFor($this->owner);
    $this->actingAs($this->stranger);

    $other = $this->get("/en/account/bookings/{$booking->id}");
    $missing = $this->get('/en/account/bookings/01JZZZZZZZZZZZZZZZZZZZZZZZ');

    expect($other->status())->toBe(404)->and($missing->status())->toBe(404);
});

test('the owner sees their booking with private request details', function () {
    $booking = paidBookingFor($this->owner, 96, ['intake' => ['purpose' => 'Griha pravesam blessing']]);

    $this->actingAs($this->owner)
        ->get("/en/account/bookings/{$booking->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('account/bookings/Show')
            ->where('booking.reference', $booking->reference)
            ->where('booking.intake.0.value', 'Griha pravesam blessing')
            ->where('actions.has_receipt', true));
});

test('drafts are not exposed in the account', function () {
    $draft = Booking::factory()->status(BookingStatus::Draft)->create(['user_id' => $this->owner->id]);

    $this->actingAs($this->owner)->get("/en/account/bookings/{$draft->id}")->assertNotFound();
});

test('another devotee cannot read, reply to or reopen a support case', function () {
    $case = SupportCase::factory()->create(['user_id' => $this->owner->id, 'status' => 'resolved']);
    $this->actingAs($this->stranger);

    $this->get("/en/account/support/{$case->id}")->assertNotFound();
    $this->post("/en/account/support/{$case->id}/messages", ['body' => 'hello there'])->assertNotFound();
    $this->post("/en/account/support/{$case->id}/reopen")->assertNotFound();

    expect($case->messages()->count())->toBe(0);
});

test('another devotee cannot change or delete a saved participant', function () {
    $participant = Participant::factory()->create(['user_id' => $this->owner->id]);
    $this->actingAs($this->stranger);

    $this->put("/en/account/participants/{$participant->id}", [
        'display_name' => 'Changed', 'birth_time_certainty' => 'unknown', 'permission' => true,
    ])->assertNotFound();
    $this->delete("/en/account/participants/{$participant->id}")->assertNotFound();

    expect($participant->fresh()->display_name)->not->toBe('Changed');
});

test('another devotee cannot download a private booking file even with a valid signed link', function () {
    Storage::fake('local');
    $booking = paidBookingFor($this->owner);
    Storage::disk('local')->put('attachments/plan.pdf', '%PDF-1.4 plan');

    $attachment = Attachment::create([
        'booking_id' => $booking->id, 'user_id' => $this->owner->id, 'kind' => 'floor_plan', 'disk' => 'local',
        'path' => 'attachments/plan.pdf', 'original_name' => 'plan.pdf', 'mime' => 'application/pdf', 'size' => 13,
        'scan_status' => ScanStatus::Clean, 'visible_to_owner' => true,
    ]);

    $url = app(AttachmentService::class)->temporaryUrl($attachment);

    $this->actingAs($this->stranger)->get($url)->assertNotFound();
    $this->actingAs($this->owner)->get($url)->assertOk();
});

test('another devotee cannot download a privacy export', function () {
    Storage::fake('local');
    $export = app(DataExportService::class)->export($this->owner);
    $url = app(DataExportService::class)->downloadUrl($export);

    $this->actingAs($this->stranger)->get($url)->assertNotFound();
});
