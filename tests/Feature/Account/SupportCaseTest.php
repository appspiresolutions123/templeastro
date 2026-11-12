<?php

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Models\Booking;
use App\Models\SupportCase;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
});

test('a case is created once per submission key with an SC reference', function () {
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $this->user->id]);
    $payload = [
        'category' => 'booking',
        'booking_id' => $booking->id,
        'subject' => 'Need to add a participant',
        'message' => 'My brother will also attend the pooja.',
        'submission_key' => (string) Str::uuid(),
    ];

    $first = $this->actingAs($this->user)->post('/en/account/support', $payload);
    $second = $this->post('/en/account/support', $payload);

    $case = SupportCase::sole();

    $first->assertRedirect("/en/account/support/{$case->id}");
    $second->assertRedirect("/en/account/support/{$case->id}");

    expect($case->reference)->toStartWith('SC-')
        ->and($case->user_id)->toBe($this->user->id)
        ->and($case->booking_id)->toBe($booking->id)
        ->and($case->status)->toBe(CaseStatus::Open)
        ->and($case->messages()->count())->toBe(1);
});

test('a case cannot be linked to someone else\'s booking', function () {
    $foreign = Booking::factory()->status(BookingStatus::Confirmed)->create();

    $this->actingAs($this->user)->post('/en/account/support', [
        'category' => 'booking',
        'booking_id' => $foreign->id,
        'subject' => 'Question',
        'message' => 'Is this booking confirmed?',
        'submission_key' => (string) Str::uuid(),
    ])->assertSessionHasErrors('booking_id');

    expect(SupportCase::count())->toBe(0);
});

test('the thread shows only public messages', function () {
    $case = SupportCase::factory()->create(['user_id' => $this->user->id]);
    $case->messages()->create(['author_type' => 'user', 'body' => 'Please help', 'is_internal' => false]);
    $case->messages()->create(['author_type' => 'staff', 'body' => 'Internal: check gateway logs', 'is_internal' => true]);
    $case->messages()->create(['author_type' => 'staff', 'body' => 'We are checking this for you.', 'is_internal' => false]);

    $this->actingAs($this->user)
        ->get("/en/account/support/{$case->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('account/support/Show')
            ->has('messages', 2)
            ->where('messages.1.body', 'We are checking this for you.'))
        ->assertDontSee('check gateway logs');
});

test('replying to a case waiting on the devotee puts it back in the queue', function () {
    $case = SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::AwaitingUser]);

    $this->actingAs($this->user)->post("/en/account/support/{$case->id}/messages", ['body' => 'Here is the detail.']);

    expect($case->fresh()->status)->toBe(CaseStatus::Open)
        ->and($case->publicMessages()->latest('id')->value('body'))->toBe('Here is the detail.');
});

test('resolved cases need reopening before replies and can be reopened', function () {
    $case = SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::Resolved, 'resolved_at' => now()]);

    $this->actingAs($this->user)
        ->post("/en/account/support/{$case->id}/messages", ['body' => 'Still broken'])
        ->assertSessionHasErrors('body');

    $this->post("/en/account/support/{$case->id}/reopen", ['body' => 'The refund has not arrived.']);

    $case->refresh();

    expect($case->status)->toBe(CaseStatus::Open)
        ->and($case->resolved_at)->toBeNull()
        ->and($case->publicMessages()->latest('id')->value('body'))->toBe('The refund has not arrived.');
});

test('closed cases cannot be reopened', function () {
    $case = SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::Closed]);

    $this->actingAs($this->user)
        ->post("/en/account/support/{$case->id}/reopen")
        ->assertSessionHasErrors('reopen');

    expect($case->fresh()->status)->toBe(CaseStatus::Closed);
});
