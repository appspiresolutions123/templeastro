<?php

use App\Enums\CaseCategory;
use App\Models\Booking;
use App\Models\SupportCase;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

function contactPayload(array $overrides = []): array
{
    return [
        'name' => 'Lakshmi Devi',
        'email' => 'lakshmi@example.com',
        'topic' => CaseCategory::General->value,
        'message' => 'When will priests be available in Warangal?',
        'consent' => true,
        'submission_key' => (string) Str::uuid(),
        ...$overrides,
    ];
}

test('the contact form renders topics from case categories', function () {
    $this->get('/en/contact')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/Contact')->has('topics', count(CaseCategory::cases())));
});

test('submitting the contact form creates a case, a first message and a reference', function () {
    $this->post('/en/contact', contactPayload())
        ->assertRedirect('/en/contact')
        ->assertSessionHas('contact_reference');

    $case = SupportCase::sole();

    expect($case->reference)->toStartWith('SC-')
        ->and($case->source)->toBe('contact_form')
        ->and($case->category)->toBe(CaseCategory::General)
        ->and($case->messages)->toHaveCount(1)
        ->and($case->messages->first()->body)->toBe('When will priests be available in Warangal?');

    $this->get('/en/contact')->assertInertia(fn (Assert $page) => $page->where('submittedReference', $case->reference));
});

test('resubmitting with the same submission key does not create a duplicate case', function () {
    $payload = contactPayload();

    $this->post('/en/contact', $payload)->assertRedirect();
    $reference = SupportCase::sole()->reference;

    $this->post('/en/contact', $payload)->assertSessionHas('contact_reference', $reference);

    expect(SupportCase::count())->toBe(1);
});

test('the contact form validates required fields and consent', function () {
    $this->post('/en/contact', contactPayload(['email' => 'not-an-email', 'consent' => false, 'message' => 'short', 'booking_reference' => 'nope']))
        ->assertSessionHasErrors(['email', 'consent', 'message', 'booking_reference']);

    expect(SupportCase::count())->toBe(0);
});

test('a booking is linked only when it belongs to the person writing', function () {
    $owner = User::factory()->create();
    $booking = Booking::factory()->for($owner)->create();

    $this->post('/en/contact', contactPayload(['booking_reference' => $booking->reference]));
    expect(SupportCase::sole()->booking_id)->toBeNull()
        ->and(SupportCase::sole()->messages->first()->body)->toContain($booking->reference);

    $this->actingAs($owner)->post('/en/contact', contactPayload(['booking_reference' => strtolower($booking->reference), 'email' => $owner->email]));
    expect(SupportCase::latest('created_at')->latest('id')->where('user_id', $owner->id)->sole()->booking_id)->toBe($booking->id);
});
