<?php

use App\Http\Controllers\Account\BookAgainController;
use App\Http\Controllers\Account\BookingClarificationController;
use App\Http\Controllers\Account\BookingController;
use App\Http\Controllers\Account\CalendarController;
use App\Http\Controllers\Account\CancellationController;
use App\Http\Controllers\Account\DashboardController;
use App\Http\Controllers\Account\DevInboxController;
use App\Http\Controllers\Account\EmailChangeController;
use App\Http\Controllers\Account\FamilyController;
use App\Http\Controllers\Account\FamilyDateController;
use App\Http\Controllers\Account\MessagingPreferencesController;
use App\Http\Controllers\Account\NotificationController;
use App\Http\Controllers\Account\ParticipantController;
use App\Http\Controllers\Account\PreferencesController;
use App\Http\Controllers\Account\PrivacyController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\ReceiptController;
use App\Http\Controllers\Account\ReminderController;
use App\Http\Controllers\Account\RescheduleController;
use App\Http\Controllers\Account\ReviewController;
use App\Http\Controllers\Account\SavedItemController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\SupportCaseController;
use App\Http\Controllers\Identity\SignInController;
use App\Http\Controllers\Identity\SignOutController;
use App\Http\Controllers\Identity\VerifyController;
use App\Http\Middleware\ShareAccountNavigation;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Identity and devotee account routes
|--------------------------------------------------------------------------
|
| Loaded inside the /{locale} prefix with the `locale` middleware. Route
| names carry no locale prefix; URL defaults supply {locale} automatically.
|
*/

// Identity (U S01–S02): passwordless email codes. The verify URL never carries the code.
Route::group([], function (): void {
    Route::get('sign-in', [SignInController::class, 'show'])->name('sign-in');
    Route::post('sign-in', [SignInController::class, 'store'])->middleware('throttle:10,1')->name('sign-in.store');
    Route::get('verify', [VerifyController::class, 'show'])->name('verify');
    Route::post('verify', [VerifyController::class, 'store'])->middleware('throttle:10,1')->name('verify.store');
    Route::post('verify/resend', [VerifyController::class, 'resend'])->middleware('throttle:6,1')->name('verify.resend');
});

Route::post('sign-out', SignOutController::class)->name('sign-out');

// Devotee account (U S03–S14). Every record is scoped to the signed-in owner.
Route::middleware(['auth', ShareAccountNavigation::class])->prefix('account')->name('account.')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/email', [EmailChangeController::class, 'store'])->middleware('throttle:6,1')->name('email.request');
    Route::post('profile/email/verify', [EmailChangeController::class, 'update'])->middleware('throttle:10,1')->name('email.verify');
    Route::delete('profile/email', [EmailChangeController::class, 'destroy'])->name('email.cancel');

    Route::get('preferences', [PreferencesController::class, 'edit'])->name('preferences');
    Route::put('preferences', [PreferencesController::class, 'update'])->name('preferences.update');
    Route::put('preferences/messaging', [MessagingPreferencesController::class, 'update'])->middleware('throttle:10,1')->name('preferences.messaging');

    // In-app notification centre: every notice we sent, with unread state.
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications');
    Route::post('notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('notifications/{notice}/open', [NotificationController::class, 'open'])->whereNumber('notice')->name('notifications.open');

    // Sign-in and security: devices signed in and recent sign-ins.
    Route::get('security', [SecurityController::class, 'show'])->name('security');
    Route::delete('security/sessions/{session}', [SecurityController::class, 'destroy'])->name('security.sessions.destroy');

    // Non-production only: the devotee's own recent messages (sign-in codes, notices) on every channel.
    Route::get('dev-inbox', DevInboxController::class)->name('dev-inbox');

    Route::get('participants', [ParticipantController::class, 'index'])->name('participants');
    Route::post('participants', [ParticipantController::class, 'store'])->name('participants.store');
    Route::put('participants/{participant}', [ParticipantController::class, 'update'])->name('participants.update');
    Route::delete('participants/{participant}', [ParticipantController::class, 'destroy'])->name('participants.destroy');

    // My family hub: family dates, one timeline and saved items (ecosystem).
    Route::get('family', FamilyController::class)->name('family');
    Route::post('family/dates', [FamilyDateController::class, 'store'])->middleware('throttle:20,1')->name('family.dates.store');
    Route::put('family/dates/{familyDate}', [FamilyDateController::class, 'update'])->name('family.dates.update');
    Route::delete('family/dates/{familyDate}', [FamilyDateController::class, 'destroy'])->name('family.dates.destroy');
    Route::post('family/book-for-day', [BookAgainController::class, 'forDay'])->middleware('throttle:20,1')->name('family.book-for-day');
    Route::post('saved', [SavedItemController::class, 'store'])->middleware('throttle:60,1')->name('saved.store');
    Route::delete('saved/{savedItem}', [SavedItemController::class, 'destroy'])->name('saved.destroy');

    Route::get('bookings', [BookingController::class, 'index'])->name('bookings');
    Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
    Route::post('bookings/{booking}/clarification', BookingClarificationController::class)->name('bookings.clarification');
    Route::get('bookings/{booking}/reschedule', [RescheduleController::class, 'create'])->name('bookings.reschedule');
    Route::post('bookings/{booking}/reschedule', [RescheduleController::class, 'store'])->name('bookings.reschedule.store');
    Route::post('bookings/{booking}/reschedule/accept', [RescheduleController::class, 'accept'])->name('bookings.reschedule.accept');
    Route::get('bookings/{booking}/cancel', [CancellationController::class, 'create'])->name('bookings.cancel');
    Route::post('bookings/{booking}/cancel', [CancellationController::class, 'store'])->name('bookings.cancel.store');
    Route::get('bookings/{booking}/receipt', ReceiptController::class)->name('bookings.receipt');
    Route::post('bookings/{booking}/book-again', [BookAgainController::class, 'store'])->middleware('throttle:20,1')->name('bookings.book-again');
    Route::get('bookings/{booking}/calendar.ics', [CalendarController::class, 'booking'])->name('bookings.calendar');
    Route::post('bookings/{booking}/review', [ReviewController::class, 'store'])->middleware('throttle:10,1')->name('bookings.review.store');
    Route::put('bookings/{booking}/review', [ReviewController::class, 'update'])->middleware('throttle:10,1')->name('bookings.review.update');

    // Consent-based personal reminders and the private calendar feed (Preferences).
    Route::post('reminders', [ReminderController::class, 'store'])->middleware('throttle:20,1')->name('reminders.store');
    Route::post('reminders/consent', [ReminderController::class, 'consent'])->name('reminders.consent');
    Route::patch('reminders/{reminder}', [ReminderController::class, 'update'])->name('reminders.update');
    Route::delete('reminders/{reminder}', [ReminderController::class, 'destroy'])->name('reminders.destroy');
    Route::post('calendar-feed', [CalendarController::class, 'regenerate'])->middleware('throttle:6,1')->name('calendar-feed.regenerate');
    Route::delete('calendar-feed', [CalendarController::class, 'destroy'])->name('calendar-feed.destroy');

    Route::get('support', [SupportCaseController::class, 'index'])->name('support');
    Route::post('support', [SupportCaseController::class, 'store'])->middleware('throttle:10,1')->name('support.store');
    Route::get('support/{case}', [SupportCaseController::class, 'show'])->name('support.show');
    Route::post('support/{case}/messages', [SupportCaseController::class, 'reply'])->middleware('throttle:20,1')->name('support.reply');
    Route::post('support/{case}/reopen', [SupportCaseController::class, 'reopen'])->name('support.reopen');
    Route::post('support/{case}/resolve', [SupportCaseController::class, 'resolve'])->name('support.resolve');

    Route::get('privacy', [PrivacyController::class, 'show'])->name('privacy');
    Route::post('privacy/export', [PrivacyController::class, 'export'])->middleware('throttle:3,10')->name('privacy.export');
    Route::get('privacy/exports/{privacyRequest}', [PrivacyController::class, 'download'])->middleware('signed')->name('privacy.download');
    Route::post('privacy/deletion', [PrivacyController::class, 'deletion'])->name('privacy.deletion');
    Route::post('privacy/consents', [PrivacyController::class, 'withdraw'])->name('privacy.withdraw');
    Route::post('privacy/sessions', [PrivacyController::class, 'revokeSessions'])->name('privacy.sessions');
});
