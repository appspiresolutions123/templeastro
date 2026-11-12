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
        if (! $return || ! str_starts_with($return, '/') || str_starts_with($return, '//')) {
            return '/'.$locale;
        }

        $segments = explode('/', ltrim($return, '/'));

        if (array_key_exists($segments[0] ?? '', config('temple.locales'))) {
            $segments[0] = $locale;
        } else {
            array_unshift($segments, $locale);
        }

        return '/'.implode('/', $segments);
    }
}
