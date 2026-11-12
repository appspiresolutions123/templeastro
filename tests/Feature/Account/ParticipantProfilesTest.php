<?php

use App\Models\Consent;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
});

test('a saved profile is stored encrypted with the permission and consent recorded', function () {
    $this->actingAs($this->user)->post('/en/account/participants', [
        'display_name' => 'Lakshmi',
        'relation' => 'Parent',
        'birth_date' => '1960-02-14',
        'birth_time' => '05:30',
        'birth_time_certainty' => 'approximate',
        'birth_place' => 'Guntur',
        'gotra_unknown' => true,
        'permission' => true,
    ])->assertSessionHasNoErrors();

    $participant = Participant::sole();

    expect($participant->user_id)->toBe($this->user->id)
        ->and($participant->gotra)->toBe('Unknown')
        ->and($participant->birth_place)->toBe('Guntur')
        ->and($participant->permission_confirmed_at)->not->toBeNull()
        ->and(DB::table('participants')->value('birth_place'))->not->toBe('Guntur')
        ->and(Consent::where('purpose', 'participant_profile')->where('granted', true)->count())->toBe(1);
});

test('saving a profile requires the adult\'s permission and an adult birth date', function () {
    $this->actingAs($this->user)->post('/en/account/participants', [
        'display_name' => 'Child',
        'birth_date' => now()->subYears(10)->toDateString(),
        'birth_time_certainty' => 'unknown',
        'permission' => false,
    ])->assertSessionHasErrors(['permission', 'birth_date']);

    expect(Participant::count())->toBe(0);
});

test('an unknown birth time discards any time entered', function () {
    $participant = Participant::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->put("/en/account/participants/{$participant->id}", [
        'display_name' => 'Ananya',
        'birth_time' => '06:45',
        'birth_time_certainty' => 'unknown',
        'gotra' => 'Kashyapa',
        'permission' => true,
    ])->assertSessionHasNoErrors();

    $participant->refresh();

    expect($participant->birth_time)->toBeNull()
        ->and($participant->gotra)->toBe('Kashyapa')
        ->and($participant->display_name)->toBe('Ananya');
});

test('deleting a profile removes the row and records consent withdrawal', function () {
    $participant = Participant::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->delete("/en/account/participants/{$participant->id}")->assertRedirect();

    expect(Participant::find($participant->id))->toBeNull()
        ->and(Consent::where('purpose', 'participant_profile')->where('granted', false)->where('subject_id', (string) $participant->id)->exists())->toBeTrue();
});
