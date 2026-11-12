<?php

namespace App\Services\Account;

use App\Exceptions\DomainRuleException;
use App\Models\User;
use App\Services\Identity\LoginCodeService;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sends devotee sign-in codes. Staff accounts never receive an OTP (they use /admin/login with MFA);
 * they get a pointer email instead, so the on-screen response stays identical (no account enumeration).
 */
class SignInCodeSender
{
    /**
     * Create a new service instance.
     */
    public function __construct(private LoginCodeService $codes, private Notifier $notifier) {}

    /**
     * Send a code (or the staff notice). Returns the plain code in local environments only.
     *
     * @throws DomainRuleException When the email has requested too many codes recently.
     */
    public function send(string $email, ?string $ip): ?string
    {
        $email = self::normalize($email);
        $isStaff = User::query()->where('email', $email)->where('is_staff', true)->exists();

        if (! $isStaff) {
            return $this->codes->issue($email, $ip);
        }

        $key = self::rateLimitKey($email);

        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw DomainRuleException::because('RATE_LIMITED', __('Too many codes requested. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]));
        }

        RateLimiter::hit($key, 600);

        $this->notifier->direct(User::query()->where('email', $email)->first(), $email, 'staff_sign_in_notice', [
            'subject' => __('Temple Astro staff sign-in'),
            'body' => __('Staff accounts cannot use email codes. Sign in to the admin console at :url with your password and two-factor authentication.', ['url' => route('login')]),
        ]);

        return null;
    }

    /**
     * Seconds until another code may be requested for this email (0 when allowed now).
     */
    public static function retryAfter(string $email): int
    {
        $key = self::rateLimitKey(self::normalize($email));

        return RateLimiter::tooManyAttempts($key, 3) ? RateLimiter::availableIn($key) : 0;
    }

    /**
     * Normalised email address.
     */
    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }

    /**
     * Rate limiter key shared with LoginCodeService.
     */
    private static function rateLimitKey(string $email): string
    {
        return 'login-code:'.sha1($email);
    }
}
