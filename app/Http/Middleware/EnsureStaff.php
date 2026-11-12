<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Separate authorization boundary for /admin. Staff must be active, hold an
 * effective role and (in production) have confirmed two-factor authentication.
 */
class EnsureStaff
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->is_staff || $user->status !== 'active' || ! $user->hasPermission(Permission::ViewAdmin)) {
            abort(403);
        }

        if (config('temple.admin_requires_mfa') && $user->two_factor_confirmed_at === null && ! $request->routeIs('profile.*', 'security.*', 'user-password.*', 'appearance.*', 'two-factor.*', 'passkey*', 'password.confirm*', 'logout')) {
            return redirect()->route('security.edit');
        }

        app()->setLocale('en');

        return $next($request);
    }
}
