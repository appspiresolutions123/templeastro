<?php

namespace App\Http\Controllers;

use App\Models\City;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PreferenceController extends Controller
{
    /**
     * Save an explicit city and language choice (H S09). Never changes silently.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'city' => ['nullable', 'string', Rule::exists('cities', 'slug')],
            'locale' => ['required', Rule::in(array_keys(config('temple.locales')))],
            'return' => ['nullable', 'string', 'max:500'],
        ]);

        $path = $this->safeReturnPath($validated['return'] ?? null, $validated['locale']);

        $response = redirect($path)->withCookie(cookie('locale', $validated['locale'], 60 * 24 * 365));

        if (! empty($validated['city'])) {
            $response->withCookie(cookie('city', $validated['city'], 60 * 24 * 365));

            if ($user = $request->user()) {
                $user->update(['city_id' => City::where('slug', $validated['city'])->value('id'), 'preferred_locale' => $validated['locale']]);
            }
        } elseif ($user = $request->user()) {
            $user->update(['preferred_locale' => $validated['locale']]);
        }

        return $response;
    }

    /**
     * Only allow same-site relative paths (REQ 06: no open redirects), swapping the locale segment.
     */
    private function safeReturnPath(?string $return, string $locale): string
    {
        $basePath = (string) config('app.folder', '');
        $defaultPath = rtrim($basePath, '/').'/'.$locale;

        if (! $return || ! str_starts_with($return, '/') || str_starts_with($return, '//')) {
            return $defaultPath;
        }

        $parts = parse_url($return);

        if ($parts === false) {
            return $defaultPath;
        }

        $path = $parts['path'] ?? null;

        if (! is_string($path) || $path === '') {
            return $defaultPath;
        }

        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath.'/'))) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        $segments = array_values(array_filter(explode('/', trim($path, '/')), fn (string $segment): bool => $segment !== ''));

        if (array_key_exists($segments[0] ?? '', config('temple.locales'))) {
            $segments[0] = $locale;
        } else {
            array_unshift($segments, $locale);
        }

        $path = $basePath.'/'.implode('/', $segments);

        if (isset($parts['query'])) {
            $path .= '?'.$parts['query'];
        }

        if (isset($parts['fragment'])) {
            $path .= '#'.$parts['fragment'];
        }

        return $path;
    }
}
