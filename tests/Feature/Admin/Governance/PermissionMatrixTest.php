<?php

use App\Enums\Role;
use App\Models\User;

beforeEach(fn () => $this->withoutVite());

dataset('governance pages', ['/admin/access', '/admin/audit', '/admin/settings', '/admin/settings/locations', '/admin/settings/locales', '/admin/settings/policies', '/admin/settings/templates']);

test('content editors cannot open governance screens', function (string $path) {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs($editor)->get($path)->assertForbidden();
})->with('governance pages');

test('admins can open governance screens', function (string $path) {
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->get($path)->assertOk();
})->with('governance pages');

test('content reviewers cannot manage access', function () {
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($reviewer)->get('/admin/access')->assertForbidden();
    $this->actingAs($reviewer)->post('/admin/access', ['mode' => 'existing', 'user_id' => $staff->id, 'role' => 'content_editor', 'reason' => 'Testing'])->assertForbidden();
    expect($staff->fresh()->hasRole(Role::ContentEditor))->toBeFalse();
});

test('editorial screens follow their permissions', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $support = User::factory()->staff(Role::SupportAgent)->create();

    foreach (['/admin/content', '/admin/media', '/admin/imports'] as $path) {
        $this->actingAs($editor)->get($path)->assertOk();
        $this->actingAs($support)->get($path)->assertForbidden();
    }

    $this->actingAs($editor)->get('/admin/reviews')->assertForbidden();
});
