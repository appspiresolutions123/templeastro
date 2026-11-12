<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\City;
use App\Models\PanchangamDay;
use App\Models\PanchangamDraft;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * @return array<string, mixed>
 */
function manualDay(City $city, array $overrides = []): array
{
    return array_replace_recursive([
        'city_id' => $city->id,
        'date' => '2026-11-20',
        'convention' => 'amanta',
        'timezone' => 'Asia/Kolkata',
        'weekday' => 'Friday',
        'sunrise' => '06:21',
        'sunset' => '17:42',
        'moonrise' => '',
        'samvatsara' => 'Vishvavasu',
        'ayana' => 'Dakshinayana',
        'ritu' => 'Hemanta',
        'masa' => 'Kartika',
        'paksha' => 'Shukla',
        'tithi' => ['name' => 'Pratipada', 'ends_at' => '2026-11-21T02:14', 'next' => 'Dvitiya'],
        'nakshatra' => ['name' => 'Anuradha', 'ends_at' => '2026-11-20T18:05', 'next' => 'Jyeshtha'],
        'yoga' => ['name' => 'Shobhana', 'ends_at' => '', 'next' => ''],
        'karana' => ['name' => 'Bava', 'ends_at' => '2026-11-20T13:30', 'next' => 'Balava'],
        'windows' => [['kind' => 'inauspicious', 'name' => 'Rahu kalam', 'starts' => '10:30', 'ends' => '11:55', 'note' => '']],
        'notes' => 'Entered from the temple almanac.',
        'source' => 'Sri Venkateswara Panchangam 2026-27',
        'source_rights' => 'Used with written permission',
    ], $overrides);
}

test('a contributor drafts a day and a different reviewer publishes it to the public page', function () {
    $city = City::factory()->create(['slug' => 'hyderabad']);
    $contributor = User::factory()->staff(Role::PanchangamContributor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($contributor)->post('/admin/panchangam', manualDay($city) + ['submit_for_review' => true])
        ->assertSessionHasNoErrors();

    $draft = PanchangamDraft::query()->firstOrFail();

    expect($draft->status)->toBe('in_review')
        ->and($draft->version)->toBe(1)
        ->and($draft->data['tithi'])->toBe(['name' => 'Pratipada', 'ends_at' => '2026-11-21T02:14:00+05:30', 'next' => 'Dvitiya'])
        ->and($draft->data['yoga'])->toBe(['name' => 'Shobhana'])
        ->and($draft->data['sunrise'])->toBe('06:21:00')
        ->and($draft->data['windows'][0])->toBe(['kind' => 'inauspicious', 'name' => 'Rahu kalam', 'starts' => '10:30:00', 'ends' => '11:55:00'])
        ->and(PanchangamDay::query()->count())->toBe(0);

    $this->get('/en/panchangam/hyderabad/2026-11-20')
        ->assertInertia(fn (Assert $page) => $page->where('day', null));

    $this->actingAs($contributor)->post("/admin/panchangam/drafts/{$draft->id}/publish")->assertForbidden();

    $this->actingAs($reviewer)->get("/admin/panchangam/drafts/{$draft->id}")
        ->assertInertia(fn (Assert $page) => $page->component('admin/panchangam/Edit')->where('can.review', true)->where('can.edit', false));

    $this->actingAs($reviewer)->post("/admin/panchangam/drafts/{$draft->id}/publish")->assertSessionHasNoErrors();

    $day = PanchangamDay::query()->firstOrFail();
    expect($day->status)->toBe('published')
        ->and($day->version)->toBe(1)
        ->and($day->reviewed_by)->toBe($reviewer->id)
        ->and($draft->refresh()->status)->toBe('published')
        ->and(AuditEvent::query()->where('action', 'panchangam.published')->exists())->toBeTrue();

    $this->get('/en/panchangam/hyderabad/2026-11-20')
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.tithi.name', 'Pratipada')
            ->where('day.tithi.ends_at', '2026-11-21T02:14:00+05:30')
            ->where('day.source', 'Sri Venkateswara Panchangam 2026-27')
            ->where('day.windows.0.name', 'Rahu kalam'));
});

test('a correction keeps the published day until a reviewer publishes the new version', function () {
    $city = City::factory()->create(['slug' => 'vijayawada']);
    PanchangamDay::factory()->for($city)->on('2026-11-20')->create(['weekday' => 'Friday']);
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($editor)->get("/admin/panchangam/create?city={$city->id}&date=2026-11-20")
        ->assertInertia(fn (Assert $page) => $page->where('values.tithi.name', 'Tritiya')->where('live.version', 1));

    $this->actingAs($editor)->post('/admin/panchangam', manualDay($city, ['tithi' => ['name' => 'Chaturthi']]))->assertSessionHasNoErrors();
    $draft = PanchangamDraft::query()->firstOrFail();
    expect($draft->status)->toBe('draft')->and($draft->version)->toBe(2);

    $this->actingAs($editor)->post("/admin/panchangam/drafts/{$draft->id}/submit")->assertSessionHasNoErrors();
    $this->get('/en/panchangam/vijayawada/2026-11-20')->assertInertia(fn (Assert $page) => $page->where('day.tithi.name', 'Tritiya'));

    $this->actingAs($reviewer)->post("/admin/panchangam/drafts/{$draft->id}/publish")->assertSessionHasNoErrors();

    expect(PanchangamDay::query()->count())->toBe(1);
    $this->get('/en/panchangam/vijayawada/2026-11-20')
        ->assertInertia(fn (Assert $page) => $page->where('day.tithi.name', 'Chaturthi')->where('day.version', 2));
});

test('authors cannot publish their own drafts even with review permission', function () {
    $city = City::factory()->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($reviewer)->post('/admin/panchangam', manualDay($city) + ['submit_for_review' => true])->assertSessionHasNoErrors();
    $draft = PanchangamDraft::query()->firstOrFail();

    $this->actingAs($reviewer)->post("/admin/panchangam/drafts/{$draft->id}/publish")->assertSessionHasErrors('domain');

    expect($draft->refresh()->status)->toBe('in_review')
        ->and(PanchangamDay::query()->count())->toBe(0);
});

test('reviewers return drafts with a note and the author can edit and resubmit', function () {
    $city = City::factory()->create();
    $contributor = User::factory()->staff(Role::PanchangamContributor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($contributor)->post('/admin/panchangam', manualDay($city) + ['submit_for_review' => true]);
    $draft = PanchangamDraft::query()->firstOrFail();

    $this->actingAs($contributor)->put("/admin/panchangam/drafts/{$draft->id}", manualDay($city))->assertSessionHasErrors('domain');

    $this->actingAs($reviewer)->post("/admin/panchangam/drafts/{$draft->id}/return", ['note' => 'Nakshatra end time looks off.'])->assertSessionHasNoErrors();
    expect($draft->refresh()->status)->toBe('returned');

    $this->actingAs($contributor)->put("/admin/panchangam/drafts/{$draft->id}", manualDay($city, ['nakshatra' => ['ends_at' => '2026-11-20T19:05']]) + ['submit_for_review' => true])
        ->assertSessionHasNoErrors();

    expect($draft->refresh()->status)->toBe('in_review')
        ->and($draft->data['nakshatra']['ends_at'])->toBe('2026-11-20T19:05:00+05:30');
});

test('manual days are validated like imports', function () {
    $city = City::factory()->create(['is_panchangam_supported' => false]);
    $contributor = User::factory()->staff(Role::PanchangamContributor)->create();

    $this->actingAs($contributor)->post('/admin/panchangam', manualDay($city, [
        'weekday' => 'Monday',
        'tithi' => ['ends_at' => '2026-11-25T02:14'],
        'source_rights' => '',
    ]))->assertSessionHasErrors(['source_rights']);

    $this->actingAs($contributor)->post('/admin/panchangam', manualDay($city, [
        'weekday' => 'Monday',
        'tithi' => ['ends_at' => '2026-11-25T02:14'],
    ]))->assertSessionHasErrors(['city_id', 'weekday', 'tithi.ends_at']);

    expect(PanchangamDraft::query()->count())->toBe(0);
});

test('the panchangam editor follows its permissions', function () {
    $city = City::factory()->create();

    $this->actingAs(User::factory()->staff(Role::PanchangamContributor)->create())->get('/admin/panchangam')
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/panchangam/Index')->where('can.edit', true)->where('can.review', false));
    $this->actingAs(User::factory()->staff(Role::ContentReviewer)->create())->get('/admin/panchangam')->assertOk();
    $this->actingAs(User::factory()->staff(Role::TempleContributor)->create())->get('/admin/panchangam')->assertForbidden();
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->post('/admin/panchangam', manualDay($city))->assertForbidden();
});
