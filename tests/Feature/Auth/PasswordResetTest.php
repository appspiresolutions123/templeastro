<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    expect(route('password.request', absolute: false))->toBe('/admin/forgot-password');

    $this->get(route('password.request'))->assertOk();
});

test('reset password link can be requested', function () {
    Notification::fake();

    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->post(route('password.email'), ['email' => $staff->email]);

    Notification::assertSentTo($staff, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->post(route('password.email'), ['email' => $staff->email]);

    Notification::assertSentTo($staff, ResetPassword::class, function ($notification) {
        $this->get(route('password.reset', $notification->token))->assertOk();

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->post(route('password.email'), ['email' => $staff->email]);

    Notification::assertSentTo($staff, ResetPassword::class, function ($notification) use ($staff) {
        $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $staff->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        return true;
    });
});

test('password cannot be reset with invalid token', function () {
    $staff = User::factory()->staff(Role::SupportAgent)->create();

    $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => $staff->email,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertSessionHasErrors('email');
});
