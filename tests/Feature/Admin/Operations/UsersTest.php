<?php

use App\Enums\PrivacyRequestStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Participant;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function opsUsrSession(User $user): void
{
    DB::table('sessions')->insert([
        'id' => (string) str()->random(40),
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);
}

test('support agents see masked accounts but cannot change account status', function () {
    $devotee = User::factory()->create(['email' => 'ananya@example.com']);
    $support = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($support)->get('/admin/users?q=ANANYA@example.com')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/Index')
            ->has('users.data', 1)
            ->where('users.data.0.email', $devotee->maskedEmail()));

    $this->actingAs($support)->get("/admin/users/{$devotee->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('account.email', $devotee->maskedEmail()));

    $this->actingAs($support)->post("/admin/users/{$devotee->id}/suspend", ['reason' => 'Abuse'])->assertForbidden();

    expect($devotee->refresh()->status)->toBe('active')
        ->and(AuditEvent::where('action', 'user.viewed')->where('actor_id', $support->id)->exists())->toBeTrue();
});

test('a booking reference resolves to its owner', function () {
    $booking = Booking::factory()->create();

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get('/admin/users?q='.$booking->reference)
        ->assertInertia(fn (Assert $page) => $page->where('users.data.0.id', $booking->user_id));
});

test('suspending an account ends its sessions and is audited', function () {
    $devotee = User::factory()->create();
    opsUsrSession($devotee);
    opsUsrSession($devotee);
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->post("/admin/users/{$devotee->id}/suspend", ['reason' => ''])->assertSessionHasErrors('reason');

    $this->actingAs($admin)->post("/admin/users/{$devotee->id}/suspend", ['reason' => 'Fraudulent bookings'])->assertSessionHasNoErrors();

    expect($devotee->refresh()->status)->toBe('suspended')
        ->and(DB::table('sessions')->where('user_id', $devotee->id)->count())->toBe(0)
        ->and(AuditEvent::where('action', 'user.suspended')->where('reason', 'Fraudulent bookings')->exists())->toBeTrue();
});

test('staff cannot suspend themselves', function () {
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->post("/admin/users/{$admin->id}/suspend", ['reason' => 'Testing'])->assertRedirect();

    expect($admin->refresh()->status)->toBe('active');
});

test('privacy deletion anonymises the account but keeps bookings', function () {
    $devotee = User::factory()->create(['name' => 'Meera Krishnan', 'email' => 'meera@example.com', 'phone' => '+91 90000 11122']);
    Participant::factory()->count(2)->create(['user_id' => $devotee->id]);
    $booking = Booking::factory()->create(['user_id' => $devotee->id]);
    opsUsrSession($devotee);
    $request = PrivacyRequest::create(['user_id' => $devotee->id, 'type' => 'deletion', 'status' => 'requested']);
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->post("/admin/privacy/{$request->id}/complete", ['retained_categories' => ['bookings']])->assertRedirect();
    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Requested);

    $this->actingAs($admin)->post("/admin/privacy/{$request->id}/verify", ['note' => 'Signed-in request confirmed by email'])->assertSessionHasNoErrors();
    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Processing);

    $this->actingAs($admin)->post("/admin/privacy/{$request->id}/complete", [
        'retained_categories' => ['bookings', 'payments_refunds'],
        'notes' => 'Finance records retained.',
    ])->assertSessionHasNoErrors();

    $devotee->refresh();
    $request->refresh();

    expect($request->status)->toBe(PrivacyRequestStatus::Completed)
        ->and($request->retained_categories)->toBe(['bookings', 'payments_refunds'])
        ->and($devotee->name)->toBe('Deleted user')
        ->and($devotee->email)->toBe("deleted-{$devotee->id}@deleted.templeastro.invalid")
        ->and($devotee->phone)->toBeNull()
        ->and($devotee->status)->toBe('deleted')
        ->and(Participant::where('user_id', $devotee->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $devotee->id)->count())->toBe(0)
        ->and(Booking::whereKey($booking->id)->where('user_id', $devotee->id)->exists())->toBeTrue()
        ->and(AuditEvent::where('action', 'privacy.completed')->exists())->toBeTrue();
});

test('privacy processing requires the privacy permission', function () {
    $request = PrivacyRequest::create(['user_id' => User::factory()->create()->id, 'type' => 'export', 'status' => 'requested']);

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->post("/admin/privacy/{$request->id}/verify", ['note' => 'Looks fine'])
        ->assertForbidden();
});

test('a privacy export writes a private file that expires in a day', function () {
    Storage::fake('local');
    $request = PrivacyRequest::create(['user_id' => User::factory()->create()->id, 'type' => 'export', 'status' => 'processing', 'verified_at' => now()]);

    $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->post("/admin/privacy/{$request->id}/complete", ['retained_categories' => []])
        ->assertSessionHasNoErrors();

    $request->refresh();
    expect($request->export_path)->toBe("privacy-exports/{$request->id}.json")
        ->and($request->export_expires_at->isFuture())->toBeTrue();
    Storage::disk('local')->assertExists($request->export_path);
});
