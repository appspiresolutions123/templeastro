<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Services\Account\EmailChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Verified email change for U S04.
 */
class EmailChangeController extends Controller
{
    /**
     * Send a code to the new address.
     */
    public function store(Request $request, EmailChangeService $emailChanges): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'new_email' => ['required', 'string', 'email:rfc', 'max:254', Rule::notIn([$user->email]), Rule::unique('users', 'email')->ignore($user->id)],
        ], [
            'new_email.required' => __('Enter the new email address.'),
            'new_email.email' => __('Enter a valid email address, like name@example.com.'),
            'new_email.not_in' => __('This is already your email address.'),
            'new_email.unique' => __('This email address cannot be used. Try a different one.'),
        ]);

        try {
            $code = $emailChanges->request($request, $user, $validated['new_email']);
        } catch (DomainRuleException $e) {
            return back()->withErrors(['new_email' => $e->getMessage()]);
        }

        if ($code !== null) {
            $request->session()->put('dev_login_code', $code);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => __('We sent a 6-digit code to your new address.')]);

        return back();
    }

    /**
     * Verify the code and switch the address.
     */
    public function update(Request $request, EmailChangeService $emailChanges): RedirectResponse
    {
        $validated = $request->validate(
            ['code' => ['required', 'string', 'digits:6']],
            ['code.required' => __('Enter the 6-digit code from your email.'), 'code.digits' => __('The code has 6 digits.')],
        );

        try {
            $emailChanges->confirm($request, $request->user(), $validated['code']);
        } catch (DomainRuleException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        $request->session()->forget('dev_login_code');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Email updated. We let your previous address know.')]);

        return back();
    }

    /**
     * Cancel a pending change.
     */
    public function destroy(Request $request, EmailChangeService $emailChanges): RedirectResponse
    {
        $emailChanges->cancel($request);
        $request->session()->forget('dev_login_code');

        return back();
    }
}
