<?php

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\FamilyDateKind;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\FamilyDate;
use App\Models\Participant;
use App\Models\SavedItem;
use App\Models\Service;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Identity\LoginCodeService;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/BookingFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
});

test('bookings can be searched by reference or service title within a tab', function () {
    $homam = Booking::factory()->create(['user_id' => $this->user->id, 'service_id' => Service::factory()->create(['title' => 'Ganapathi Homam'])->id]);
    $vratham = Booking::factory()->create(['user_id' => $this->user->id, 'service_id' => Service::factory()->create(['title' => 'Satyanarayana Vratham'])->id]);
    Booking::factory()->create(['service_id' => Service::factory()->create(['title' => 'Ganapathi Homam'])->id]);

    $this->actingAs($this->user)->get('/en/account/bookings?q=homam')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', 'homam')
            ->has('bookings.data', 1)
            ->where('bookings.data.0.id', $homam->id)
            ->where('counts.upcoming', 1)
            ->where('counts.all', 1));

    $this->actingAs($this->user)->get('/en/account/bookings?q='.strtolower($vratham->reference))
        ->assertInertia(fn (Assert $page) => $page->has('bookings.data', 1)->where('bookings.data.0.id', $vratham->id));
});

test('bookings filter by service type and an IST date range on the scheduled or preferred date', function () {
    $early = Booking::factory()->create(['user_id' => $this->user->id, 'preferred_date' => '2030-03-05']);
    $scheduled = paidBookingFor($this->user, 96);
    $scheduledDay = $scheduled->scheduled_start->setTimezone('Asia/Kolkata')->toDateString();
    Booking::factory()->create(['user_id' => $this->user->id, 'preferred_date' => '2030-04-20']);

    $this->actingAs($this->user)->get('/en/account/bookings?tab=all&from=2030-03-01&to=2030-03-31')
        ->assertInertia(fn (Assert $page) => $page->has('bookings.data', 1)->where('bookings.data.0.id', $early->id));

    $this->actingAs($this->user)->get("/en/account/bookings?from={$scheduledDay}&to={$scheduledDay}")
        ->assertInertia(fn (Assert $page) => $page->has('bookings.data', 1)->where('bookings.data.0.id', $scheduled->id));

    $this->actingAs($this->user)->get('/en/account/bookings?domain=astrology')
        ->assertInertia(fn (Assert $page) => $page->where('filters.domain', 'astrology')->has('bookings.data', 0)->where('counts.upcoming', 0));
});

test('bookings sort soonest first by default and latest first on request', function () {
    $later = Booking::factory()->create(['user_id' => $this->user->id, 'preferred_date' => now()->addDays(20)->toDateString()]);
    $sooner = Booking::factory()->create(['user_id' => $this->user->id, 'preferred_date' => now()->addDays(5)->toDateString()]);

    $this->actingAs($this->user)->get('/en/account/bookings')
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', 'soonest')->where('bookings.data.0.id', $sooner->id));

    $this->actingAs($this->user)->get('/en/account/bookings?sort=latest')
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', 'latest')->where('bookings.data.0.id', $later->id));

    $this->actingAs($this->user)->get('/en/account/bookings?tab=past')
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', 'recent'));
});

test('unknown or malformed booking filters fall back to safe defaults', function () {
    Booking::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->get('/en/account/bookings?tab=everything&domain=x&sort=random&from=2030-02-31&to=yesterday&q=%25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.tab', 'upcoming')
            ->where('filters.domain', null)
            ->where('filters.sort', 'soonest')
            ->where('filters.from', null)
            ->where('filters.to', null)
            ->has('bookings.data', 1));

    $this->actingAs($this->user)->get('/en/account/bookings?from=2030-05-01&to=2030-01-01')
        ->assertInertia(fn (Assert $page) => $page->where('filters.from', '2030-01-01')->where('filters.to', '2030-05-01'));
});

test('the account navigation counts bookings needing action and cases awaiting a reply', function () {
    Booking::factory()->status(BookingStatus::OfferIssued)->create(['user_id' => $this->user->id]);
    Booking::factory()->status(BookingStatus::OfferIssued)->create();
    SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::AwaitingUser]);
    SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::Open]);

    $this->actingAs($this->user)->get('/en/account/profile')
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountNav.actionRequired', 1)
            ->where('accountNav.awaitingReply', 1));
});

test('support cases filter by status and search subject or reference', function () {
    $awaiting = SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::AwaitingUser, 'subject' => 'Samagri list question']);
    SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::Open, 'subject' => 'Refund timing']);
    $resolved = SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::Resolved, 'subject' => 'Receipt copy']);
    SupportCase::factory()->create(['status' => CaseStatus::AwaitingUser, 'subject' => 'Samagri list question']);

    $this->actingAs($this->user)->get('/en/account/support?status=awaiting')
        ->assertInertia(fn (Assert $page) => $page
            ->has('cases.data', 1)
            ->where('cases.data.0.id', $awaiting->id)
            ->where('counts', ['all' => 3, 'open' => 2, 'awaiting' => 1, 'closed' => 1])
            ->where('hasAnyCase', true));

    $this->actingAs($this->user)->get('/en/account/support?q=samagri')
        ->assertInertia(fn (Assert $page) => $page->has('cases.data', 1)->where('counts.all', 1));

    $this->actingAs($this->user)->get('/en/account/support?q='.$resolved->reference.'&status=bogus')
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', null)->has('cases.data', 1)->where('cases.data.0.id', $resolved->id));
});

test('a devotee can mark their own open case as resolved and reopen it later', function () {
    $case = SupportCase::factory()->create(['user_id' => $this->user->id, 'status' => CaseStatus::AwaitingUser]);

    $this->actingAs($this->user)->post("/en/account/support/{$case->id}/resolve")->assertRedirect();

    expect($case->refresh()->status)->toBe(CaseStatus::Resolved)
        ->and($case->resolved_at)->not->toBeNull()
        ->and($case->messages()->where('author_type', 'user')->count())->toBe(1);

    $this->actingAs($this->user)->post("/en/account/support/{$case->id}/resolve")->assertSessionHasErrors('resolve');
    $this->actingAs($this->user)->post("/en/account/support/{$case->id}/reopen")->assertRedirect();
    expect($case->refresh()->status)->toBe(CaseStatus::Open);

    $theirs = SupportCase::factory()->create(['status' => CaseStatus::Open]);
    $this->actingAs($this->user)->post("/en/account/support/{$theirs->id}/resolve")->assertNotFound();
    expect($theirs->refresh()->status)->toBe(CaseStatus::Open);
});

test('the family hub keeps its section and filters in the URL', function () {
    Participant::factory()->create(['user_id' => $this->user->id, 'display_name' => 'Karthik Sharma']);
    Participant::factory()->create(['user_id' => $this->user->id, 'display_name' => 'Saraswathi Iyer']);
    FamilyDate::factory()->create(['user_id' => $this->user->id, 'label' => 'Amma birthday', 'kind' => FamilyDateKind::Birthday]);
    FamilyDate::factory()->create(['user_id' => $this->user->id, 'label' => 'Wedding day', 'kind' => FamilyDateKind::WeddingAnniversary]);
    SavedItem::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->get('/en/account/family?tab=members&q=karthik')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.tab', 'members')
            ->has('members', 1)
            ->where('members.0.display_name', 'Karthik Sharma')
            ->has('allMembers', 2)
            ->where('counts.members', 2));

    $this->actingAs($this->user)->get('/en/account/family?tab=dates&kind=wedding_anniversary')
        ->assertInertia(fn (Assert $page) => $page
            ->has('dates', 1)
            ->where('dates.0.label', 'Wedding day')
            ->where('counts.kinds.birthday', 1));

    $this->actingAs($this->user)->get('/en/account/family?tab=saved&type=article')
        ->assertInertia(fn (Assert $page) => $page->has('saved', 0)->where('counts.saved', 1)->where('counts.types.temple', 1));

    $this->actingAs($this->user)->get('/en/account/family?tab=nope&kind=nope&type=nope&show=nope')
        ->assertInertia(fn (Assert $page) => $page->where('filters', ['tab' => 'upcoming', 'show' => null, 'q' => null, 'kind' => null, 'type' => null]));
});

test('the family timeline can show one kind of event', function () {
    Booking::factory()->create(['user_id' => $this->user->id, 'preferred_date' => now('Asia/Kolkata')->addDays(3)->toDateString()]);
    $soon = now('Asia/Kolkata')->addDays(5);
    FamilyDate::factory()->create(['user_id' => $this->user->id, 'label' => 'Amma birthday', 'month' => $soon->month, 'day' => $soon->day]);

    $this->actingAs($this->user)->get('/en/account/family?show=family')
        ->assertInertia(fn (Assert $page) => $page
            ->has('timeline', 1)
            ->where('timeline.0.kind', 'family')
            ->where('counts.timeline.booking', 1)
            ->where('counts.timeline.family', 1));
});

test('the dev inbox filters by channel', function () {
    Mail::fake();
    $user = User::factory()->create(['email' => 'devotee@example.com', 'phone' => '+91 98480 12345']);
    Consent::record($user, 'sms_notices');
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $user->id, 'scheduled_start' => now()->addDays(2)]);
    app(LoginCodeService::class)->issue('devotee@example.com', '127.0.0.1');
    app(Notifier::class)->bookingNotice($booking, 'booking_completed');

    $this->actingAs($user)->get('/en/account/dev-inbox?channel=sms')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.channel', 'sms')
            ->has('messages', 1)
            ->where('messages.0.channel', 'sms')
            ->where('counts.all', 3)
            ->where('counts.mail', 2));

    $this->actingAs($user)->get('/en/account/dev-inbox?channel=pigeon')
        ->assertInertia(fn (Assert $page) => $page->where('filters.channel', null)->has('messages', 3));
});
