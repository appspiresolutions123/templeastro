<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Requests\Partner\UpdatePartnerPasswordRequest;
use App\Models\AuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

/**
 * Partner sign-in security (password, optional two-factor and passkeys via Fortify) and portal language.
 */
class AccountController extends Controller
{
    use InteractsWithPartner;

    /**
     * Account and security page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $canManageTwoFactor = Features::canManageTwoFactorAuthentication();
        $canManagePasskeys = Features::canManagePasskeys();

        return Inertia::render('partner/Account', [
            'email' => $user->email,
            'locale' => $user->preferred_locale ?: 'en',
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'canManageTwoFactor' => $canManageTwoFactor,
            'twoFactorEnabled' => $canManageTwoFactor && $user->hasEnabledTwoFactorAuthentication(),
            'requiresConfirmation' => $canManageTwoFactor && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm'),
            'canManagePasskeys' => $canManagePasskeys,
            'passkeys' => $canManagePasskeys
                ? $user->passkeys()->latest()->get(['id', 'name', 'credential', 'created_at', 'last_used_at'])
                    ->map(fn ($passkey) => [
                        'id' => $passkey->id,
                        'name' => $passkey->name,
                        'authenticator' => $passkey->authenticator,
                        'created_at' => $passkey->created_at?->toIso8601String(),
                        'last_used_at' => $passkey->last_used_at?->toIso8601String(),
                    ])->values()->all()
                : [],
        ]);
    }

    /**
     * Change the partner's password.
     */
    public function updatePassword(UpdatePartnerPasswordRequest $request): RedirectResponse
    {
        $request->user()->update(['password' => $request->validated('password')]);
        AuditEvent::record('partner.password_changed', $request->user(), null, [], $request->user());

        return $this->backWithToast(__('Password updated.'));
    }

    /**
     * Switch the portal language (stored on the account).
     */
    public function updateLocale(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', Rule::in(array_keys(config('temple.locales')))],
        ]);

        $request->user()->update(['preferred_locale' => $validated['locale']]);

        return back()->withCookie(cookie('locale', $validated['locale'], 60 * 24 * 365));
    }
}
