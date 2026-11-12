<?php

namespace App\Http\Controllers\Admin\Operations\Concerns;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Toast feedback for admin mutations (rendered by the shared flash listener).
 */
trait FlashesToasts
{
    /**
     * Flash a toast and return to the previous page.
     *
     * @param  'success'|'error'|'info'|'warning'  $type
     */
    protected function backWithToast(string $message, string $type = 'success'): RedirectResponse
    {
        $this->toast($message, $type);

        return back();
    }

    /**
     * Flash a toast for the next Inertia response.
     *
     * @param  'success'|'error'|'info'|'warning'  $type
     */
    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }
}
