<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\AreaLoginResponse;
use App\Http\Responses\SignedOutResponse;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Passkeys\Passkeys;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponse::class, AreaLoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, AreaLoginResponse::class);
        $this->app->singleton(PasskeyLoginResponse::class, AreaLoginResponse::class);
        $this->app->singleton(LogoutResponse::class, SignedOutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Only active staff with an effective role may sign in to the console (REQ 04, AC 11).
     * Every other account gets Fortify's generic failure, so nothing is enumerated.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', Str::lower((string) $request->input(Fortify::username())))->first();

            if ($user === null || $user->password === null || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            return self::mayUseStaffSignIn($user) ? $user : null;
        });

        // Passkey sign-in follows the same rule (suspended staff and disabled partners are refused).
        Passkeys::authorizeLoginUsing(fn (Request $request, $user): bool => $user instanceof User && self::mayUseStaffSignIn($user));

        Event::listen(function (Login $event): void {
            $user = $event->user;

            if (! $user instanceof User || (! $user->is_staff && ! $user->isPartner())) {
                return;
            }

            $user->forceFill(['last_login_at' => now()])->saveQuietly();
            AuditEvent::record($user->is_staff ? 'staff.signed_in' : 'partner.signed_in', $user, null, [], $user);
        });
    }

    /**
     * Active staff with an effective role, or a partner with portal access.
     */
    public static function mayUseStaffSignIn(User $user): bool
    {
        return ($user->is_staff && $user->status === 'active' && $user->activeRoles() !== []) || $user->isPartner();
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
