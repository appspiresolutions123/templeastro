<?php

use App\Http\Controllers\Settings\PasswordChangeController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Staff "My account & security" (/settings/*)
|--------------------------------------------------------------------------
|
| Staff-only personal settings rendered inside the operations console. Staff
| accounts are deprovisioned by admins, so there is no self-service deletion.
| EnsureStaff lets staff without two-factor reach these routes to enrol.
|
*/

Route::middleware(['auth', 'staff'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});

/*
| First sign-in password change for staff and partners issued a temporary password
| (App\Http\Middleware\RequirePasswordChange sends them here).
*/
Route::middleware('auth')->controller(PasswordChangeController::class)->group(function () {
    Route::get('password/change', 'edit')->name('password.change');
    Route::put('password/change', 'update')->middleware('throttle:6,1')->name('password.change.update');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
