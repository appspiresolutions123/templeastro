<?php

namespace App\Http\Controllers\Identity;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\VerifyCodeRequest;
use App\Services\Account\SignInCodeSender;
use App\Services\Identity\LoginCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S02: one-time code entry with expiry, resend countdown and attempt limits (AC 11).
 */
class VerifyController extends Controller
{
    /**
     * Seconds a devotee waits before asking for another code.
     */
    public const RESEND_AFTER_SECONDS = 45;

    /**
     * Show the code form for the email held in the session (never in the URL).
     */
    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('account.dashboard');
        }

        $email = $request->session()->get('identity.email');

        if (! is_string($email)) {
            return redirect()->route('sign-in');
        }

        $sentAt = (int) $request->session()->get('identity.sent_at', now()->getTimestamp());
        $retryAfter = SignInCodeSender::retryAfter($email);

        return Inertia::render('identity/Verify', [
            'maskedEmail' => $this->mask($email),
            'expiresAt' => now()->setTimestamp($sentAt)->addMinutes(LoginCodeService::TTL_MINUTES)->toIso8601String(),
            'resendAvailableAt' => now()->setTimestamp(max($sentAt + self::RESEND_AFTER_SECONDS, now()->getTimestamp() + $retryAfter))->toIso8601String(),
            'ttlMinutes' => LoginCodeService::TTL_MINUTES,
            'maxAttempts' => LoginCodeService::MAX_ATTEMPTS,
            'errorCode' => $request->session()->get('identity.error_code'),
            'staffSignInUrl' => route('login'),
        ]);
    }

    /**
     * Check the code, then sign in and return to the remembered path.
     */
    public function store(VerifyCodeRequest $request, LoginCodeService $codes): RedirectResponse
    {
        $email = $request->session()->get('identity.email');

        if (! is_string($email)) {
            return redirect()->route('sign-in');
        }

        try {
            $user = $codes->verify($email, $request->validated('code'));
        } catch (DomainRuleException $e) {
            return back()->withErrors(['code' => $e->getMessage()])->with('identity.error_code', $e->errorCode);
        }

        if ($user->is_staff) {
            $request->session()->forget(['identity.email', 'identity.sent_at', 'dev_login_code']);

            return redirect()->route('login')->with('status', __('Staff accounts sign in here with a password and two-factor authentication.'));
        }

        $return = $request->session()->pull('identity.return');

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(['identity.email', 'identity.sent_at', 'identity.retry_after', 'dev_login_code']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Signed in. Welcome, :name.', ['name' => $user->name])]);

        return redirect(is_string($return) ? $return : route('account.dashboard'));
    }

    /**
     * Send a fresh code, honouring the same limits as the first request.
     */
    public function resend(Request $request, SignInCodeSender $sender): RedirectResponse
    {
        $email = $request->session()->get('identity.email');

        if (! is_string($email)) {
            return redirect()->route('sign-in');
        }

        $sentAt = (int) $request->session()->get('identity.sent_at', 0);

        if (now()->getTimestamp() < $sentAt + self::RESEND_AFTER_SECONDS) {
            return back()->withErrors(['resend' => __('Please wait a few seconds before asking for another code.')]);
        }

        try {
            $code = $sender->send($email, $request->ip());
        } catch (DomainRuleException $e) {
            if ($e->errorCode !== 'RATE_LIMITED') {
                throw $e;
            }

            return back()->withErrors(['resend' => $e->getMessage()]);
        }

        $request->session()->put('identity.sent_at', now()->getTimestamp());

        if ($code !== null) {
            $request->session()->put('dev_login_code', $code);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We sent a new code. Earlier codes no longer work.')]);

        return back();
    }

    /**
     * Masked address so the screen confirms where the code went without exposing it in full.
     */
    private function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email), 2, '');

        return mb_substr($local, 0, 2).str_repeat('•', max(3, mb_strlen($local) - 2)).'@'.$domain;
    }
}
