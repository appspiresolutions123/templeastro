<?php

use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\FestivalCalendarController;
use App\Http\Controllers\Public\FestivalController;
use App\Http\Controllers\Public\HelpController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\LibraryController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\PanchangamController;
use App\Http\Controllers\Public\PolicyController;
use App\Http\Controllers\Public\SearchController;
use App\Http\Controllers\Public\SearchSuggestionController;
use App\Http\Controllers\Public\TempleController;
use App\Http\Controllers\Public\TempleCorrectionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public content routes
|--------------------------------------------------------------------------
|
| Loaded inside the /{locale} prefix with the `locale` middleware. Route
| names carry no locale prefix; URL defaults supply {locale} automatically.
|
*/

// Shared shell: explicit city and language choice (H S09).
Route::post('preferences', [PreferenceController::class, 'update'])->name('preferences.update');

// Home and company (H S01–S08).
Route::get('/', HomeController::class)->name('home');
Route::get('search', SearchController::class)->middleware('throttle:search')->name('search');
Route::get('search/suggest', SearchSuggestionController::class)->middleware('throttle:search-suggest')->name('search.suggest');
Route::get('about', [PageController::class, 'about'])->name('about');
Route::get('accessibility', [PageController::class, 'accessibility'])->name('accessibility');
Route::get('contact', [ContactController::class, 'show'])->name('contact');
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:public-forms')->name('contact.store');
Route::get('help', [HelpController::class, 'index'])->name('help.index');
Route::get('help/{slug}', [HelpController::class, 'show'])->name('help.show');
Route::get('policies/{slug}', [PolicyController::class, 'show'])->name('policies.show');

// Temple directory (T S01–S04).
Route::get('temples', [TempleController::class, 'index'])->name('temples.index');
Route::get('temples/location/{state}/{city}', [TempleController::class, 'location'])->name('temples.location');
Route::get('temples/{slug}', [TempleController::class, 'show'])->name('temples.show');
Route::get('temples/{slug}/suggest-correction', [TempleCorrectionController::class, 'create'])->name('temples.correction');
Route::post('temples/{slug}/suggest-correction', [TempleCorrectionController::class, 'store'])->middleware('throttle:public-forms')->name('temples.correction.store');

// Panchangam (C S01–S03).
Route::get('panchangam', [PanchangamController::class, 'index'])->name('panchangam.index');
Route::get('panchangam/{city}/{date}', [PanchangamController::class, 'show'])->name('panchangam.show');

// Festivals (F S01–S03).
Route::get('festivals', [FestivalController::class, 'index'])->name('festivals.index');
Route::get('festivals/{year}', [FestivalController::class, 'year'])->where('year', '[0-9]{4}')->name('festivals.year');
Route::get('festivals/{year}/{slug}', [FestivalController::class, 'show'])->where('year', '[0-9]{4}')->name('festivals.show');
Route::get('festivals/{year}/{slug}/calendar/{occurrence}.ics', FestivalCalendarController::class)->where(['year' => '[0-9]{4}', 'occurrence' => '[0-9]+'])->name('festivals.calendar');

// Dharma library (L S01–S03).
Route::get('dharma', [LibraryController::class, 'index'])->name('dharma.index');
Route::get('dharma/category/{slug}', [LibraryController::class, 'category'])->name('dharma.category');
Route::get('dharma/{slug}', [LibraryController::class, 'show'])->name('dharma.show');

// Editorial static pages managed in admin (About and Accessibility keep their own routes above).
Route::get('pages/{slug}', [PageController::class, 'show'])->name('pages.show');
