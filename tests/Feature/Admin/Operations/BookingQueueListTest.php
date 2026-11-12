<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('the queue sorts by column in both directions and pages by a validated per_page', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $first = Booking::factory()->status(BookingStatus::Submitted)->create(['reference' => 'TA-000000']);
    $last = Booking::factory()->status(BookingStatus::Submitted)->create(['reference' => 'TA-ZZZZZZ']);
    Booking::factory()->count(10)->status(BookingStatus::Confirmed)->create();

    $references = fn (string $query) => collect($this->actingAs($operator)->get('/admin/bookings?'.$query)
        ->assertOk()->viewData('page')['props']['bookings']['data'])->pluck('reference');

    expect($references('sort=reference')->first())->toBe($first->reference)
        ->and($references('sort=-reference')->first())->toBe($last->reference);

    $this->actingAs($operator)->get('/admin/bookings?per_page=10')
        ->assertInertia(fn (Assert $page) => $page->has('bookings.data', 10)->where('bookings.per_page', 10));

    $this->actingAs($operator)->get('/admin/bookings?per_page=7&sort=-password')
        ->assertInertia(fn (Assert $page) => $page->where('bookings.per_page', 25)->where('filters.sort', ''));

    $this->actingAs($operator)->get('/admin/bookings?sort[]=x&city[]=1&per_page[]=5')->assertOk();
});

test('the queue export needs a purpose, follows the filters, is audited and has no devotee data', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $devotee = User::factory()->create(['name' => 'Lakshmi Devotee', 'email' => 'lakshmi@example.test']);
    $new = Booking::factory()->status(BookingStatus::Submitted)->create(['user_id' => $devotee->id]);
    $closed = Booking::factory()->status(BookingStatus::Completed)->create();

    $this->actingAs($operator)->get('/admin/bookings/export')->assertSessionHasErrors('purpose');

    $response = $this->actingAs($operator)->get('/admin/bookings/export?group=new&purpose=Weekly+fulfilment+report')->assertOk();
    $csv = $response->streamedContent();

    expect(strtok($csv, "\n"))->toBe('reference,domain,service,status,city,mode,provider,assignee,preferred_date,scheduled_start_ist,submitted_at_ist,updated_at_ist')
        ->and($csv)->toContain($new->reference)
        ->and($csv)->not->toContain($closed->reference)
        ->and($csv)->not->toContain('Lakshmi Devotee')
        ->and($csv)->not->toContain('lakshmi@example.test')
        ->and(AuditEvent::where('action', 'bookings.exported')->where('reason', 'Weekly fulfilment report')->exists())->toBeTrue();
});

test('only staff who manage bookings can export the queue', function () {
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get('/admin/bookings/export?purpose=Looking+around')
        ->assertForbidden();

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get('/admin/bookings')
        ->assertInertia(fn (Assert $page) => $page->where('canExport', false));
});
