<?php

namespace App\Http\Controllers\Identity;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\SignInRequest;
use App\Services\Account\ReturnPath;
use App\Services\Account\SignInCodeSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S01: email entry for passwordless sign-in.
 */
class SignInController extends Controller
{
    /**
     * Show the sign-in form, remembering a safe return path.
     */
    public function show(Request $request): Response|RedirectResponse
    {
        $return = ReturnPath::sanitize($request->query('return'));

        if ($request->user()) {
            return redirect($return ?? route('account.dashboard'));
        }

        if ($return !== null) {
            $request->session()->put('identity.return', $return);
        } elseif ($request->has('return')) {
            $request->session()->forget('identity.return');
        }

        $intended = $request->session()->get('identity.return');

        return Inertia::render('identity/SignIn', [
            'email' => $request->session()->get('identity.email', ''),
            'returnPath' => $intended,
            'returnsToBooking' => is_string($intended) && preg_match('#^/[a-z]{2}/(book|checkout)/#', $intended) === 1,
            'retryAfter' => (int) $request->session()->get('identity.retry_after', 0),
        ]);
    }

    /**
     * Send a code and continue to verification. Responds identically whether or not an account exists.
     */
    public function store(SignInRequest $request, SignInCodeSender $sender): RedirectResponse
    {
        $email = SignInCodeSender::normalize($request->validated('email'));

        if ($return = ReturnPath::sanitize($request->validated('return'))) {
            $request->session()->put('identity.return', $return);
        }

        try {
            $code = $sender->send($email, $request->ip());
        } catch (DomainRuleException $e) {
            if ($e->errorCode !== 'RATE_LIMITED') {
                throw $e;
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $e->getMessage()])
                ->with('identity.retry_after', SignInCodeSender::retryAfter($email));
        }

        $request->session()->put('identity.email', $email);
        $request->session()->put('identity.sent_at', now()->getTimestamp());
        $request->session()->forget('identity.retry_after');

        if ($code !== null) {
            $request->session()->put('dev_login_code', $code);
        } else {
            $request->session()->forget('dev_login_code');
        }

        return redirect()->route('verify');
    }
}
