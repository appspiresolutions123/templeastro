<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accounts signed in with an admin-issued temporary password must choose their own password
 * before using the operations console, staff settings or the partner portal.
 */
class RequirePasswordChange
{
    /**
     * Areas that stay closed until the password is changed.
     *
     * @var list<string>
     */
    private const GUARDED_PATHS = ['admin', 'admin/*', 'settings', 'settings/*', 'partner', 'partner/*'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->must_change_password || ! $request->is(...self::GUARDED_PATHS)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['code' => 'PASSWORD_CHANGE_REQUIRED', 'message' => 'Choose a new password before continuing.'], 423);
        }

        return redirect()->route('password.change');
    }
}
