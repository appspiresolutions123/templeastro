<?php

use App\Http\Controllers\Admin\Editorial\ContentController;
use App\Http\Controllers\Admin\Editorial\FestivalOccurrenceController;
use App\Http\Controllers\Admin\Editorial\HomepageController;
use App\Http\Controllers\Admin\Editorial\ImportController;
use App\Http\Controllers\Admin\Editorial\MediaController;
use App\Http\Controllers\Admin\Editorial\MediaPickerController;
use App\Http\Controllers\Admin\Editorial\PanchangamController;
use App\Http\Controllers\Admin\Editorial\ReviewController;
use App\Http\Controllers\Admin\Governance\AccessController;
use App\Http\Controllers\Admin\Governance\AuditController;
use App\Http\Controllers\Admin\Governance\LocaleController;
use App\Http\Controllers\Admin\Governance\LocationController;
use App\Http\Controllers\Admin\Governance\PolicyController;
use App\Http\Controllers\Admin\Governance\SettingsController;
use App\Http\Controllers\Admin\Governance\TemplateController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin editorial and governance routes
|--------------------------------------------------------------------------
|
| Content, review queue, media, imports, access, audit and settings.
| Same /admin boundary as routes/admin.php.
|
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function (): void {
    $types = 'temple|festival|article|help|policy|page';

    /*
     * Content editors reach every type; temple, festival and library contributors only their
     * own (content.type checks the {type} parameter against User::editableContentTypes()).
     */
    Route::middleware('content.type')->group(function () use ($types): void {
        Route::get('content', [ContentController::class, 'index'])->name('content.index');
        Route::get('content/export', [ContentController::class, 'export'])->name('content.export');
        Route::post('content/{type}', [ContentController::class, 'store'])->whereIn('type', explode('|', $types))->name('content.store');
        Route::get('content/{type}/{id}', [ContentController::class, 'edit'])->whereIn('type', explode('|', $types))->whereNumber('id')->name('content.edit');
        Route::put('content/{type}/{id}', [ContentController::class, 'update'])->whereIn('type', explode('|', $types))->whereNumber('id')->name('content.update');
        Route::post('content/{type}/{id}/submit', [ContentController::class, 'submit'])->whereIn('type', explode('|', $types))->whereNumber('id')->name('content.submit');
    });

    Route::middleware('content.type:festival')->group(function (): void {
        Route::post('festivals/{festival}/occurrences', [FestivalOccurrenceController::class, 'store'])->name('occurrences.store');
        Route::put('occurrences/{occurrence}', [FestivalOccurrenceController::class, 'update'])->name('occurrences.update');
        Route::delete('occurrences/{occurrence}', [FestivalOccurrenceController::class, 'destroy'])->name('occurrences.destroy');
    });

    /*
     * Manual Panchangam days: contributors and editors draft, a different reviewer publishes.
     */
    Route::controller(PanchangamController::class)->prefix('panchangam')->name('panchangam.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('drafts/{draft}', 'show')->name('show');

        Route::middleware('content.type:panchangam')->group(function (): void {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('drafts/{draft}', 'update')->name('update');
            Route::post('drafts/{draft}/submit', 'submit')->name('submit');
            Route::delete('drafts/{draft}', 'destroy')->name('destroy');
        });

        Route::middleware('can:content.review')->group(function (): void {
            Route::post('drafts/{draft}/publish', 'publish')->name('publish');
            Route::post('drafts/{draft}/return', 'returnToAuthor')->name('return');
        });
    });

    Route::middleware('can:content.review')->group(function () use ($types): void {
        Route::post('content/{type}/{id}/unpublish', [ContentController::class, 'unpublish'])->whereIn('type', explode('|', $types))->whereNumber('id')->name('content.unpublish');
        Route::post('occurrences/{occurrence}/publish', [FestivalOccurrenceController::class, 'publish'])->name('occurrences.publish');

        Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
        Route::get('reviews/{version}', [ReviewController::class, 'show'])->name('reviews.show');
        Route::post('reviews/{version}/approve', [ReviewController::class, 'approve'])->name('reviews.approve');
        Route::post('reviews/{version}/return', [ReviewController::class, 'returnToAuthor'])->name('reviews.return');
        Route::post('reviews/{version}/rollback', [ReviewController::class, 'rollback'])->name('reviews.rollback');
    });

    Route::get('media/picker', MediaPickerController::class)->name('media.picker');

    Route::middleware('can:content.edit')->group(function (): void {
        Route::get('homepage', [HomepageController::class, 'index'])->name('homepage.index');
        Route::put('homepage/{section}', [HomepageController::class, 'update'])->name('homepage.update');
        Route::post('homepage/versions/{version}/submit', [HomepageController::class, 'submit'])->name('homepage.submit');
        Route::delete('homepage/versions/{version}', [HomepageController::class, 'discard'])->name('homepage.discard');
    });

    Route::middleware('can:content.review')->group(function (): void {
        Route::put('homepage/{section}/visibility', [HomepageController::class, 'visibility'])->name('homepage.visibility');
        Route::put('homepage-order', [HomepageController::class, 'reorder'])->name('homepage.reorder');
    });

    Route::middleware('can:media.manage')->group(function (): void {
        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::post('media', [MediaController::class, 'store'])->name('media.store');
        Route::put('media/{media}', [MediaController::class, 'update'])->name('media.update');
        Route::post('media/{media}/replace', [MediaController::class, 'replace'])->name('media.replace');
        Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');
    });

    Route::middleware('can:imports.manage')->group(function (): void {
        Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
        Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
        Route::get('imports/templates/{type}', [ImportController::class, 'template'])->whereIn('type', ['panchangam', 'festival'])->name('imports.template');
        Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
        Route::get('imports/{import}/errors', [ImportController::class, 'errors'])->name('imports.errors');
        Route::post('imports/{import}/mapping', [ImportController::class, 'map'])->name('imports.map');
        Route::post('imports/{import}/submit', [ImportController::class, 'submit'])->name('imports.submit');
        Route::delete('imports/{import}', [ImportController::class, 'destroy'])->name('imports.destroy');
        Route::post('imports/{import}/publish', [ImportController::class, 'publish'])->middleware('can:content.review')->name('imports.publish');
        Route::post('imports/{import}/reject', [ImportController::class, 'reject'])->middleware('can:content.review')->name('imports.reject');
    });

    Route::middleware('can:access.manage')->group(function (): void {
        Route::get('access', [AccessController::class, 'index'])->name('access.index');
        Route::post('access', [AccessController::class, 'store'])->name('access.store');
        Route::post('access/{grant}/approve', [AccessController::class, 'approve'])->name('access.approve');
        Route::post('access/{grant}/reject', [AccessController::class, 'reject'])->name('access.reject');
        Route::post('access/{grant}/revoke', [AccessController::class, 'revoke'])->name('access.revoke');
        Route::post('access/users/{user}/reset-two-factor', [AccessController::class, 'resetTwoFactor'])->name('access.two-factor.reset');
    });

    Route::middleware('can:audit.view')->group(function (): void {
        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::post('audit/export', [AuditController::class, 'export'])->name('audit.export');
    });

    Route::middleware('can:settings.manage')->prefix('settings')->name('settings.')->group(function (): void {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::put('flags/{setting}', [SettingsController::class, 'update'])->name('flags.update');
        Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
        Route::post('locations', [LocationController::class, 'store'])->name('locations.store');
        Route::put('locations/{city}', [LocationController::class, 'update'])->name('locations.update');
        Route::get('locales', [LocaleController::class, 'index'])->name('locales.index');
        Route::get('policies', [PolicyController::class, 'index'])->name('policies.index');
        Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::put('templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
    });
});
