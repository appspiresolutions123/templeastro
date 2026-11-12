<?php

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Enums\ScanStatus;
use App\Models\Attachment;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Service;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Bookings\AttachmentService;
use App\Services\Payments\RefundService;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../../Account/Support/BookingFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    $this->support = User::factory()->staff(Role::SupportAgent)->create();
    $this->devotee = User::factory()->create(['email' => 'priya@example.com']);
});

test('support opens a case from an email lookup with a due date from priority', function () {
    $this->actingAs($this->support)->post('/admin/support', [
        'lookup' => 'PRIYA@example.com',
        'category' => 'booking',
        'priority' => 'urgent',
        'source' => 'phone',
        'subject' => 'Called about tomorrow’s pooja',
        'body' => 'Devotee asked whether the priest can arrive an hour earlier.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $case = SupportCase::query()->sole();
    expect($case->user_id)->toBe($this->devotee->id)
        ->and($case->source)->toBe('phone')
        ->and($case->assignee_id)->toBe($this->support->id)
        ->and($case->status)->toBe(CaseStatus::InProgress)
        ->and($case->due_at->between(now()->addMinutes(110), now()->addMinutes(130)))->toBeTrue()
        ->and($case->messages()->where('is_internal', false)->count())->toBe(1)
        ->and(AuditEvent::where('action', 'case.created')->where('actor_id', $this->support->id)->exists())->toBeTrue();
});

test('a booking reference links the booking and its owner; unknown lookups are rejected', function () {
    $booking = Booking::factory()->create(['user_id' => $this->devotee->id]);

    $this->actingAs($this->support)->post('/admin/support', [
        'lookup' => strtolower($booking->reference), 'category' => 'payment', 'priority' => 'low', 'source' => 'email',
        'subject' => 'Receipt question', 'body' => 'Asked for a GST receipt copy.',
    ])->assertSessionHasNoErrors();

    $case = SupportCase::query()->sole();
    expect($case->booking_id)->toBe($booking->id)
        ->and($case->user_id)->toBe($this->devotee->id)
        ->and($case->due_at->greaterThan(now()->addDays(2)))->toBeTrue();

    $this->actingAs($this->support)->post('/admin/support', [
        'lookup' => 'nobody@example.com', 'category' => 'general', 'priority' => 'normal', 'source' => 'phone',
        'subject' => 'Unknown caller', 'body' => 'Wanted to know about Vastu.',
    ])->assertSessionHasErrors('lookup');
});

test('support records a cancellation request on the devotee’s behalf', function () {
    $booking = paidBookingFor($this->devotee, 120);

    $this->actingAs($this->support)->post("/admin/bookings/{$booking->id}/cancellation-request", [
        'reason' => 'Family emergency, cannot attend.',
        'version' => $booking->version,
    ])->assertSessionHasNoErrors();

    $booking->refresh();
    $case = SupportCase::query()->where('booking_id', $booking->id)->sole();

    expect($booking->status)->toBe(BookingStatus::CancellationRequested)
        ->and($booking->events()->where('visibility', 'public')->where('to_status', BookingStatus::CancellationRequested->value)->exists())->toBeTrue()
        ->and($case->user_id)->toBe($this->devotee->id)
        ->and($case->messages()->where('body', 'like', '%Family emergency%')->exists())->toBeTrue()
        ->and(AuditEvent::where('action', 'case.on_behalf_request')->where('actor_id', $this->support->id)->exists())->toBeTrue()
        ->and($booking->refunds()->count())->toBe(0);
});

test('a reschedule request attaches to an existing case and moves the booking', function () {
    $booking = paidBookingFor($this->devotee, 120);
    $case = SupportCase::factory()->create(['user_id' => $this->devotee->id, 'booking_id' => null]);

    $this->actingAs($this->support)->post("/admin/bookings/{$booking->id}/reschedule-request", [
        'reason' => 'Travelling that week.',
        'preferred_times' => 'Any evening next week',
        'case_id' => $case->id,
    ])->assertSessionHasNoErrors();

    expect($booking->refresh()->status)->toBe(BookingStatus::RescheduleRequested)
        ->and($case->refresh()->booking_id)->toBe($booking->id)
        ->and(SupportCase::query()->count())->toBe(1)
        ->and($case->messages()->where('body', 'like', '%Any evening next week%')->exists())->toBeTrue();
});

test('a request on a booking that cannot transition is still logged publicly', function () {
    $booking = Booking::factory()->status(BookingStatus::UnderReview)->create(['user_id' => $this->devotee->id]);

    $this->actingAs($this->support)->post("/admin/bookings/{$booking->id}/reschedule-request", ['reason' => 'Wants a different date.'])
        ->assertSessionHasNoErrors();

    expect($booking->refresh()->status)->toBe(BookingStatus::UnderReview)
        ->and($booking->events()->where('type', 'request')->where('visibility', 'public')->exists())->toBeTrue();

    $closed = Booking::factory()->status(BookingStatus::Cancelled)->create();
    $this->actingAs($this->support)->post("/admin/bookings/{$closed->id}/cancellation-request", ['reason' => 'Already cancelled'])
        ->assertSessionHasErrors('domain');
});

test('on-behalf requests need the support permission', function () {
    $booking = paidBookingFor($this->devotee, 120);

    $this->actingAs(User::factory()->staff(Role::FinanceApprover)->create())
        ->post("/admin/bookings/{$booking->id}/cancellation-request", ['reason' => 'Trying anyway'])
        ->assertForbidden();
});

test('an operator processes a recorded cancellation under the accepted policy', function () {
    $booking = paidBookingFor($this->devotee, 120);
    $this->actingAs($this->support)->post("/admin/bookings/{$booking->id}/cancellation-request", ['reason' => 'Cannot attend.']);
    $case = SupportCase::query()->where('booking_id', $booking->id)->sole();
    $booking->refresh();

    $this->actingAs($this->support)->post("/admin/support/{$case->id}/process-cancellation", ['reason' => 'Requested', 'version' => $booking->version])
        ->assertForbidden();

    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)->get("/admin/support/{$case->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('onBehalf.can_process', true)
            ->where('onBehalf.estimate.percent', 100));

    $this->actingAs($operator)->post("/admin/support/{$case->id}/process-cancellation", ['reason' => 'Devotee request', 'version' => $booking->version - 1])
        ->assertSessionHasErrors('domain');

    $this->actingAs($operator)->post("/admin/support/{$case->id}/process-cancellation", ['reason' => 'Devotee request by phone', 'version' => $booking->version])
        ->assertSessionHasNoErrors();

    $booking->refresh();
    $refund = $booking->refunds()->sole();

    expect($booking->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->cancelled_by)->toBe('support')
        ->and($refund->amount_minor)->toBe(350000)
        ->and($refund->status)->toBe(RefundStatus::Requested)
        ->and($refund->requested_by)->toBe($operator->id)
        ->and(AuditEvent::where('action', 'case.cancellation_processed')->exists())->toBeTrue();
});

test('support cannot approve refunds or change prices', function () {
    $booking = paidBookingFor($this->devotee, 120);
    $refund = app(RefundService::class)->request($booking, 10000, 'goodwill', User::factory()->staff(Role::BookingOperator)->create());
    $service = Service::factory()->create();

    $this->actingAs($this->support)->post("/admin/refunds/{$refund->id}/approve")->assertForbidden();
    $this->actingAs($this->support)->post("/admin/bookings/{$booking->id}/offer", ['total_minor' => 1])->assertForbidden();
    $this->actingAs($this->support)->put("/admin/services/{$service->id}", ['base_price_minor' => 1])->assertForbidden();

    expect($refund->refresh()->status)->toBe(RefundStatus::Requested);
});

test('the support index filters by due date, a specific assignee and source', function () {
    $other = User::factory()->staff(Role::SupportAgent)->create();
    $overdue = SupportCase::factory()->create(['due_at' => now()->subHour(), 'assignee_id' => $other->id, 'source' => 'phone']);
    $later = SupportCase::factory()->create(['due_at' => now()->addDays(3), 'source' => 'account']);
    SupportCase::factory()->create(['due_at' => now()->subHour(), 'status' => CaseStatus::Resolved]);

    $ids = fn (string $query) => collect($this->actingAs($this->support)->get('/admin/support?'.$query)->viewData('page')['props']['cases']['data'])->pluck('id')->all();

    expect($ids('due=overdue'))->toBe([$overdue->id])
        ->and($ids('due=week'))->toBe([$later->id])
        ->and($ids('assignee='.$other->id))->toBe([$overdue->id])
        ->and($ids('source=phone'))->toBe([$overdue->id]);

    $this->actingAs($this->support)->get('/admin/support?due=overdue&assignee='.$other->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.due', 'overdue')
            ->where('filters.assignee', (string) $other->id)
            ->has('assigneeOptions'));
});

test('staff downloads from the case page record the chosen purpose', function () {
    Storage::fake('local');
    $booking = paidBookingFor($this->devotee, 120);
    Storage::disk('local')->put('attachments/plan.pdf', '%PDF-1.4 plan');
    $attachment = Attachment::create([
        'booking_id' => $booking->id, 'user_id' => $this->devotee->id, 'kind' => 'floor_plan', 'disk' => 'local',
        'path' => 'attachments/plan.pdf', 'original_name' => 'plan.pdf', 'mime' => 'application/pdf', 'size' => 13,
        'scan_status' => ScanStatus::Clean, 'visible_to_owner' => true,
    ]);
    $case = SupportCase::factory()->create(['booking_id' => $booking->id, 'user_id' => $this->devotee->id]);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($this->support)->get("/admin/support/{$case->id}")
        ->assertInertia(fn (Assert $page) => $page->where('attachments', []));

    $this->actingAs($operator)->get("/admin/support/{$case->id}")
        ->assertInertia(fn (Assert $page) => $page->has('attachments', 1)->has('accessPurposes', 4));

    $url = app(AttachmentService::class)->temporaryUrl($attachment);

    $this->actingAs($operator)->get($url.'&purpose=support_case')->assertOk();
    $this->actingAs($operator)->get($url)->assertOk();

    $reasons = AuditEvent::where('action', 'attachment.downloaded')->orderBy('id')->pluck('reason')->all();
    expect($reasons)->toBe(['Support case', 'Operational access']);
});
