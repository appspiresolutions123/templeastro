<?php

use App\Http\Controllers\Public\Pilgrimage\PilgrimageController;
use App\Http\Controllers\Public\Pilgrimage\TripRequestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pilgrimage & travel (public)
|--------------------------------------------------------------------------
|
| Loaded inside the /{locale} prefix with the `locale` middleware. Packages
| are run by verified tour operators; requests need sign-in and go through
| the shared request → offer → pay engine.
|
*/

Route::get('pilgrimages', [PilgrimageController::class, 'index'])->name('pilgrimages.index');
Route::get('pilgrimages/{slug}', [PilgrimageController::class, 'show'])->name('pilgrimages.show');
Route::post('pilgrimages/{slug}/request', [TripRequestController::class, 'store'])
    ->middleware(['auth', 'throttle:public-forms'])
    ->name('pilgrimages.request');
