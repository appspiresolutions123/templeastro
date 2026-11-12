<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

test('verification notifications cannot be requested', function () {
    Notification::fake();

    $staff = User::factory()->staff(Role::SupportAgent)->unverified()->create();

    expect(Route::has('verification.send'))->toBeFalse();

    $this->actingAs($staff)->post('/admin/email/verification-notification')->assertNotFound();

    Notification::assertNothingSent();
});

test('unverified staff are not redirected to a verification prompt', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->unverified()->create();

    $this->actingAs($staff)->get(route('appearance.edit'))->assertOk();
});
