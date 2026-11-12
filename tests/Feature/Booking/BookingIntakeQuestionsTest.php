<?php

use App\Enums\Role;
use App\Models\Booking;
use App\Models\City;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A home pooja with two service-specific intake questions.
 */
function iqService(array $attributes = []): Service
{
    $city = City::factory()->create(['postcode_prefixes' => ['500']]);

    return Service::factory()->create([
        'delivery_modes' => ['home', 'online'],
        'service_city_ids' => [$city->id],
        'lead_time_hours' => 48,
        'intake_questions' => [
            ['key' => 'occasion', 'label' => 'Occasion', 'label_te' => 'సందర్భం', 'type' => 'select', 'options' => ['Griha pravesam', 'Birthday'], 'required' => true, 'help' => null],
            ['key' => 'samagri_at_home', 'label' => 'Samagri at home?', 'label_te' => null, 'type' => 'yes_no', 'options' => [], 'required' => false, 'help' => 'We bring it if not.'],
        ],
        'eligibility' => ['min_participants' => null, 'max_participants' => 2, 'adults_only' => true, 'notes' => 'Family members only.'],
        ...$attributes,
    ]);
}

/**
 * @return array<string, mixed>
 */
function iqDetails(Service $service, array $overrides = []): array
{
    return [
        'mode' => 'home',
        'contact_name' => 'Lakshmi Devi',
        'contact_phone' => '+91 98765 43210',
        'language' => 'Telugu',
        'city_id' => $service->service_city_ids[0],
        'postcode' => '500032',
        'address' => '12-3 Temple Street, Madhapur',
        'participants' => [['name' => 'Lakshmi Devi', 'relation' => 'Self', 'gotra' => null, 'gotra_unknown' => true]],
        ...$overrides,
    ];
}

test('the details step renders the service questions and eligibility, in Telugu where translated', function () {
    $service = iqService();

    $this->get("/en/book/{$service->id}/details")
        ->assertInertia(fn (Assert $page) => $page
            ->component('booking/Details')
            ->has('service.intake_questions', 2)
            ->where('service.intake_questions.0.label', 'Occasion')
            ->where('service.intake_questions.0.options', ['Griha pravesam', 'Birthday'])
            ->where('service.intake_questions.0.required', true)
            ->where('service.eligibility.max_participants', 2)
            ->where('service.eligibility.adults_only', true));

    $this->get("/te/book/{$service->id}/details")
        ->assertInertia(fn (Assert $page) => $page
            ->where('service.intake_questions.0.label', 'సందర్భం')
            ->where('service.intake_questions.1.label', 'Samagri at home?'));
});

test('required answers and listed options are validated on the server', function () {
    $service = iqService();

    $this->post("/en/book/{$service->id}/details", iqDetails($service))
        ->assertSessionHasErrors('answers.occasion');

    $this->post("/en/book/{$service->id}/details", iqDetails($service, ['answers' => ['occasion' => 'Wedding']]))
        ->assertSessionHasErrors('answers.occasion');

    $this->post("/en/book/{$service->id}/details", iqDetails($service, ['answers' => ['occasion' => 'Birthday', 'samagri_at_home' => 'maybe']]))
        ->assertSessionHasErrors('answers.samagri_at_home');
});

test('participant limits from eligibility are enforced', function () {
    $service = iqService();
    $participant = ['name' => 'A', 'relation' => null, 'gotra' => null, 'gotra_unknown' => true];

    $this->post("/en/book/{$service->id}/details", iqDetails($service, [
        'answers' => ['occasion' => 'Birthday'],
        'participants' => [$participant, $participant, $participant],
    ]))->assertSessionHasErrors('participants');
});

test('answers are kept in the draft, shown on review, stored in intake and shown to operations', function () {
    $user = User::factory()->create();
    $service = iqService();
    $this->actingAs($user);

    $this->post("/en/book/{$service->id}/details", iqDetails($service, [
        'answers' => ['occasion' => 'Griha pravesam', 'samagri_at_home' => 'no', 'unknown_key' => 'dropped'],
    ]))->assertSessionHasNoErrors();
    $this->post("/en/book/{$service->id}/schedule", ['preferred_date' => Carbon::now('Asia/Kolkata')->addDays(5)->toDateString(), 'preferred_window' => 'morning']);

    $review = $this->get("/en/book/{$service->id}/review")
        ->assertInertia(fn (Assert $page) => $page
            ->component('booking/Review')
            ->where('details.answers', ['occasion' => 'Griha pravesam', 'samagri_at_home' => 'no'])
            ->has('service.intake_questions', 2));

    $key = $review->viewData('page')['props']['submissionKey'];
    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true, 'participant_permission' => true]);

    $booking = Booking::sole();

    expect($booking->intake['answers'])->toBe(['occasion' => 'Griha pravesam', 'samagri_at_home' => 'no']);

    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('answers.0.label', 'Occasion')
            ->where('answers.0.masked', true)
            ->where('intake', fn ($rows) => ! collect($rows)->pluck('key')->contains('answers')));

    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/reveal", ['purpose' => 'preparing_offer']);

    $this->actingAs($operator)
        ->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('answers.0.value', 'Griha pravesam')
            ->where('answers.1.label', 'Samagri at home?')
            ->where('answers.1.value', 'no'));
});

test('services without questions keep the existing intake unchanged', function () {
    $user = User::factory()->create();
    $service = iqService(['intake_questions' => null, 'eligibility' => null]);
    $this->actingAs($user);

    $this->get("/en/book/{$service->id}/details")
        ->assertInertia(fn (Assert $page) => $page->where('service.intake_questions', [])->where('service.eligibility', null));

    $this->post("/en/book/{$service->id}/details", iqDetails($service))->assertSessionHasNoErrors();
});
