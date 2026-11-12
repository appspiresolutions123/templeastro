<?php

use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

test('the email verification flow is disabled', function () {
    expect(Features::enabled(Features::emailVerification()))->toBeFalse()
        ->and(Route::has('verification.notice'))->toBeFalse()
        ->and(Route::has('verification.verify'))->toBeFalse();

    $this->get('/admin/email/verify')->assertNotFound();
});
