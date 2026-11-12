<?php

use App\Http\Controllers\Partner\Pilgrimage\ComplianceController;
use App\Http\Controllers\Partner\Pilgrimage\DepartureController;
use App\Http\Controllers\Partner\Pilgrimage\PackageController;
use App\Http\Controllers\Partner\Pilgrimage\TripController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Partner portal — tour operators (/partner)
|--------------------------------------------------------------------------
|
| Packages are proposals that an admin approves; departures and seats change
| immediately. The `partner` middleware keeps these pages to tour operators.
|
*/

Route::prefix('partner')->name('partner.')->middleware(['auth', 'partner'])->group(function (): void {
    Route::get('packages', [PackageController::class, 'index'])->name('packages.index');
    Route::get('packages/create', [PackageController::class, 'create'])->name('packages.create');
    Route::post('packages', [PackageController::class, 'store'])->name('packages.store');
    Route::get('packages/{package}/edit', [PackageController::class, 'edit'])->name('packages.edit');
    Route::put('packages/{package}', [PackageController::class, 'update'])->name('packages.update');

    Route::put('compliance', [ComplianceController::class, 'update'])->name('compliance.update');

    Route::get('departures', [DepartureController::class, 'index'])->name('departures.index');
    Route::post('departures', [DepartureController::class, 'store'])->name('departures.store');
    Route::put('departures/{departure}', [DepartureController::class, 'update'])->name('departures.update');

    Route::get('trips', [TripController::class, 'index'])->name('trips.index');
    Route::get('trips/{booking}', [TripController::class, 'show'])->name('trips.show');
    Route::post('trips/{booking}/offer', [TripController::class, 'offer'])->middleware('throttle:30,1')->name('trips.offer');
    Route::post('trips/{booking}/acknowledge', [TripController::class, 'acknowledge'])->name('trips.acknowledge');
});
