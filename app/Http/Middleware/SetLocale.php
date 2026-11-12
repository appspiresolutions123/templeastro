<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the /{locale} route prefix. Locale never changes city or appointment timezone.
 */
class SetLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = (string) $request->route('locale');

        if (! array_key_exists($locale, config('temple.locales'))) {
            abort(404);
        }

        app()->setLocale($locale);
        URL::defaults(['locale' => $locale]);

        $response = $next($request);

        $alreadySet = collect($response->headers->getCookies())->contains(fn ($cookie) => $cookie->getName() === 'locale');

        if (! $alreadySet && $request->cookie('locale') !== $locale) {
            $response->headers->setCookie(cookie('locale', $locale, 60 * 24 * 365));
        }

        return $response;
    }
}
