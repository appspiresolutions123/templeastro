<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateMessagingPreferencesRequest;
use App\Services\Notifications\MessagingPreferences;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Optional SMS and WhatsApp service notices. Every change of choice records a consent decision.
 */
class MessagingPreferencesController extends Controller
{
    /**
     * Save the mobile number and channel choices.
     */
    public function update(UpdateMessagingPreferencesRequest $request, MessagingPreferences $preferences): RedirectResponse
    {
        $validated = $request->validated();

        $preferences->update($request->user(), $validated['phone'] ?? null, [
            'sms' => (bool) $validated['sms'],
            'whatsapp' => (bool) $validated['whatsapp'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Message channels saved.')]);

        return back();
    }
}
