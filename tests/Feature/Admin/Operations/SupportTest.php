<?php

use App\Enums\CaseStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\CorrectionRequest;
use App\Models\SupportCase;
use App\Models\Temple;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('public replies and internal notes stay separated', function () {
    $case = SupportCase::factory()->create();
    $agent = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($agent)->post("/admin/support/{$case->id}/replies", ['body' => 'We are checking with the priest.', 'await_user' => true])->assertRedirect();
    $this->actingAs($agent)->post("/admin/support/{$case->id}/notes", ['body' => 'Priest unreachable, escalate to operator.'])->assertRedirect();

    expect($case->refresh()->status)->toBe(CaseStatus::AwaitingUser)
        ->and($case->publicMessages()->pluck('body')->all())->toBe(['We are checking with the priest.']);

    $this->actingAs($agent)->get("/admin/support/{$case->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/support/Show')
            ->has('publicMessages', 1)
            ->where('publicMessages.0.body', 'We are checking with the priest.')
            ->has('internalNotes', 1)
            ->where('internalNotes.0.body', 'Priest unreachable, escalate to operator.'));
});

test('triage updates assign, link a booking, stamp resolution and are audited', function () {
    $case = SupportCase::factory()->create();
    $booking = Booking::factory()->create();
    $agent = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($agent)->patch("/admin/support/{$case->id}", [
        'assignee_id' => $agent->id,
        'priority' => 'urgent',
        'status' => 'resolved',
        'booking_reference' => strtolower($booking->reference),
    ])->assertSessionHasNoErrors();

    $case->refresh();
    expect($case->assignee_id)->toBe($agent->id)
        ->and($case->booking_id)->toBe($booking->id)
        ->and($case->resolved_at)->not->toBeNull()
        ->and(AuditEvent::where('action', 'case.updated')->where('subject_id', $case->id)->exists())->toBeTrue();
});

test('linking an unknown booking reference is rejected', function () {
    $case = SupportCase::factory()->create();

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->patch("/admin/support/{$case->id}", ['priority' => 'normal', 'status' => 'open', 'booking_reference' => 'TA-NOPE00'])
        ->assertSessionHasErrors('booking_reference');
});

test('cases cannot be assigned to staff without support access', function () {
    $case = SupportCase::factory()->create();
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->patch("/admin/support/{$case->id}", ['assignee_id' => $editor->id, 'priority' => 'normal', 'status' => 'open'])
        ->assertSessionHasErrors('assignee_id');
});

test('approving a correction records the decision without editing the temple', function () {
    $temple = Temple::factory()->create(['name' => 'Sri Venkateswara Temple']);
    $correction = CorrectionRequest::create([
        'subject_type' => Temple::class,
        'subject_id' => $temple->id,
        'field' => 'name',
        'proposed_text' => 'Sri Venkateswara Swamy Temple',
    ]);
    $agent = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($agent)->post("/admin/corrections/{$correction->id}/decision", ['decision' => 'approved', 'reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs($agent)->post("/admin/corrections/{$correction->id}/decision", ['decision' => 'approved', 'reason' => 'Matches the official board listing'])
        ->assertSessionHasNoErrors();

    $correction->refresh();
    expect($correction->status)->toBe('approved')
        ->and($correction->reviewer_id)->toBe($agent->id)
        ->and($correction->decided_at)->not->toBeNull()
        ->and($temple->refresh()->name)->toBe('Sri Venkateswara Temple')
        ->and(AuditEvent::where('action', 'correction.approved')->exists())->toBeTrue();

    $this->actingAs($agent)->get('/admin/support?tab=corrections')
        ->assertInertia(fn (Assert $page) => $page->where('corrections.data.0.subject_label', 'Sri Venkateswara Temple'));
});

test('content editors and finance cannot work support cases', function (Role $role) {
    $case = SupportCase::factory()->create();
    $user = User::factory()->staff($role)->create();

    $this->actingAs($user)->get('/admin/support')->assertForbidden();
    $this->actingAs($user)->post("/admin/support/{$case->id}/replies", ['body' => 'Hello'])->assertForbidden();
})->with([Role::ContentEditor, Role::FinanceApprover]);
