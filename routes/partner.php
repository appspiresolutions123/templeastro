<?php

use App\Http\Controllers\Partner\AccountController;
use App\Http\Controllers\Partner\AvailabilityController;
use App\Http\Controllers\Partner\BookingController;
use App\Http\Controllers\Partner\CalendarController;
use App\Http\Controllers\Partner\DashboardController;
use App\Http\Controllers\Partner\MediaController;
use App\Http\Controllers\Partner\PriceController;
use App\Http\Controllers\Partner\ProfileController;
use App\Http\Controllers\Partner\ReviewController;
use App\Http\Controllers\Partner\ServiceController;
use App\Http\Controllers\Partner\SubmissionController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Partner portal routes (/partner)
|--------------------------------------------------------------------------
|
| Pandits, astrologers and Vastu experts manage their own profile, services,
| prices and availability. Service, price and profile changes are proposals
| that an admin approves (App\Services\Partners\PartnerSubmissions);
| availability changes take effect immediately.
|
*/

Route::prefix('partner')->name('partner.')->middleware(['auth', 'partner'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('profile', [ProfileController::class, 'store'])->name('profile.store');

    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('services/create', [ServiceController::class, 'create'])->name('services.create');
    Route::post('services', [ServiceController::class, 'store'])->name('services.store');
    Route::get('services/{service}/edit', [ServiceController::class, 'edit'])->name('services.edit');
    Route::put('services/{service}', [ServiceController::class, 'update'])->name('services.update');

    Route::get('prices', [PriceController::class, 'index'])->name('prices.index');
    Route::post('prices/{service}', [PriceController::class, 'store'])->name('prices.store');

    Route::get('media', [MediaController::class, 'index'])->name('media.index');
    Route::post('media', [MediaController::class, 'store'])->middleware('throttle:30,1')->name('media.store');

    Route::controller(AvailabilityController::class)->group(function (): void {
        Route::get('availability', 'index')->name('availability.index');
        Route::post('availability/slots', 'store')->name('availability.store');
        Route::post('availability/recurring', 'storeRecurring')->name('availability.recurring');
        Route::post('availability/copy-week', 'copyWeek')->name('availability.copy-week');
        Route::post('availability/slots/{slot}/block', 'block')->name('availability.block');
        Route::post('availability/slots/{slot}/unblock', 'unblock')->name('availability.unblock');
        Route::delete('availability/slots/{slot}', 'destroy')->name('availability.destroy');
        Route::put('availability/slots/{slot}', 'update')->name('availability.update');
        Route::post('availability/blackouts', 'storeBlackout')->name('availability.blackouts.store');
        Route::delete('availability/blackouts/{blackout}', 'destroyBlackout')->name('availability.blackouts.destroy');
    });

    Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::post('calendar/feed', [CalendarController::class, 'regenerateFeed'])->middleware('throttle:6,1')->name('calendar.feed.regenerate');
    Route::delete('calendar/feed', [CalendarController::class, 'destroyFeed'])->name('calendar.feed.destroy');
    Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
    Route::post('bookings/{booking}/acknowledge', [BookingController::class, 'acknowledge'])->name('bookings.acknowledge');

    Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');

    Route::get('requests', [SubmissionController::class, 'index'])->name('requests.index');
    Route::post('requests/{submission}/withdraw', [SubmissionController::class, 'withdraw'])->name('requests.withdraw');

    Route::get('account', [AccountController::class, 'edit'])->middleware(RequirePassword::class)->name('account.edit');
    Route::put('account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1')->name('account.password');
    Route::put('locale', [AccountController::class, 'updateLocale'])->name('locale.update');
});

/*
 * Private, token-protected subscription of a partner's confirmed bookings for calendar apps
 * (no session; the token is the credential and only its hash is stored).
 */
Route::get('partner-calendar/{provider}/{token}.ics', [CalendarController::class, 'feed'])
    ->where(['provider' => '[0-9]+', 'token' => '[A-Za-z0-9]{20,128}'])
    ->middleware('throttle:60,1')
    ->name('partner.calendar.feed');
