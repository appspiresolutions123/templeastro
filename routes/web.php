<?php

use App\Http\Controllers\AttachmentDownloadController;
use App\Http\Controllers\Payments\PaymentWebhookController;
use App\Http\Controllers\Payments\SandboxGatewayController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Locale entry
|--------------------------------------------------------------------------
|
| "/" redirects to the visitor's saved or default locale (PRD section 03).
|
*/

Route::get('/', function (Request $request) {
    $locale = $request->cookie('locale');

    $locale = array_key_exists((string) $locale, config('temple.locales'))
        ? $locale
        : config('temple.default_locale');

    return redirect()->route('home', ['locale' => $locale]);
})->name('root');

/*
|--------------------------------------------------------------------------
| Localized public and devotee routes
|--------------------------------------------------------------------------
|
| Area route files are owned by their module: public content, services and
| booking, and the devotee account.
|
*/

Route::prefix('{locale}')
    ->where(['locale' => implode('|', array_keys(config('temple.locales')))])
    ->middleware('locale')
    ->group(function (): void {
        require __DIR__.'/public.php';
        require __DIR__.'/services.php';
        require __DIR__.'/pilgrimage.php';
        require __DIR__.'/account.php';
    });

/*
|--------------------------------------------------------------------------
| Gateway, webhooks and private files
|--------------------------------------------------------------------------
*/

Route::post('webhooks/payments/{gateway}', PaymentWebhookController::class)->name('webhooks.payments');

Route::get('sandbox-gateway/{order}', [SandboxGatewayController::class, 'show'])->name('sandbox-gateway.show');
Route::post('sandbox-gateway/{order}', [SandboxGatewayController::class, 'complete'])->name('sandbox-gateway.complete');

Route::get('files/{attachment}', AttachmentDownloadController::class)
    ->middleware(['auth', 'signed:purpose'])
    ->name('attachments.download');

require __DIR__.'/seo.php';
require __DIR__.'/settings.php';
require __DIR__.'/engagement.php';
