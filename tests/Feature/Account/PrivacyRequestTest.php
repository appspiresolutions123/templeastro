<?php

use App\Enums\BookingStatus;
use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\Participant;
use App\Models\PrivacyRequest;
use App\Models\User;
use App\Services\Account\DataExportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->user = User::factory()->create(['marketing_opt_in' => true]);
});

test('an export is generated immediately with the owner\'s decrypted data and a 24 hour link', function () {
    Booking::factory()->status(BookingStatus::Submitted)->create(['user_id' => $this->user->id, 'intake' => ['question' => 'Career guidance']]);
    Participant::factory()->create(['user_id' => $this->user->id, 'gotra' => 'Atreya']);

    $this->actingAs($this->user)->post('/en/account/privacy/export')->assertRedirect();

    $export = PrivacyRequest::sole();

    expect($export->type)->toBe(PrivacyRequestType::Export)
        ->and($export->status)->toBe(PrivacyRequestStatus::Completed)
        ->and($export->export_expires_at->between(now()->addHours(23), now()->addHours(24)))->toBeTrue();

    $response = $this->get(app(DataExportService::class)->downloadUrl($export))->assertOk();
    $data = json_decode($response->streamedContent(), true);

    expect($data['profile']['email'])->toBe($this->user->email)
        ->and($data['bookings'][0]['intake']['question'])->toBe('Career guidance')
        ->and($data['saved_participants'][0]['gotra'])->toBe('Atreya');
});

test('export links stop working after they expire', function () {
    $export = app(DataExportService::class)->export($this->user);
    $url = app(DataExportService::class)->downloadUrl($export);

    $this->travel(25)->hours();

    $this->actingAs($this->user)->get($url)->assertForbidden();
    expect(app(DataExportService::class)->downloadUrl($export->fresh()))->toBeNull();
});

test('an unsigned export link is refused', function () {
    $export = app(DataExportService::class)->export($this->user);

    $this->actingAs($this->user)->get("/en/account/privacy/exports/{$export->id}")->assertForbidden();
});

test('a deletion request records retained categories, stops marketing and can sign out other devices', function () {
    $other = User::factory()->create();
    DB::table('sessions')->insert([
        ['id' => 'other-device', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ['id' => 'someone-else', 'user_id' => $other->id, 'payload' => '', 'last_activity' => now()->getTimestamp()],
    ]);

    $this->actingAs($this->user)->post('/en/account/privacy/deletion', ['confirm' => true, 'revoke_sessions' => true])->assertRedirect();

    $request = PrivacyRequest::sole();

    expect($request->type)->toBe(PrivacyRequestType::Deletion)
        ->and($request->status)->toBe(PrivacyRequestStatus::Requested)
        ->and($request->retained_categories)->toContain('payments_and_refunds', 'audit_log')
        ->and($this->user->fresh()->marketing_opt_in)->toBeFalse()
        ->and(Consent::where('purpose', 'marketing')->where('granted', false)->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'other-device')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue();

    $this->post('/en/account/privacy/deletion', ['confirm' => true])->assertSessionHas('error_code', 'DUPLICATE_REQUEST');
    expect(PrivacyRequest::count())->toBe(1);
});

test('withdrawing consent for saved profiles deletes them and is recorded', function () {
    Participant::factory()->count(2)->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->post('/en/account/privacy/consents', ['purpose' => 'participant_profiles']);

    expect($this->user->savedParticipants()->count())->toBe(0)
        ->and(PrivacyRequest::where('type', PrivacyRequestType::ConsentWithdrawal)->where('status', PrivacyRequestStatus::Completed)->exists())->toBeTrue();
});
