<?php

use App\Enums\ProviderType;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Models\AuditEvent;
use App\Models\Provider;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('the provider directory sorts by column and pages with a validated per_page', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    Provider::factory()->create(['name' => 'Bhaskar Sastry']);
    Provider::factory()->create(['name' => 'Anand Rao']);
    Provider::factory()->create(['name' => 'Chandra Sekhar']);

    $names = fn (string $query) => collect($this->actingAs($admin)->get('/admin/providers?'.$query)->assertOk()
        ->viewData('page')['props']['providers']['data'])->pluck('name')->all();

    expect($names(''))->toBe(['Anand Rao', 'Bhaskar Sastry', 'Chandra Sekhar'])
        ->and($names('sort=-name'))->toBe(['Chandra Sekhar', 'Bhaskar Sastry', 'Anand Rao']);

    $this->actingAs($admin)->get('/admin/providers?per_page=10&sort=-name')
        ->assertInertia(fn (Assert $page) => $page
            ->where('providers.per_page', 10)
            ->where('filters.sort', '-name'));

    $this->actingAs($admin)->get('/admin/providers?per_page=7&sort=password')
        ->assertInertia(fn (Assert $page) => $page
            ->where('providers.per_page', 25)
            ->where('filters.sort', ''));
});

test('unknown provider filter values are dropped instead of erroring', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    Provider::factory()->ofType(ProviderType::Priest)->create();
    Provider::factory()->ofType(ProviderType::Astrologer)->create();

    $this->actingAs($admin)->get('/admin/providers?type=wizard&verification=bogus&city=abc&published=maybe')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('providers.data', 2)
            ->where('filters.type', '')
            ->where('filters.verification', '')
            ->where('filters.city', '')
            ->where('filters.published', ''));

    $this->actingAs($admin)->get('/admin/providers?type=astrologer')
        ->assertInertia(fn (Assert $page) => $page->has('providers.data', 1)->where('providers.data.0.type', 'astrologer'));
});

test('quick-view counts include drafts and suspended providers', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    Provider::factory()->create(['verification_status' => VerificationStatus::Draft]);
    Provider::factory()->create(['verification_status' => VerificationStatus::Suspended]);

    $this->actingAs($admin)->get('/admin/providers')
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.draft', 1)
            ->where('counts.suspended', 1));
});

test('the provider export needs a purpose, is audited and leaves out contact details', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    Provider::factory()->ofType(ProviderType::Priest)->create(['name' => 'Export Priest', 'contact_email' => 'secret@example.test', 'contact_phone' => '+919999900000']);
    Provider::factory()->ofType(ProviderType::Astrologer)->create(['name' => 'Other Astrologer']);

    $this->actingAs($admin)->get('/admin/providers/export')->assertSessionHasErrors('purpose');

    $response = $this->actingAs($admin)->get('/admin/providers/export?type=priest&purpose=Quarterly+verification+review')->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain('Export Priest')
        ->not->toContain('Other Astrologer')
        ->not->toContain('secret@example.test')
        ->not->toContain('9999900000');

    $event = AuditEvent::query()->where('action', 'providers.exported')->sole();
    expect($event->reason)->toBe('Quarterly verification review')
        ->and($event->meta['filters'])->toMatchArray(['type' => 'priest']);
});

test('the provider export is limited to staff who manage providers', function () {
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get('/admin/providers/export?purpose=Looking+around')
        ->assertForbidden();
});
