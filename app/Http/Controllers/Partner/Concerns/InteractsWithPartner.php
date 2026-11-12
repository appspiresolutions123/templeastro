<?php

namespace App\Http\Controllers\Partner\Concerns;

use App\Models\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The signed-in partner's provider record (set by the `partner` middleware) and toast feedback.
 */
trait InteractsWithPartner
{
    /**
     * Provider profile managed by the signed-in partner.
     */
    protected function partner(Request $request): Provider
    {
        /** @var Provider $provider */
        $provider = $request->attributes->get('partnerProvider');

        return $provider;
    }

    /**
     * Flash a toast and return to the previous page.
     *
     * @param  'success'|'error'|'info'|'warning'  $type
     */
    protected function backWithToast(string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }

    /**
     * Flash a toast and redirect to a partner page.
     *
     * @param  'success'|'error'|'info'|'warning'  $type
     */
    protected function redirectWithToast(string $to, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return redirect()->to(url($to));
    }
}
