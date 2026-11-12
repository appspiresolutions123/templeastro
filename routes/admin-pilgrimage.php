<?php

use App\Http\Controllers\Admin\Pilgrimage\DepartureController;
use App\Http\Controllers\Admin\Pilgrimage\OperatorController;
use App\Http\Controllers\Admin\Pilgrimage\PackageController;
use App\Http\Controllers\Admin\Pilgrimage\TripController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin — pilgrimage & travel (/admin)
|--------------------------------------------------------------------------
|
| Packages, departures and operator verification need pilgrimage.manage;
| the trips queue needs pilgrimage.trips (admins and booking operators).
| Package proposals from operators are approved in /admin/partner-changes.
|
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function (): void {
    Route::middleware('can:pilgrimage.manage')->group(function (): void {
        Route::get('pilgrimages/operators', [OperatorController::class, 'index'])->name('pilgrimages.operators.index');
        Route::put('pilgrimages/operators/{provider}', [OperatorController::class, 'update'])->name('pilgrimages.operators.update');
        Route::post('pilgrimages/operators/{provider}/verify', [OperatorController::class, 'verify'])->name('pilgrimages.operators.verify');
        Route::post('pilgrimages/operators/{provider}/revoke', [OperatorController::class, 'revoke'])->name('pilgrimages.operators.revoke');

        Route::get('pilgrimages', [PackageController::class, 'index'])->name('pilgrimages.index');
        Route::get('pilgrimages/create', [PackageController::class, 'create'])->name('pilgrimages.create');
        Route::post('pilgrimages', [PackageController::class, 'store'])->name('pilgrimages.store');
        Route::get('pilgrimages/{package}', [PackageController::class, 'show'])->whereNumber('package')->name('pilgrimages.show');
        Route::put('pilgrimages/{package}', [PackageController::class, 'update'])->whereNumber('package')->name('pilgrimages.update');
        Route::post('pilgrimages/{package}/status', [PackageController::class, 'status'])->whereNumber('package')->name('pilgrimages.status');

        Route::post('pilgrimage-departures', [DepartureController::class, 'store'])->name('pilgrimages.departures.store');
        Route::put('pilgrimage-departures/{departure}', [DepartureController::class, 'update'])->name('pilgrimages.departures.update');
    });

    Route::middleware('can:pilgrimage.trips')->controller(TripController::class)->prefix('trips')->name('trips.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{booking}', 'show')->name('show');
        Route::post('{booking}/assign', 'assign')->name('assign');
        Route::post('{booking}/review', 'review')->name('review');
        Route::post('{booking}/offer', 'offer')->name('offer');
        Route::post('{booking}/reject', 'reject')->name('reject');
        Route::post('{booking}/reschedule', 'reschedule')->name('reschedule');
    });
});
