<?php

use App\Enums\Role;
use App\Models\City;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\HelpArticle;
use App\Models\RoleGrant;
use App\Models\Temple;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function scopedTemple(): Temple
{
    return Temple::create(['name' => 'Birla Mandir', 'slug' => 'birla-mandir-'.uniqid(), 'deity' => 'Venkateswara', 'city_id' => City::factory()->create()->id, 'status' => 'published']);
}

function scopedFestival(): Festival
{
    return Festival::create(['name' => 'Ugadi', 'slug' => 'ugadi-'.uniqid(), 'status' => 'published']);
}

test('temple contributors see, create and edit only temples', function () {
    $contributor = User::factory()->staff(Role::TempleContributor)->create();
    $temple = scopedTemple();
    $festival = scopedFestival();
    HelpArticle::create(['category' => 'booking', 'title' => 'How booking works', 'slug' => 'how-booking-works', 'body' => 'x', 'status' => 'draft']);

    $this->actingAs($contributor)->get('/admin/content')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/content/Index')
            ->where('items.total', 1)
            ->where('items.data.0.type', 'temple')
            ->has('types', 1)
            ->where('types.0.value', 'temple')
            ->where('scoped', true));

    $this->actingAs($contributor)->get('/admin/content?type=festival')->assertSessionHasErrors('type');
    $this->actingAs($contributor)->get("/admin/content/temple/{$temple->id}")->assertOk();
    $this->actingAs($contributor)->get("/admin/content/festival/{$festival->id}")->assertForbidden();
    $this->actingAs($contributor)->post('/admin/content/festival', ['title' => 'Bonalu'])->assertForbidden();
    $this->actingAs($contributor)->post('/admin/content/temple', ['title' => 'Chilkur Balaji', 'deity' => 'Venkateswara', 'city_id' => $temple->city_id])
        ->assertRedirect();

    expect(Temple::query()->where('name', 'Chilkur Balaji')->exists())->toBeTrue()
        ->and(Festival::query()->where('name', 'Bonalu')->exists())->toBeFalse();
});

test('festival contributors manage festivals and their occurrences only', function () {
    $contributor = User::factory()->staff(Role::FestivalContributor)->create();
    $festival = scopedFestival();
    $temple = scopedTemple();

    $this->actingAs($contributor)->get("/admin/content/festival/{$festival->id}")->assertOk();
    $this->actingAs($contributor)->get("/admin/content/temple/{$temple->id}")->assertForbidden();

    $this->actingAs($contributor)->post("/admin/festivals/{$festival->id}/occurrences", [
        'year' => 2027, 'region' => 'Telangana', 'starts_on' => '2027-03-29', 'is_primary' => true,
        'sources' => [['label' => 'Telangana government calendar', 'url' => 'https://example.org/calendar', 'checked_at' => now()->toDateString()]],
    ])->assertSessionHasNoErrors();

    expect(FestivalOccurrence::query()->where('festival_id', $festival->id)->count())->toBe(1);

    $templeContributor = User::factory()->staff(Role::TempleContributor)->create();
    $this->actingAs($templeContributor)->post("/admin/festivals/{$festival->id}/occurrences", ['year' => 2028, 'region' => 'Telangana', 'starts_on' => '2028-03-18'])
        ->assertForbidden();
});

test('library contributors see only library articles and cannot publish', function () {
    $contributor = User::factory()->staff(Role::LibraryContributor)->create();
    scopedTemple();

    $this->actingAs($contributor)->get('/admin/content')
        ->assertInertia(fn (Assert $page) => $page->where('items.total', 0)->has('types', 1)->where('types.0.value', 'article'));

    $this->actingAs($contributor)->get('/admin/reviews')->assertForbidden();
    $this->actingAs($contributor)->get('/admin/homepage')->assertForbidden();
});

test('content editors keep every content type', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    expect($editor->editableContentTypes())->toBe(['temple', 'festival', 'article', 'help', 'page', 'policy']);

    $this->actingAs($editor)->get('/admin/content')
        ->assertInertia(fn (Assert $page) => $page->has('types', 6)->where('scoped', false));
});

test('staff without any content permission cannot open the content list', function () {
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->get('/admin/content')->assertForbidden();
    $this->actingAs(User::factory()->staff(Role::PanchangamContributor)->create())->get('/admin/content')->assertForbidden();
});

test('contributor roles are granted immediately and show their descriptions on the access page', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($admin)->get('/admin/access')
        ->assertInertia(fn (Assert $page) => $page->where('roles', fn ($roles) => collect($roles)->contains(
            fn ($role) => $role['value'] === 'temple_contributor' && $role['second_approval'] === false && str_contains($role['description'], 'temple'),
        )));

    $this->actingAs($admin)->post('/admin/access', ['mode' => 'existing', 'user_id' => $staff->id, 'role' => 'festival_contributor', 'reason' => 'Festival season help'])
        ->assertSessionHasNoErrors();

    expect(RoleGrant::query()->where('user_id', $staff->id)->where('role', Role::FestivalContributor)->value('status'))->toBe('active');
});
