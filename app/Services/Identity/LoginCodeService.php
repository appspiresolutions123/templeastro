<?php

namespace App\Services\Identity;

use App\Exceptions\DomainRuleException;
use App\Models\LoginCode;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Passwordless email one-time codes for devotees (REQ 04, U S01–S02, AC 11).
 */
class LoginCodeService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /**
     * Create a new service instance.
     */
    public function __construct(private Notifier $notifier) {}

    /**
     * Issue a code. Responds identically whether or not an account exists.
     *
     * @return string|null The plain code in local environments only (for demo sign-in), otherwise null.
     */
    public function issue(string $email, ?string $ip): ?string
    {
        $email = Str::lower(trim($email));
        $key = 'login-code:'.sha1($email);

        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw DomainRuleException::because('RATE_LIMITED', __('Too many codes requested. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]));
        }

        RateLimiter::hit($key, 600);

        LoginCode::query()->where('email', $email)->whereNull('consumed_at')->update(['consumed_at' => now()]);

        $code = (string) random_int(100000, 999999);

        LoginCode::create([
            'email' => $email,
            'code_hash' => Hash::make($code),
            'ip_address' => $ip,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        $this->notifier->loginCode($email, $code, self::TTL_MINUTES);

        return app()->isLocal() ? $code : null;
    }

    /**
     * Verify a code and return the (possibly new) verified user.
     */
    public function verify(string $email, string $code): User
    {
        $email = Str::lower(trim($email));

        $record = LoginCode::query()
            ->where('email', $email)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($record === null || $record->expires_at->isPast()) {
            throw DomainRuleException::because('CODE_EXPIRED', __('This code has expired. Request a new one.'));
        }

        if ($record->attempts >= self::MAX_ATTEMPTS) {
            $record->update(['consumed_at' => now()]);

            throw DomainRuleException::because('CODE_LOCKED', __('Too many incorrect attempts. Request a new code.'));
        }

        if (! Hash::check($code, $record->code_hash)) {
            $record->increment('attempts');

            throw DomainRuleException::because('CODE_INVALID', __('That code is not correct. :left attempts left.', ['left' => self::MAX_ATTEMPTS - $record->attempts]));
        }

        $record->update(['consumed_at' => now()]);

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::create([
                'name' => Str::of($email)->before('@')->replace(['.', '_', '-'], ' ')->title()->toString(),
                'email' => $email,
                'preferred_locale' => app()->getLocale(),
            ]);
        }

        if ($user->status !== 'active') {
            throw DomainRuleException::because('ACCOUNT_SUSPENDED', __('This account cannot sign in. Please contact support.'));
        }

        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now(), 'last_login_at' => now()])->save();

        return $user;
    }
}
