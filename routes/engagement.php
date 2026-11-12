<?php

use App\Http\Controllers\Admin\Operations\ReviewModerationController;
use App\Http\Controllers\CalendarFeedController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Engagement routes: verified review moderation and private calendar feeds
|--------------------------------------------------------------------------
|
| Review moderation lives at /admin/reviews-moderation (the /admin/reviews path is
| the editorial content review queue). The calendar feed is a token-protected,
| non-localized subscription URL for calendar apps.
|
*/

Route::get('calendar/{user}/{token}.ics', CalendarFeedController::class)
    ->where(['user' => '[0-9]+', 'token' => '[A-Za-z0-9]{20,128}'])
    ->middleware('throttle:60,1')
    ->name('calendar.feed');

Route::prefix('admin/reviews-moderation')
    ->name('admin.reviews-moderation.')
    ->middleware(['auth', 'staff', 'can:reviews.moderate'])
    ->controller(ReviewModerationController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('export', 'export')->name('export');
        Route::post('bulk', 'bulk')->name('bulk');
        Route::post('{review}/approve', 'approve')->name('approve');
        Route::post('{review}/reject', 'reject')->name('reject');
        Route::post('{review}/hide', 'hide')->name('hide');
        Route::post('{review}/reply', 'reply')->name('reply');
    });
