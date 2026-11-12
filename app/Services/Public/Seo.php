<?php

namespace App\Services\Public;

use Illuminate\Support\Str;

/**
 * Builds the SEO payload every public page passes to `SeoHead` (REQ N06–N08):
 * title, description, canonical URL, locale alternates, social tags, robots and JSON-LD.
 */
class Seo
{
    /**
     * @param  array{noindex?: bool, type?: string, image?: string|null, json_ld?: list<array<string, mixed>>, keep_query?: list<string>, path?: string|null}  $options
     * @return array{title: string, description: string, canonical: string, alternates: list<array{locale: string, href: string}>, noindex: bool, type: string, image: string|null, site_name: string, locale: string, json_ld: list<string>}
     */
    public static function make(string $title, ?string $description = null, array $options = []): array
    {
        $request = request();
        $locale = app()->getLocale();
        $path = $options['path'] ?? $request->path();
        $segments = explode('/', trim((string) $path, '/'));

        if (array_key_exists($segments[0] ?? '', config('temple.locales'))) {
            array_shift($segments);
        }

        $rest = implode('/', array_filter($segments, fn (string $segment): bool => $segment !== ''));
        $query = collect($request->query())
            ->only($options['keep_query'] ?? [])
            ->reject(fn ($value, string $key): bool => blank($value) || ($key === 'page' && (int) $value <= 1))
            ->all();
        $suffix = $query ? '?'.http_build_query($query) : '';

        $urlFor = fn (string $code): string => url('/'.$code.($rest !== '' ? '/'.$rest : '')).$suffix;

        $alternates = collect(array_keys(config('temple.locales')))
            ->map(fn (string $code): array => ['locale' => $code, 'href' => $urlFor($code)])
            ->push(['locale' => 'x-default', 'href' => $urlFor(config('temple.default_locale'))])
            ->values()
            ->all();

        return [
            'title' => $title,
            'description' => Str::limit(trim(strip_tags((string) $description)) ?: __('Book poojas, astrology and Vastu appointments with verified providers, and read reviewed temple, Panchangam and festival information.'), 160),
            'canonical' => $urlFor($locale),
            'alternates' => $alternates,
            'noindex' => (bool) ($options['noindex'] ?? false),
            'type' => $options['type'] ?? 'website',
            'image' => $options['image'] ?? null,
            'site_name' => (string) config('app.name', 'Temple Astro'),
            'locale' => $locale === 'te' ? 'te_IN' : 'en_IN',
            'json_ld' => collect($options['json_ld'] ?? [])
                ->map(fn (array $data): string => (string) json_encode(['@context' => 'https://schema.org', ...$data], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP))
                ->values()
                ->all(),
        ];
    }

    /**
     * BreadcrumbList JSON-LD from label/href pairs.
     *
     * @param  list<array{label: string, href?: string|null}>  $crumbs
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $crumbs): array
    {
        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($crumbs)->values()->map(fn (array $crumb, int $index): array => array_filter([
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['label'],
                'item' => isset($crumb['href']) ? url($crumb['href']) : null,
            ]))->all(),
        ];
    }
}
