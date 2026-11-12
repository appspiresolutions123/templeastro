<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content editing boundary that understands scoped contributors. Content editors pass for
 * every type; temple, festival and library contributors only for their own type.
 *
 * Usage: `content.type` (any editable type; the `{type}` route parameter is checked when
 * present) or `content.type:festival` / `content.type:panchangam` for a fixed type.
 */
class EnsureContentTypeAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $type = null): Response
    {
        $user = $request->user();
        $type ??= is_string($request->route('type')) ? $request->route('type') : null;

        $allowed = $type === null
            ? $user !== null && $user->editableContentTypes() !== []
            : $user !== null && $user->canEditContentType($type);

        abort_unless($allowed, 403);

        return $next($request);
    }
}
