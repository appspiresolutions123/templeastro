<?php

namespace App\Services\Account;

use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Two-step email change: prove control of the new address with a code, then swap
 * and notify the previous address (REQ U01).
 */
class EmailChangeService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    private const SESSION_KEY = 'account.email_change';

    /**
     * Send a verification code to the new address.
     *
     * @return string|null The plain code in local environments only.
     */
    public function request(Request $request, User $user, string $newEmail): ?string
    {
        $newEmail = Str::lower(trim($newEmail));
        $key = 'email-change:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw DomainRuleException::because('RATE_LIMITED', __('Too many codes requested. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]));
        }

        RateLimiter::hit($key, 600);

        $code = (string) random_int(100000, 999999);

        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->id,
            'email' => $newEmail,
            'hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES)->getTimestamp(),
            'attempts' => 0,
        ]);

        app(Notifier::class)->emailChangeCode($user, $newEmail, $code, self::TTL_MINUTES);

        return app()->isLocal() ? $code : null;
    }

    /**
     * Verify the code and swap the address, notifying the old one.
     */
    public function confirm(Request $request, User $user, string $code): User
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || $pending['user_id'] !== $user->id || $pending['expires_at'] < now()->getTimestamp()) {
            $request->session()->forget(self::SESSION_KEY);

            throw DomainRuleException::because('CODE_EXPIRED', __('This code has expired. Request a new one.'));
        }

        if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
            $request->session()->forget(self::SESSION_KEY);

            throw DomainRuleException::because('CODE_LOCKED', __('Too many incorrect attempts. Request a new code.'));
        }

        if (! Hash::check($code, $pending['hash'])) {
            $pending['attempts']++;
            $request->session()->put(self::SESSION_KEY, $pending);

            throw DomainRuleException::because('CODE_INVALID', __('That code is not correct. :left attempts left.', ['left' => self::MAX_ATTEMPTS - $pending['attempts']]));
        }

        if (User::query()->where('email', $pending['email'])->whereKeyNot($user->id)->exists()) {
            $request->session()->forget(self::SESSION_KEY);

            throw DomainRuleException::because('EMAIL_UNAVAILABLE', __('This email address cannot be used. Try a different one.'));
        }

        $previous = $user->email;

        DB::transaction(function () use ($user, $pending, $previous): void {
            $user->forceFill(['email' => $pending['email'], 'email_verified_at' => now()])->save();
            AuditEvent::record('user.email_changed', $user, 'Devotee verified a new email address', ['previous_domain' => Str::after($previous, '@')], $user);
        });

        $request->session()->forget(self::SESSION_KEY);

        app(Notifier::class)->direct($user, $previous, 'email_changed_notice', [
            'subject' => __('Your Temple Astro email was changed'),
            'body' => __('The email for your Temple Astro account was changed to :email. If you did not make this change, contact :support right away.', [
                'email' => $user->maskedEmail(),
                'support' => config('temple.support.email'),
            ]),
        ]);

        return $user;
    }

    /**
     * Cancel a pending change.
     */
    public function cancel(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    /**
     * The pending change for display, if any.
     *
     * @return array{email: string, expires_at: string}|null
     */
    public function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || $pending['user_id'] !== $request->user()?->id || $pending['expires_at'] < now()->getTimestamp()) {
            return null;
        }

        return ['email' => $pending['email'], 'expires_at' => now()->setTimestamp($pending['expires_at'])->toIso8601String()];
    }
}
