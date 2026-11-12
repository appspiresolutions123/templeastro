<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;

/**
 * After staff/partner sign-in (password, two-factor or passkey), send staff to the operations console and partners to the
 * partner portal. An intended URL is honoured only when it belongs to that person's area.
 */
class AreaLoginResponse implements LoginResponse, PasskeyLoginResponse, TwoFactorLoginResponse
{
    /**
     * Create an HTTP response that represents the object.
     *
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $home = $user?->is_staff ? '/admin' : '/partner';

        // A temporary password must be replaced before anything else (RequirePasswordChange).
        if ($user?->must_change_password) {
            $home = route('password.change', absolute: false);
        }

        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false, 'redirect' => $home]);
        }

        $intended = (string) $request->session()->pull('url.intended', '');
        $path = (string) parse_url($intended, PHP_URL_PATH);
        $allowed = $user?->is_staff
            ? str_starts_with($path, '/admin') || str_starts_with($path, '/settings') || ($user->isPartner() && str_starts_with($path, '/partner'))
            : str_starts_with($path, '/partner');

        return redirect()->to($allowed && $intended !== '' && ! $user?->must_change_password ? $intended : $home);
    }
}
