<?php

use App\Http\Controllers\Booking\BookingAttachmentController;
use App\Http\Controllers\Booking\BookingWizardController;
use App\Http\Controllers\Booking\CheckoutController;
use App\Http\Controllers\Services\AstrologyController;
use App\Http\Controllers\Services\PoojaController;
use App\Http\Controllers\Services\PriestController;
use App\Http\Controllers\Services\VastuController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Services and booking routes
|--------------------------------------------------------------------------
|
| Loaded inside the /{locale} prefix with the `locale` middleware. Route
| names carry no locale prefix; URL defaults supply {locale} automatically.
|
*/

// Pooja & priests (P S01–S05).
Route::get('poojas', [PoojaController::class, 'index'])->name('poojas.index');
Route::get('poojas/category/{categorySlug}', [PoojaController::class, 'category'])->name('poojas.category');
Route::get('poojas/{serviceSlug}', [PoojaController::class, 'show'])->name('poojas.show');
Route::get('priests', [PriestController::class, 'index'])->name('priests.index');
Route::get('priests/{providerSlug}', [PriestController::class, 'show'])->name('priests.show');

// Astrology appointments (A S01–S04).
Route::get('astrology', [AstrologyController::class, 'landing'])->name('astrology.landing');
Route::get('astrology/experts', [AstrologyController::class, 'experts'])->name('astrology.experts');
Route::get('astrology/experts/{providerSlug}', [AstrologyController::class, 'expert'])->name('astrology.expert');
Route::get('astrology/services/{serviceSlug}', [AstrologyController::class, 'service'])->name('astrology.service');

// Vastu appointments (V S01–S04).
Route::get('vastu', [VastuController::class, 'landing'])->name('vastu.landing');
Route::get('vastu/experts', [VastuController::class, 'experts'])->name('vastu.experts');
Route::get('vastu/experts/{providerSlug}', [VastuController::class, 'expert'])->name('vastu.expert');
Route::get('vastu/services/{serviceSlug}', [VastuController::class, 'service'])->name('vastu.service');

// Shared booking wizard (P/A/V S06–S08). Guests may fill details and schedule; review and submit need sign-in.
Route::prefix('book/{serviceId}')->whereNumber('serviceId')->name('booking.')->group(function (): void {
    Route::get('details', [BookingWizardController::class, 'details'])->name('details');
    Route::post('details', [BookingWizardController::class, 'storeDetails'])->name('details.store');
    Route::get('schedule', [BookingWizardController::class, 'schedule'])->name('schedule');
    Route::post('schedule', [BookingWizardController::class, 'storeSchedule'])->name('schedule.store');

    Route::middleware('auth')->group(function (): void {
        Route::get('review', [BookingWizardController::class, 'review'])->name('review');
        Route::post('review', [BookingWizardController::class, 'submit'])->middleware('throttle:public-forms')->name('submit');
        Route::post('attachments', [BookingAttachmentController::class, 'store'])->middleware('throttle:uploads')->name('attachments.store');
        Route::delete('attachments/{attachmentId}', [BookingAttachmentController::class, 'destroy'])->name('attachments.destroy');
    });
});

// Shared checkout (B S01–S02). Owner only; the return URL never confirms payment.
Route::middleware('auth')->group(function (): void {
    Route::get('checkout/{bookingId}', [CheckoutController::class, 'show'])->name('checkout.show');
    Route::post('checkout/{bookingId}', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
    Route::get('checkout/{bookingId}/return', [CheckoutController::class, 'return'])->name('checkout.return');
});
