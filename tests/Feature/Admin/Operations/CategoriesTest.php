<?php

use App\Enums\Role;
use App\Enums\ServiceDomain;
use App\Models\Article;
use App\Models\AuditEvent;
use App\Models\LibraryCategory;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * @return array<string, mixed>
 */
function opsCategoryPayload(array $overrides = []): array
{
    return [
        'domain' => 'pooja',
        'name' => 'Navagraha Shanti',
        'slug' => '',
        'description' => 'Rituals for planetary peace.',
        'icon' => 'orbit',
        'sort' => null,
        'name_te' => 'నవగ్రహ శాంతి',
        'description_te' => 'గ్రహ శాంతి పూజలు.',
        ...$overrides,
    ];
}

/**
 * @return array<string, mixed>
 */
function opsLibraryCategoryPayload(array $overrides = []): array
{
    return [
        'name' => 'Stotras',
        'slug' => '',
        'description' => 'Hymns of praise.',
        'icon' => 'music',
        'accent' => '#3d6dff',
        'sort' => null,
        'name_te' => 'స్తోత్రాలు',
        'description_te' => null,
        ...$overrides,
    ];
}

test('the categories screen respects each permission', function () {
    $category = ServiceCategory::factory()->create();
    $library = LibraryCategory::factory()->create();

    $support = User::factory()->staff(Role::SupportAgent)->create();
    $this->actingAs($support)->get('/admin/categories')->assertForbidden();
    $this->actingAs($support)->post('/admin/categories/services', opsCategoryPayload())->assertForbidden();

    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $this->actingAs($operator)->get('/admin/categories')->assertForbidden();
    $this->actingAs($operator)->post('/admin/categories/library', opsLibraryCategoryPayload())->assertForbidden();
    $this->actingAs($operator)->put("/admin/categories/library/{$library->id}", opsLibraryCategoryPayload())->assertForbidden();
    $this->actingAs($operator)->delete("/admin/categories/library/{$library->id}")->assertForbidden();

    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $this->actingAs($editor)->get('/admin/categories?tab=services')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/categories/Index')
            ->where('tab', 'library')
            ->where('canManageLibrary', false)
            ->where('canManageServices', false)
            ->has('tabs', 1)
            ->has('serviceGroups', 0)
            ->where('libraryCategories.0.slug', $library->slug));
    $this->actingAs($editor)->post('/admin/categories/library', opsLibraryCategoryPayload())->assertForbidden();
    $this->actingAs($editor)->post('/admin/categories/library/reorder', ['ids' => [$library->id]])->assertForbidden();
    $this->actingAs($editor)->put("/admin/categories/services/{$category->id}", opsCategoryPayload())->assertForbidden();

    $admin = User::factory()->staff(Role::Admin)->create();
    $this->actingAs($admin)->get('/admin/categories')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'services')->where('canManageServices', true)->where('canManageLibrary', false)->has('tabs', 2)->has('serviceGroups', 3));
    $this->actingAs($admin)->delete("/admin/categories/library/{$library->id}")->assertForbidden();

    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $this->actingAs($reviewer)->get('/admin/categories')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'library')->where('canManageLibrary', true));
});

test('an admin creates and edits a service category with Telugu copy, and slugs are unique per domain', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    ServiceCategory::factory()->create(['domain' => ServiceDomain::Astrology, 'slug' => 'navagraha-shanti', 'sort' => 4]);
    ServiceCategory::factory()->create(['domain' => ServiceDomain::Pooja, 'slug' => 'homams', 'sort' => 2]);

    $this->actingAs($admin)->post('/admin/categories/services', opsCategoryPayload())->assertSessionHasNoErrors();

    $category = ServiceCategory::where('domain', 'pooja')->where('slug', 'navagraha-shanti')->sole();

    expect($category->sort)->toBe(3)
        ->and($category->icon)->toBe('orbit')
        ->and($category->translations['te'])->toBe(['name' => 'నవగ్రహ శాంతి', 'description' => 'గ్రహ శాంతి పూజలు.', 'approved' => true])
        ->and(AuditEvent::where('action', 'service_category.created')->where('actor_id', $admin->id)->exists())->toBeTrue();

    $this->actingAs($admin)->post('/admin/categories/services', opsCategoryPayload())->assertSessionHasErrors('slug');
    $this->actingAs($admin)->post('/admin/categories/services', opsCategoryPayload(['slug' => 'other', 'icon' => 'skull']))->assertSessionHasErrors('icon');

    $this->actingAs($admin)
        ->put("/admin/categories/services/{$category->id}", opsCategoryPayload(['domain' => 'vastu', 'name' => 'Graha Shanti', 'slug' => 'graha-shanti', 'description_te' => '']))
        ->assertSessionHasNoErrors();

    $category->refresh();

    expect($category->name)->toBe('Graha Shanti')
        ->and($category->domain)->toBe(ServiceDomain::Pooja)
        ->and($category->translations['te'])->toBe(['name' => 'నవగ్రహ శాంతి', 'approved' => true])
        ->and(AuditEvent::where('action', 'service_category.updated')->where('subject_id', (string) $category->id)->exists())->toBeTrue();

    $this->actingAs($admin)
        ->put("/admin/categories/services/{$category->id}", opsCategoryPayload(['slug' => 'homams']))
        ->assertSessionHasErrors('slug');
});

test('service categories reorder within their domain only', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    [$first, $second, $third] = ServiceCategory::factory()->count(3)->sequence(['sort' => 0], ['sort' => 1], ['sort' => 2])->create();
    $vastu = ServiceCategory::factory()->create(['domain' => ServiceDomain::Vastu, 'sort' => 9]);

    $this->actingAs($admin)
        ->post('/admin/categories/services/reorder', ['domain' => 'pooja', 'ids' => [$third->id, $first->id, $second->id]])
        ->assertSessionHasNoErrors();

    expect([$third->refresh()->sort, $first->refresh()->sort, $second->refresh()->sort])->toBe([0, 1, 2])
        ->and(AuditEvent::where('action', 'service_category.reordered')->sole()->meta['order'])->toBe([$third->id, $first->id, $second->id]);

    $this->actingAs($admin)
        ->post('/admin/categories/services/reorder', ['domain' => 'pooja', 'ids' => [$vastu->id, $first->id]])
        ->assertSessionHasErrors('ids.0');

    expect($vastu->refresh()->sort)->toBe(9);
});

test('a service category in use cannot be deleted until its services move', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $category = ServiceCategory::factory()->create(['name' => 'Homams']);
    $service = Service::factory()->create(['service_category_id' => $category->id]);

    $this->actingAs($admin)
        ->delete("/admin/categories/services/{$category->id}")
        ->assertSessionHasErrors(['domain' => 'Homams is used by 1 service. Move it to another category before deleting.']);

    expect(ServiceCategory::whereKey($category->id)->exists())->toBeTrue();

    $service->update(['service_category_id' => null]);

    $this->actingAs($admin)->delete("/admin/categories/services/{$category->id}")->assertSessionHasNoErrors();

    expect(ServiceCategory::whereKey($category->id)->exists())->toBeFalse()
        ->and(AuditEvent::where('action', 'service_category.deleted')->where('subject_label', 'Homams')->exists())->toBeTrue();
});

test('a reviewer manages library categories and cannot delete one with articles', function () {
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($reviewer)->post('/admin/categories/library', opsLibraryCategoryPayload())->assertSessionHasNoErrors();

    $category = LibraryCategory::where('slug', 'stotras')->sole();

    expect($category->accent)->toBe('#3D6DFF')
        ->and($category->translations['te'])->toBe(['name' => 'స్తోత్రాలు', 'approved' => true])
        ->and(AuditEvent::where('action', 'library_category.created')->exists())->toBeTrue();

    $this->actingAs($reviewer)
        ->put("/admin/categories/library/{$category->id}", opsLibraryCategoryPayload(['accent' => 'blue']))
        ->assertSessionHasErrors('accent');

    $other = LibraryCategory::factory()->create(['sort' => 0]);
    $this->actingAs($reviewer)->post('/admin/categories/library/reorder', ['ids' => [$category->id, $other->id]])->assertSessionHasNoErrors();
    expect($category->refresh()->sort)->toBe(0)->and($other->refresh()->sort)->toBe(1);

    Article::factory()->create(['library_category_id' => $category->id]);

    $this->actingAs($reviewer)
        ->delete("/admin/categories/library/{$category->id}")
        ->assertSessionHasErrors('domain');

    expect(LibraryCategory::whereKey($category->id)->exists())->toBeTrue();

    $this->actingAs($reviewer)->delete("/admin/categories/library/{$other->id}")->assertSessionHasNoErrors();
    expect(LibraryCategory::whereKey($other->id)->exists())->toBeFalse();
});

test('the Telugu category name appears on the Telugu pooja catalog', function () {
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->post('/admin/categories/services', opsCategoryPayload(['name' => 'Homams', 'slug' => 'homams', 'name_te' => 'హోమాలు']))->assertSessionHasNoErrors();

    $category = ServiceCategory::where('slug', 'homams')->sole();
    Service::factory()->create(['service_category_id' => $category->id]);

    $this->get('/te/poojas')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('services/poojas/Index')
            ->where('facets.categories.0.name', 'హోమాలు')
            ->where('services.data.0.category.name', 'హోమాలు'));

    $this->get('/en/poojas')
        ->assertInertia(fn (Assert $page) => $page->where('facets.categories.0.name', 'Homams'));
});
