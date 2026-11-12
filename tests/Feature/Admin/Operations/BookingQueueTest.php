<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Enums\ServiceDomain;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('the booking queue is limited to staff who can view bookings', function () {
    $booking = Booking::factory()->create();

    $this->get('/admin/bookings')->assertRedirect('/admin/login');
    $this->actingAs(User::factory()->create())->get('/admin/bookings')->assertForbidden();
    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())->get('/admin/bookings')->assertForbidden();
    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())->get("/admin/bookings/{$booking->id}")->assertForbidden();
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->get('/admin/bookings')->assertOk();
});

test('the queue excludes drafts and filters by group, domain, assignee and reference', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $vastu = Service::factory()->inDomain(ServiceDomain::Vastu)->create();

    $mine = Booking::factory()->status(BookingStatus::UnderReview)->create(['operator_id' => $operator->id]);
    $unassigned = Booking::factory()->status(BookingStatus::Submitted)->create();
    $vastuBooking = Booking::factory()->status(BookingStatus::Confirmed)->create(['service_id' => $vastu->id, 'domain' => 'vastu']);
    Booking::factory()->status(BookingStatus::Draft)->create();

    $references = fn (array $query) => collect($this->actingAs($operator)->get('/admin/bookings?'.http_build_query($query))
        ->assertOk()
        ->viewData('page')['props']['bookings']['data'])->pluck('reference')->sort()->values()->all();

    expect($references([]))->toEqualCanonicalizing([$mine->reference, $unassigned->reference, $vastuBooking->reference])
        ->and($references(['group' => 'new']))->toEqualCanonicalizing([$mine->reference, $unassigned->reference])
        ->and($references(['domain' => 'vastu']))->toBe([$vastuBooking->reference])
        ->and($references(['assignee' => 'me']))->toBe([$mine->reference])
        ->and($references(['assignee' => 'unassigned', 'group' => 'new']))->toBe([$unassigned->reference])
        ->and($references(['q' => strtolower($unassigned->reference)]))->toBe([$unassigned->reference]);
});

test('overdue filter surfaces requests past the 24 staffed hour review window', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $late = Booking::factory()->status(BookingStatus::Submitted)->create(['submitted_at' => now()->subHours(30)]);
    Booking::factory()->status(BookingStatus::Submitted)->create(['submitted_at' => now()->subHour()]);

    $this->actingAs($operator)->get('/admin/bookings?due=overdue')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/bookings/Index')
            ->has('bookings.data', 1)
            ->where('bookings.data.0.reference', $late->reference)
            ->where('bookings.data.0.is_overdue', true));
});

test('support agents see masked intake while operators see it and the access is audited', function () {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create([
        'intake' => ['gotra' => 'Kashyapa', 'birth_time' => '05:42'],
        'participants' => [['name' => 'Lakshmi', 'birth_date' => '1990-04-01']],
        'address' => '12 Temple Street, Hyderabad',
        'contact_phone' => '+91 98765 43210',
    ]);

    $support = User::factory()->staff(Role::SupportAgent)->create();
    $response = $this->actingAs($support)->get("/admin/bookings/{$booking->id}")->assertOk();
    $props = json_encode($response->viewData('page')['props']);

    expect($props)->not->toContain('Kashyapa')
        ->not->toContain('05:42')
        ->not->toContain('1990-04-01')
        ->not->toContain('Temple Street')
        ->not->toContain('98765 43210')
        ->and(AuditEvent::where('action', 'booking.intake_viewed')->count())->toBe(0);

    $response->assertInertia(fn (Assert $page) => $page
        ->where('sensitive', false)
        ->where('intake.0.masked', true)
        ->where('participants.0.0.value', 'Lakshmi')
        ->where('actions.offer', false)
        ->where('actions.note', true));

    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $this->actingAs($operator)->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('sensitive', false)
            ->where('canReveal', true)
            ->where('intake.0.masked', true)
            ->where('address', null)
            ->where('actions.offer', true));

    expect(AuditEvent::where('action', 'booking.intake_viewed')->count())->toBe(0);

    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/reveal", ['purpose' => 'preparing_offer'])->assertSessionHasNoErrors();

    $this->actingAs($operator)->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('sensitive', true)
            ->where('reveal.label', 'Preparing the offer')
            ->where('intake.0.value', 'Kashyapa')
            ->where('address', '12 Temple Street, Hyderabad'));

    expect(AuditEvent::where('action', 'booking.intake_viewed')->where('actor_id', $operator->id)->value('reason'))->toBe('Preparing the offer');
});

test('unmasking intake requires a listed purpose and the sensitive permission', function () {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create(['intake' => ['gotra' => 'Kashyapa']]);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/reveal", [])->assertSessionHasErrors('purpose');
    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/reveal", ['purpose' => 'Operational review'])->assertSessionHasErrors('purpose');

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->post("/admin/bookings/{$booking->id}/reveal", ['purpose' => 'resolving_complaint'])
        ->assertForbidden();

    expect(AuditEvent::where('action', 'booking.intake_viewed')->count())->toBe(0);
});

test('an intake reveal expires after thirty minutes', function () {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create(['intake' => ['gotra' => 'Kashyapa']]);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)->post("/admin/bookings/{$booking->id}/reveal", ['purpose' => 'coordinating_fulfilment']);
    $this->travel(31)->minutes();

    $this->actingAs($operator)->get("/admin/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('sensitive', false)->where('intake.0.masked', true));
});

test('draft bookings are not exposed in the admin detail', function () {
    $booking = Booking::factory()->status(BookingStatus::Draft)->create();

    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())
        ->get("/admin/bookings/{$booking->id}")
        ->assertNotFound();
});
