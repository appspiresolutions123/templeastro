<?php

use App\Enums\BookingStatus;
use App\Enums\ServiceDomain;
use App\Models\Booking;
use App\Models\City;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function wizardCity(): City
{
    return City::factory()->create(['postcode_prefixes' => ['500']]);
}

function wizardPooja(array $attributes = []): Service
{
    $city = wizardCity();

    return Service::factory()->create([
        'delivery_modes' => ['home', 'online'],
        'service_city_ids' => [$city->id],
        'lead_time_hours' => 48,
        ...$attributes,
    ]);
}

/**
 * @return array<string, mixed>
 */
function poojaDetails(Service $service, array $overrides = []): array
{
    return [
        'mode' => 'home',
        'contact_name' => 'Lakshmi Devi',
        'contact_phone' => '+91 98765 43210',
        'language' => 'Telugu',
        'city_id' => $service->service_city_ids[0] ?? null,
        'postcode' => '500032',
        'address' => '12-3 Temple Street, Madhapur',
        'participants' => [['name' => 'Lakshmi Devi', 'relation' => 'Self', 'gotra' => null, 'gotra_unknown' => true]],
        ...$overrides,
    ];
}

function preferredDate(int $days = 5): string
{
    return Carbon::now('Asia/Kolkata')->addDays($days)->toDateString();
}

/**
 * Fill details and schedule for a service as the current session.
 */
function completeDraft(Service $service, array $details): void
{
    test()->post("/en/book/{$service->id}/details", $details)->assertSessionHasNoErrors();
    test()->post("/en/book/{$service->id}/schedule", ['preferred_date' => preferredDate(), 'preferred_window' => 'morning']);
}

test('a guest can fill details and schedule, then signs in and returns to review with the draft intact', function () {
    $service = wizardPooja();
    $review = "/en/book/{$service->id}/review";

    $this->post("/en/book/{$service->id}/details", poojaDetails($service))
        ->assertRedirect("/en/book/{$service->id}/schedule");

    $this->get("/en/book/{$service->id}/schedule")
        ->assertInertia(fn (Assert $page) => $page->component('booking/Schedule')->has('days', 21));

    $this->post("/en/book/{$service->id}/schedule", ['preferred_date' => preferredDate(), 'preferred_window' => 'evening'])
        ->assertRedirect(route('sign-in', ['locale' => 'en', 'return' => $review]));

    $this->get($review)->assertRedirect(route('sign-in', ['locale' => 'en', 'return' => $review]));

    $this->actingAs(User::factory()->create())
        ->get($review)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('booking/Review')
            ->where('details.contact_name', 'Lakshmi Devi')
            ->where('schedule.preferred_window', 'evening')
            ->where('needsParticipantPermission', true));
});

test('a signed-in devotee submits once per submission key and lands on the booking', function () {
    $user = User::factory()->create();
    $service = wizardPooja();
    $this->actingAs($user);
    completeDraft($service, poojaDetails($service));

    $key = $this->get("/en/book/{$service->id}/review")->viewData('page')['props']['submissionKey'];
    $payload = ['submission_key' => $key, 'accept_terms' => true, 'participant_permission' => true];

    $first = $this->post("/en/book/{$service->id}/review", $payload);
    $booking = Booking::sole();
    $first->assertRedirect("/en/account/bookings/{$booking->id}");

    $this->post("/en/book/{$service->id}/review", $payload)->assertRedirect("/en/account/bookings/{$booking->id}");

    expect(Booking::count())->toBe(1)
        ->and($booking->status)->toBe(BookingStatus::Submitted)
        ->and($booking->participants[0]['gotra'])->toBe('Unknown / prefer not to say')
        ->and($booking->address)->toBe('12-3 Temple Street, Madhapur')
        ->and($booking->participant_consent_at)->not->toBeNull();

    $this->get("/en/book/{$service->id}/review")->assertRedirect("/en/book/{$service->id}/details");
});

test('submission requires accepting the terms and participant permission', function () {
    $service = wizardPooja();
    $this->actingAs(User::factory()->create());
    completeDraft($service, poojaDetails($service));
    $key = $this->get("/en/book/{$service->id}/review")->viewData('page')['props']['submissionKey'];

    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key])
        ->assertSessionHasErrors('accept_terms');

    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true])
        ->assertSessionHasErrors('participant_permission');

    expect(Booking::count())->toBe(0);
});

test('a paused service shows an unavailable state and refuses requests', function () {
    $service = wizardPooja();
    $this->actingAs(User::factory()->create());
    completeDraft($service, poojaDetails($service));
    $key = $this->get("/en/book/{$service->id}/review")->viewData('page')['props']['submissionKey'];

    $service->update(['status' => 'paused']);

    $this->get("/en/book/{$service->id}/details")
        ->assertInertia(fn (Assert $page) => $page->where('service.accepting_requests', false));

    $this->post("/en/book/{$service->id}/details", poojaDetails($service))->assertSessionHasErrors('domain');

    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true, 'participant_permission' => true])
        ->assertSessionHasErrors('domain');

    expect(Booking::count())->toBe(0);
});

test('draft and archived services are not bookable', function () {
    $service = wizardPooja(['status' => 'draft']);

    $this->get("/en/book/{$service->id}/details")->assertNotFound();
});

test('home poojas require an address and a covered postcode', function () {
    $service = wizardPooja();

    $this->post("/en/book/{$service->id}/details", poojaDetails($service, ['address' => null, 'postcode' => null]))
        ->assertSessionHasErrors(['address', 'postcode']);

    $this->post("/en/book/{$service->id}/details", poojaDetails($service, ['postcode' => '110001']))
        ->assertSessionHasErrors(['postcode' => __('We do not serve this postcode for visits yet. You can switch to the online option — your other details stay as entered.')]);
});

test('online poojas need no address and drop any address sent', function () {
    $service = wizardPooja();

    $this->post("/en/book/{$service->id}/details", poojaDetails($service, ['mode' => 'online', 'address' => 'Should not be kept', 'postcode' => null]))
        ->assertRedirect("/en/book/{$service->id}/schedule");

    $this->actingAs(User::factory()->create());
    $this->post("/en/book/{$service->id}/schedule", ['preferred_date' => preferredDate(), 'preferred_window' => 'morning']);

    $this->get("/en/book/{$service->id}/review")
        ->assertInertia(fn (Assert $page) => $page->where('details.address', null)->where('details.mode', 'online'));
});

test('astrology intake rejects a future birth date and accepts an unknown birth time', function () {
    $service = Service::factory()->inDomain(ServiceDomain::Astrology)->create([
        'languages' => ['Telugu', 'English'],
        'requires_birth_details' => true,
        'lead_time_hours' => 24,
    ]);

    $details = [
        'mode' => 'online',
        'contact_name' => 'Ravi',
        'contact_phone' => '+91 90000 11111',
        'language' => 'English',
        'goal' => 'Career direction for the next two years',
        'questions' => ['Should I change jobs?'],
        'participant' => [
            'name' => 'Ravi',
            'birth_date' => Carbon::now('Asia/Kolkata')->addDay()->toDateString(),
            'birth_time_certainty' => 'unknown',
            'birth_place_text' => 'Guntur, Andhra Pradesh',
        ],
    ];

    $this->post("/en/book/{$service->id}/details", $details)->assertSessionHasErrors('participant.birth_date');

    $details['participant']['birth_date'] = '1990-04-12';

    $this->post("/en/book/{$service->id}/details", $details)
        ->assertSessionHasNoErrors()
        ->assertRedirect("/en/book/{$service->id}/schedule");

    $user = User::factory()->create();
    $this->actingAs($user)->post("/en/book/{$service->id}/schedule", ['preferred_date' => preferredDate(3), 'preferred_window' => 'afternoon']);
    $key = $this->get("/en/book/{$service->id}/review")->viewData('page')['props']['submissionKey'];

    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true])
        ->assertSessionHasNoErrors();

    $participant = Booking::sole()->participants[0];

    expect($participant['birth_time'])->toBeNull()
        ->and($participant['birth_time_certainty'])->toBe('unknown')
        ->and($participant['birth_place_status'])->toBe('awaiting_clarification');
});

test('booking for another adult needs their permission', function () {
    $service = Service::factory()->inDomain(ServiceDomain::Astrology)->create(['languages' => ['English']]);

    $this->post("/en/book/{$service->id}/details", [
        'mode' => 'online',
        'contact_name' => 'Ravi',
        'contact_phone' => '+91 90000 11111',
        'language' => 'English',
        'goal' => 'Guidance for my mother',
        'participant' => ['name' => 'Amma', 'birth_date' => '1960-01-01', 'birth_time_certainty' => 'known', 'birth_time' => '05:30', 'birth_place_text' => 'Tenali'],
        'for_another_adult' => true,
    ])->assertSessionHasErrors('participant_permission');
});

test('vastu asks for a full address only for on-site visits', function () {
    $city = wizardCity();
    $service = Service::factory()->inDomain(ServiceDomain::Vastu)->create([
        'delivery_modes' => ['online', 'on_site'],
        'languages' => ['English'],
        'service_city_ids' => [$city->id],
        'accepts_attachments' => true,
    ]);

    $vastu = [
        'mode' => 'online',
        'contact_name' => 'Kiran',
        'contact_phone' => '9876543210',
        'language' => 'English',
        'property_type' => 'apartment',
        'broad_location' => 'Gachibowli, Hyderabad',
        'goal' => 'Review before moving in',
        'entrance_facing' => 'e',
        'plan_north' => 'unknown',
    ];

    $this->post("/en/book/{$service->id}/details", $vastu)->assertSessionHasNoErrors();

    $this->post("/en/book/{$service->id}/details", [...$vastu, 'mode' => 'on_site'])
        ->assertSessionHasErrors(['address', 'city_id', 'postcode']);

    $this->post("/en/book/{$service->id}/details", [...$vastu, 'mode' => 'on_site', 'city_id' => $city->id, 'postcode' => '500081', 'address' => 'Flat 402, Lake View Apartments'])
        ->assertSessionHasNoErrors();

    $this->post("/en/book/{$service->id}/details", [...$vastu, 'property_type' => 'castle'])->assertSessionHasErrors('property_type');
});

test('dates inside the lead time are refused at schedule and at submission', function () {
    $service = wizardPooja(['lead_time_hours' => 72]);
    $user = User::factory()->create();
    $this->actingAs($user)->post("/en/book/{$service->id}/details", poojaDetails($service));

    $this->post("/en/book/{$service->id}/schedule", ['preferred_date' => preferredDate(1), 'preferred_window' => 'morning'])
        ->assertSessionHasErrors('preferred_date');

    $this->post("/en/book/{$service->id}/schedule", ['preferred_date' => preferredDate(4), 'preferred_window' => 'morning'])
        ->assertSessionHasNoErrors();
    $key = $this->get("/en/book/{$service->id}/review")->viewData('page')['props']['submissionKey'];

    $service->update(['lead_time_hours' => 24 * 7]);

    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true, 'participant_permission' => true])
        ->assertRedirect("/en/book/{$service->id}/schedule")
        ->assertSessionHasErrors('preferred_date');

    expect(Booking::count())->toBe(0);
});

test('drafts expire after the configured inactivity window', function () {
    $service = wizardPooja();
    $this->actingAs(User::factory()->create());
    completeDraft($service, poojaDetails($service));

    $this->travel(config('temple.draft_ttl_hours') + 1)->hours();

    $this->get("/en/book/{$service->id}/details")
        ->assertInertia(fn (Assert $page) => $page->where('draftMeta.expired', true)->where('details', null));

    $this->get("/en/book/{$service->id}/review")->assertRedirect("/en/book/{$service->id}/details");
});

test('a requested provider must perform the service', function () {
    $service = wizardPooja();
    $this->post("/en/book/{$service->id}/details", poojaDetails($service));

    $this->post("/en/book/{$service->id}/schedule", ['preferred_date' => preferredDate(), 'preferred_window' => 'morning', 'requested_provider_id' => 999])
        ->assertSessionHasErrors('requested_provider_id');
});

test('a guest can save vastu details, sign in to upload plans and return to the details step with the draft intact', function () {
    $service = Service::factory()->inDomain(ServiceDomain::Vastu)->create([
        'delivery_modes' => ['online'],
        'languages' => ['English'],
        'accepts_attachments' => true,
    ]);
    $details = "/en/book/{$service->id}/details";

    $vastu = [
        'mode' => 'online',
        'contact_name' => 'Kiran',
        'contact_phone' => '9876543210',
        'language' => 'English',
        'property_type' => 'apartment',
        'broad_location' => 'Gachibowli, Hyderabad',
        'goal' => 'Review before moving in',
        'entrance_facing' => 'e',
        'plan_north' => 'unknown',
    ];

    $this->post($details, [...$vastu, 'after' => 'sign-in'])
        ->assertRedirect(route('sign-in', ['locale' => 'en', 'return' => $details]));

    $this->actingAs(User::factory()->create())
        ->get($details)
        ->assertInertia(fn (Assert $page) => $page
            ->component('booking/Details')
            ->where('details.broad_location', 'Gachibowli, Hyderabad')
            ->where('details.goal', 'Review before moving in'));

    $this->post($details, [...$vastu, 'after' => 'sign-in'])->assertRedirect("/en/book/{$service->id}/schedule");
});

test('save and finish later keeps the draft and the offer page offers to continue it', function () {
    $service = wizardPooja();
    $offerPage = "/en/poojas/{$service->slug}";

    $this->get($offerPage)->assertInertia(fn (Assert $page) => $page->where('savedDraft', null));

    $this->post("/en/book/{$service->id}/details", [...poojaDetails($service), 'after' => 'later'])
        ->assertSessionHasNoErrors()
        ->assertRedirect($offerPage);

    $this->get($offerPage)->assertInertia(fn (Assert $page) => $page
        ->where('savedDraft.step', 'schedule')
        ->where('savedDraft.resume_url', url("/en/book/{$service->id}/schedule"))
        ->whereNot('savedDraft.expires_at', null));

    $this->post("/en/book/{$service->id}/schedule", ['preferred_date' => preferredDate(), 'preferred_window' => 'morning', 'after' => 'later'])
        ->assertRedirect($offerPage);

    $this->get($offerPage)->assertInertia(fn (Assert $page) => $page
        ->where('savedDraft.step', 'review')
        ->where('savedDraft.resume_url', url("/en/book/{$service->id}/review")));
});

test('save and finish later still validates the step', function () {
    $service = wizardPooja();

    $this->post("/en/book/{$service->id}/details", [...poojaDetails($service, ['contact_phone' => '']), 'after' => 'later'])
        ->assertSessionHasErrors('contact_phone');

    $this->get("/en/poojas/{$service->slug}")->assertInertia(fn (Assert $page) => $page->where('savedDraft', null));
});
