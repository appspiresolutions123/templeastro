<?php

use App\Http\Controllers\Admin\Operations\AvailabilityController;
use App\Http\Controllers\Admin\Operations\BookingActionController;
use App\Http\Controllers\Admin\Operations\BookingController;
use App\Http\Controllers\Admin\Operations\CategoryController;
use App\Http\Controllers\Admin\Operations\ConsoleController;
use App\Http\Controllers\Admin\Operations\CorrectionRequestController;
use App\Http\Controllers\Admin\Operations\DashboardController;
use App\Http\Controllers\Admin\Operations\LibraryCategoryController;
use App\Http\Controllers\Admin\Operations\OutboxController;
use App\Http\Controllers\Admin\Operations\PartnerAccessController;
use App\Http\Controllers\Admin\Operations\PartnerChangeController;
use App\Http\Controllers\Admin\Operations\PaymentController;
use App\Http\Controllers\Admin\Operations\PrivacyRequestController;
use App\Http\Controllers\Admin\Operations\ProviderController;
use App\Http\Controllers\Admin\Operations\ProviderLifecycleController;
use App\Http\Controllers\Admin\Operations\RefundController;
use App\Http\Controllers\Admin\Operations\ReportController;
use App\Http\Controllers\Admin\Operations\SavedViewController;
use App\Http\Controllers\Admin\Operations\ServiceCategoryController;
use App\Http\Controllers\Admin\Operations\ServiceController;
use App\Http\Controllers\Admin\Operations\SupportCaseController;
use App\Http\Controllers\Admin\Operations\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin routes (/admin, separate authorization boundary)
|--------------------------------------------------------------------------
|
| Every route requires an authenticated, active staff user with a role. Each
| area adds `can:<permission>` middleware from App\Enums\Permission; actions
| re-check permissions server-side. Operations screens: AD S02–S09, S15–S18.
|
*/

Route::match(['GET', 'HEAD'], 'admin/sign-in', fn () => redirect()->route('login', [], 301));

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    /*
     * Console chrome: sidebar queue counts and the quick search (Ctrl/⌘ K). Results are
     * gated per permission inside the controller.
     */
    Route::get('console/counts', [ConsoleController::class, 'counts'])->name('console.counts');
    Route::get('console/search', [ConsoleController::class, 'search'])->middleware('throttle:60,1')->name('console.search');

    /*
     * Reports (reports.view; revenue also needs payments.view) and per-staff saved list views.
     */
    Route::middleware('can:reports.view')->controller(ReportController::class)->group(function (): void {
        Route::get('reports', 'index')->name('reports.index');
        Route::get('reports/export', 'export')->name('reports.export');
    });

    Route::controller(SavedViewController::class)->prefix('saved-views')->name('saved-views.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::delete('{savedView}', 'destroy')->name('destroy');
    });

    /*
     * Bookings (AD S03–S04)
     */
    Route::middleware('can:bookings.view')->group(function (): void {
        Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::get('bookings/export', [BookingController::class, 'export'])->middleware('can:bookings.manage')->name('bookings.export');
        Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
        Route::post('bookings/{booking}/notes', [BookingActionController::class, 'addNote'])->name('bookings.notes.store');
    });

    Route::post('bookings/{booking}/refunds', [BookingActionController::class, 'requestRefund'])
        ->middleware('can:refunds.request')
        ->name('bookings.refunds.store');

    Route::middleware('can:bookings.manage')
        ->prefix('bookings/{booking}')
        ->name('bookings.')
        ->controller(BookingActionController::class)
        ->group(function (): void {
            Route::post('assign', 'assign')->name('assign');
            Route::post('review', 'startReview')->name('review');
            Route::post('clarification', 'requestClarification')->name('clarification');
            Route::post('offer', 'issueOffer')->name('offer');
            Route::post('reject', 'reject')->name('reject');
            Route::post('meeting', 'setMeeting')->name('meeting');
            Route::post('start', 'start')->name('start');
            Route::post('complete', 'complete')->name('complete');
            Route::post('no-show', 'recordNoShow')->name('no-show');
            Route::post('provider-cancel', 'providerCancel')->name('provider-cancel');
            Route::post('reschedule', 'proposeReschedule')->name('reschedule');
            Route::post('resolve', 'resolve')->name('resolve');
            Route::post('notifications', 'resendNotification')->name('notifications.resend');
        });

    /*
     * Providers (AD S05–S06, REQ AD01)
     */
    Route::middleware('can:providers.manage')->group(function (): void {
        Route::get('providers', [ProviderController::class, 'index'])->name('providers.index');
        Route::get('providers/export', [ProviderController::class, 'export'])->name('providers.export');
        Route::get('providers/create', [ProviderController::class, 'create'])->name('providers.create');
        Route::post('providers', [ProviderController::class, 'store'])->name('providers.store');
        Route::get('providers/{provider}', [ProviderController::class, 'show'])->name('providers.show');
        Route::put('providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');

        Route::controller(ProviderLifecycleController::class)->prefix('providers/{provider}')->name('providers.')->group(function (): void {
            Route::post('submit', 'submit')->name('submit');
            Route::post('publish', 'publish')->name('publish');
            Route::post('unpublish', 'unpublish')->name('unpublish');
            Route::post('suspend', 'suspend')->name('suspend');
            Route::post('reinstate', 'reinstate')->name('reinstate');
        });
    });

    Route::post('providers/{provider}/approve', [ProviderLifecycleController::class, 'approve'])
        ->middleware('can:providers.approve')
        ->name('providers.approve');

    /*
     * Partner portal logins (permission partners.manage) and the partner changes queue
     * (permission partners.review). Partner proposals are applied by PartnerSubmissions.
     */
    Route::middleware('can:partners.manage')->controller(PartnerAccessController::class)->group(function (): void {
        Route::post('partners', 'storePartner')->middleware('can:providers.manage')->name('partners.store');

        Route::prefix('providers/{provider}/portal')->name('providers.portal.')->group(function (): void {
            Route::post('login', 'store')->name('store');
            Route::post('link', 'link')->name('link');
            Route::post('enable', 'enable')->name('enable');
            Route::post('disable', 'disable')->name('disable');
            Route::post('password', 'regenerate')->name('password');
        });
    });

    Route::middleware('can:partners.review')->controller(PartnerChangeController::class)->prefix('partner-changes')->name('partner-changes.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{submission}', 'show')->name('show');
        Route::post('{submission}/approve', 'approve')->name('approve');
        Route::post('{submission}/reject', 'reject')->name('reject');
    });

    /*
     * Availability (AD S07, REQ AD03)
     */
    Route::middleware('can:availability.manage')->controller(AvailabilityController::class)->group(function (): void {
        Route::get('availability', 'index')->name('availability.index');
        Route::post('availability/slots', 'store')->name('availability.store');
        Route::post('availability/recurring', 'storeRecurring')->name('availability.recurring');
        Route::patch('availability/slots/{slot}', 'update')->name('availability.update');
        Route::post('availability/slots/{slot}/block', 'block')->name('availability.block');
        Route::post('availability/slots/{slot}/unblock', 'unblock')->name('availability.unblock');
        Route::delete('availability/slots/{slot}', 'destroy')->name('availability.destroy');
    });

    /*
     * Services (AD S08–S09)
     */
    Route::middleware('can:services.manage')->controller(ServiceController::class)->group(function (): void {
        Route::get('services', 'index')->name('services.index');
        Route::get('services/export', 'export')->name('services.export');
        Route::get('services/create', 'create')->name('services.create');
        Route::post('services', 'store')->name('services.store');
        Route::get('services/{service}', 'show')->name('services.show');
        Route::put('services/{service}', 'update')->name('services.update');
        Route::post('services/{service}/status', 'updateStatus')->name('services.status');
    });

    /*
     * Payments (AD S15) — read-only ledger plus reconciliation.
     */
    Route::middleware('can:payments.view')->controller(PaymentController::class)->group(function (): void {
        Route::get('payments', 'index')->name('payments.index');
        Route::get('payments/export', 'export')->name('payments.export');
        Route::get('payments/{payment}', 'show')->name('payments.show');
        Route::post('payments/{payment}/reconcile', 'reconcile')->name('payments.reconcile');
        Route::post('payments/{payment}/mark-reconciled', 'markReconciled')->name('payments.mark-reconciled');
    });

    /*
     * Refunds (AD S16) — visible to finance and refund requesters; decisions need refunds.approve.
     */
    Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
    Route::get('refunds/export', [RefundController::class, 'export'])->middleware('can:payments.view')->name('refunds.export');
    Route::get('refunds/{refund}', [RefundController::class, 'show'])->name('refunds.show');

    Route::middleware('can:refunds.approve')->controller(RefundController::class)->prefix('refunds/{refund}')->name('refunds.')->group(function (): void {
        Route::post('approve', 'approve')->name('approve');
        Route::post('reject', 'reject')->name('reject');
        Route::post('retry', 'retry')->name('retry');
    });

    /*
     * Support (AD S17, REQ AD06)
     */
    Route::middleware('can:support.manage')->group(function (): void {
        Route::controller(SupportCaseController::class)->group(function (): void {
            Route::get('support', 'index')->name('support.index');
            Route::get('support/export', 'export')->name('support.export');
            Route::post('support', 'store')->name('support.store');
            Route::get('support/{case}', 'show')->name('support.show');
            Route::post('support/{case}/replies', 'reply')->name('support.reply');
            Route::post('support/{case}/notes', 'note')->name('support.note');
            Route::patch('support/{case}', 'update')->name('support.update');
        });

        Route::post('corrections/{correction}/decision', [CorrectionRequestController::class, 'decide'])->name('corrections.decide');

        Route::post('bookings/{booking}/cancellation-request', [SupportCaseController::class, 'requestCancellation'])->name('bookings.cancellation-request');
        Route::post('bookings/{booking}/reschedule-request', [SupportCaseController::class, 'requestReschedule'])->name('bookings.reschedule-request');
    });

    Route::post('support/{case}/process-cancellation', [SupportCaseController::class, 'processCancellation'])
        ->middleware('can:bookings.manage')
        ->name('support.process-cancellation');

    /*
     * Message outbox: every rendered email, SMS and WhatsApp message (dummy drivers in the pilot).
     */
    Route::get('outbox', [OutboxController::class, 'index'])->middleware('can:messages.view')->name('outbox.index');
    Route::post('outbox/retry', [OutboxController::class, 'retry'])->middleware(['can:messages.view', 'throttle:20,1'])->name('outbox.retry');

    /*
     * Users and privacy (AD S18)
     */
    Route::middleware('can:users.view')->controller(UserController::class)->group(function (): void {
        Route::get('users', 'index')->name('users.index');
        Route::get('users/export', 'export')->middleware('can:access.manage')->name('users.export');
        Route::get('users/{user}', 'show')->name('users.show');
    });

    Route::middleware('can:access.manage')->controller(UserController::class)->prefix('users/{user}')->name('users.')->group(function (): void {
        Route::post('suspend', 'suspend')->name('suspend');
        Route::post('reactivate', 'reactivate')->name('reactivate');
        Route::post('sessions/revoke', 'revokeSessions')->name('sessions.revoke');
    });

    Route::middleware('can:privacy.process')->controller(PrivacyRequestController::class)->prefix('privacy/{privacyRequest}')->name('privacy.')->group(function (): void {
        Route::post('verify', 'verify')->name('verify');
        Route::post('complete', 'complete')->name('complete');
        Route::post('reject', 'reject')->name('reject');
    });

    /*
     * Categories — service categories (services.manage) and library categories
     * (content.edit to view, content.review to change). The index checks either permission.
     */
    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');

    Route::middleware('can:services.manage')->controller(ServiceCategoryController::class)->prefix('categories/services')->name('categories.services.')->group(function (): void {
        Route::post('/', 'store')->name('store');
        Route::post('reorder', 'reorder')->name('reorder');
        Route::put('{serviceCategory}', 'update')->name('update');
        Route::delete('{serviceCategory}', 'destroy')->name('destroy');
    });

    Route::middleware('can:content.review')->controller(LibraryCategoryController::class)->prefix('categories/library')->name('categories.library.')->group(function (): void {
        Route::post('/', 'store')->name('store');
        Route::post('reorder', 'reorder')->name('reorder');
        Route::put('{libraryCategory}', 'update')->name('update');
        Route::delete('{libraryCategory}', 'destroy')->name('destroy');
    });

    /*
     * Booking fulfilment controls (REQ AD02/AD04), purpose-limited intake access and
     * provider blackouts (AD S07).
     */
    Route::post('bookings/{booking}/reveal', [BookingActionController::class, 'revealIntake'])
        ->middleware(['can:bookings.view', 'can:bookings.sensitive'])
        ->name('bookings.reveal');

    Route::middleware('can:bookings.manage')->controller(BookingActionController::class)->prefix('bookings/{booking}')->name('bookings.')->group(function (): void {
        Route::post('provider-acceptance', 'recordProviderAcceptance')->name('provider-acceptance');
        Route::post('provider-acknowledgement', 'recordProviderAcknowledgement')->name('provider-acknowledgement');
    });

    Route::middleware('can:availability.manage')->controller(AvailabilityController::class)->group(function (): void {
        Route::post('availability/blackouts', 'storeBlackout')->name('availability.blackouts.store');
        Route::delete('availability/blackouts/{blackout}', 'destroyBlackout')->name('availability.blackouts.destroy');
    });
});
