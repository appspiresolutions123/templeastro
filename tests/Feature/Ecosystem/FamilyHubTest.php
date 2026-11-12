<?php

use App\Enums\FamilyDateKind;
use App\Enums\PrivacyRequestStatus;
use App\Enums\Role;
use App\Enums\ServiceDomain;
use App\Models\Booking;
use App\Models\FamilyDate;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\Participant;
use App\Models\PrivacyRequest;
use App\Models\SavedItem;
use App\Models\Service;
use App\Models\Temple;
use App\Models\User;
use App\Services\Account\DataExportService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
});

test('the hub shows members, family dates and one timeline across bookings, festivals and family dates', function () {
    $member = Participant::factory()->create(['user_id' => $this->user->id, 'display_name' => 'Karthik', 'birth_date' => '1988-'.now('Asia/Kolkata')->addDays(3)->format('m-d'), 'nakshatra' => 'Hasta']);
    $soon = now('Asia/Kolkata')->addDays(10);
    FamilyDate::factory()->create(['user_id' => $this->user->id, 'kind' => FamilyDateKind::WeddingAnniversary, 'label' => 'Our anniversary', 'month' => $soon->month, 'day' => $soon->day]);
    $festival = Festival::factory()->create(['name' => 'Karthika Purnima']);
    FestivalOccurrence::factory()->for($festival)->on(now('Asia/Kolkata')->addDays(20)->toDateString())->create();
    Booking::factory()->create(['user_id' => $this->user->id, 'preferred_date' => now()->addDays(7)->toDateString()]);
    FamilyDate::factory()->create(['label' => 'Someone else’s birthday', 'month' => $soon->month, 'day' => $soon->day]);

    $this->actingAs($this->user)->get('/en/account/family')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/Family')
            ->where('members.0.display_name', 'Karthik')
            ->where('members.0.nakshatra', 'Hasta')
            ->has('dates', 1)
            ->where('dates.0.label', 'Our anniversary')
            ->where('timeline', fn ($items) => collect($items)->pluck('kind')->unique()->sort()->values()->all() === ['booking', 'family', 'festival']
                && collect($items)->pluck('title')->contains('Karthik’s birthday')
                && ! collect($items)->pluck('title')->contains('Someone else’s birthday')));
});

test('family dates are created encrypted, validated, updated and deleted by their owner', function () {
    $member = Participant::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->post('/en/account/family/dates', [
        'kind' => 'death_anniversary',
        'label' => 'Thatha’s shraddham',
        'participant_id' => $member->id,
        'month' => 11,
        'day' => 4,
        'tithi_note' => 'Karthika Krishna Dashami',
    ])->assertSessionHasNoErrors();

    $date = FamilyDate::sole();
    expect($date->user_id)->toBe($this->user->id)
        ->and($date->tithi_note)->toBe('Karthika Krishna Dashami')
        ->and(DB::table('family_dates')->value('label'))->not->toBe('Thatha’s shraddham');

    $this->actingAs($this->user)->post('/en/account/family/dates', ['kind' => 'birthday', 'label' => 'Impossible', 'month' => 2, 'day' => 30])
        ->assertSessionHasErrors('day');

    $this->actingAs($this->user)->put("/en/account/family/dates/{$date->id}", ['kind' => 'other', 'label' => 'Annual pooja', 'month' => 1, 'day' => 14])
        ->assertSessionHasNoErrors();
    expect($date->refresh()->label)->toBe('Annual pooja')->and($date->participant_id)->toBeNull();

    $this->actingAs($this->user)->delete("/en/account/family/dates/{$date->id}")->assertSessionHasNoErrors();
    expect(FamilyDate::count())->toBe(0);
});

test('nobody can read, change or link another devotee’s family records', function () {
    $other = User::factory()->create();
    $theirDate = FamilyDate::factory()->create(['user_id' => $other->id]);
    $theirMember = Participant::factory()->create(['user_id' => $other->id, 'display_name' => 'Not yours']);

    $this->actingAs($this->user)->put("/en/account/family/dates/{$theirDate->id}", ['kind' => 'birthday', 'label' => 'Mine now', 'month' => 1, 'day' => 1])->assertNotFound();
    $this->actingAs($this->user)->delete("/en/account/family/dates/{$theirDate->id}")->assertNotFound();
    $this->actingAs($this->user)->post('/en/account/family/dates', ['kind' => 'birthday', 'label' => 'Linked', 'participant_id' => $theirMember->id, 'month' => 1, 'day' => 1])
        ->assertSessionHasErrors('participant_id');

    $this->actingAs($this->user)->get('/en/account/family')
        ->assertInertia(fn (Assert $page) => $page->has('members', 0)->has('dates', 0));

    expect($theirDate->refresh()->label)->not->toBe('Mine now');
});

test('the hub requires a signed-in devotee', function () {
    $this->get('/en/account/family')->assertRedirect();
});

test('a booking link from the hub prefills only the devotee’s own family member', function () {
    $service = Service::factory()->create(['domain' => ServiceDomain::Astrology, 'requires_birth_details' => true, 'delivery_modes' => ['online']]);
    $mine = Participant::factory()->create(['user_id' => $this->user->id]);
    $theirs = Participant::factory()->create();

    $this->actingAs($this->user)->get("/en/book/{$service->id}/details?for={$mine->id}")
        ->assertInertia(fn (Assert $page) => $page->where('prefillParticipantId', $mine->id)->where('savedParticipants.0.id', $mine->id));

    $this->actingAs($this->user)->get("/en/book/{$service->id}/details?for={$theirs->id}")
        ->assertInertia(fn (Assert $page) => $page->where('prefillParticipantId', null));
});

test('birth star and moon sign are saved on a family member', function () {
    $this->actingAs($this->user)->post('/en/account/participants', [
        'display_name' => 'Lakshmi',
        'relation' => 'Parent',
        'birth_time_certainty' => 'unknown',
        'nakshatra' => 'Rohini',
        'rashi' => 'Vrishabha',
        'permission' => true,
    ])->assertSessionHasNoErrors();

    expect(Participant::sole()->nakshatra)->toBe('Rohini')->and(Participant::sole()->rashi)->toBe('Vrishabha');

    $this->actingAs($this->user)->post('/en/account/participants', [
        'display_name' => 'Invalid',
        'birth_time_certainty' => 'unknown',
        'nakshatra' => 'Pluto',
        'permission' => true,
    ])->assertSessionHasErrors('nakshatra');
});

test('the data export includes family members, family dates and saved items', function () {
    Participant::factory()->create(['user_id' => $this->user->id, 'display_name' => 'Karthik', 'nakshatra' => 'Hasta']);
    FamilyDate::factory()->shraddham()->create(['user_id' => $this->user->id]);
    $temple = Temple::factory()->create(['name' => 'Chilkur Balaji Temple']);
    SavedItem::factory()->create(['user_id' => $this->user->id, 'type' => 'temple', 'item_id' => $temple->id]);

    $export = app(DataExportService::class)->build($this->user);

    expect($export['saved_participants'][0]['nakshatra'])->toBe('Hasta')
        ->and($export['family_dates'][0])->toMatchArray(['kind' => 'death_anniversary', 'label' => 'Grandfather’s shraddham', 'tithi_note' => 'Ashvayuja Krishna Dashami'])
        ->and($export['saved_items'][0])->toMatchArray(['type' => 'temple', 'title' => 'Chilkur Balaji Temple']);
});

test('withdrawing profile consent and account deletion remove family data', function () {
    $member = Participant::factory()->create(['user_id' => $this->user->id]);
    FamilyDate::factory()->create(['user_id' => $this->user->id, 'participant_id' => $member->id]);
    $unlinked = FamilyDate::factory()->create(['user_id' => $this->user->id]);
    SavedItem::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->post('/en/account/privacy/consents', ['purpose' => 'participant_profiles'])->assertSessionHasNoErrors();
    expect(FamilyDate::query()->pluck('id')->all())->toBe([$unlinked->id]);

    $request = PrivacyRequest::create(['user_id' => $this->user->id, 'type' => 'deletion', 'status' => PrivacyRequestStatus::Processing, 'verified_at' => now()]);
    $admin = User::factory()->staff(Role::Admin)->create();
    $this->actingAs($admin)->post("/admin/privacy/{$request->id}/complete", ['retained_categories' => ['bookings']])->assertSessionHasNoErrors();

    expect(FamilyDate::where('user_id', $this->user->id)->count())->toBe(0)
        ->and(SavedItem::where('user_id', $this->user->id)->count())->toBe(0);
});
