<?php

namespace App\Http\Middleware;

use App\Enums\ServiceDomain;
use App\Models\City;
use App\Models\LibraryCategory;
use App\Models\PanchangamDay;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Models\Temple;
use App\Services\Account\NoticeFeed;
use App\Services\Ecosystem\SavedItems;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'basePath' => config('app.folder'),
            'locale' => fn () => app()->getLocale(),
            'locales' => collect(config('temple.locales'))->map(fn ($l, $code) => ['code' => $code, ...$l])->values(),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'is_staff' => $user->is_staff,
                    'email_verified_at' => $user->email_verified_at,
                    'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                    'roles' => $user->is_staff ? collect($user->activeRoles())->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()]) : [],
                    'permissions' => $user->is_staff ? $user->permissionValues() : [],
                ] : null,
            ],
            'saved' => fn () => $user && ! $user->is_staff ? app(SavedItems::class)->keysFor($user) : [],
            'unreadNotices' => fn () => $user && ! $user->is_staff ? app(NoticeFeed::class)->unreadCount($user) : 0,
            'city' => fn () => $this->currentCity($request),
            'today' => fn () => $this->todayPanchangam($request),
            'navigation' => fn () => $this->navigation(),
            'cities' => fn () => Cache::remember('cities.summary.'.app()->getLocale(), 600, fn () => City::query()->orderBy('sort')->orderBy('name')->get()->map->toSummary()->values()->all()),
            'support' => fn () => [...config('temple.support'), 'hours' => __((string) config('temple.support.hours'))],
            'demoData' => fn () => (bool) Setting::get('data.demo_mode', true),
            'devLoginCode' => fn () => app()->isLocal() ? $request->session()->get('dev_login_code') : null,
            'devInbox' => ! app()->isProduction(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Links for the header's second-row menus: pooja categories, popular astrology and Vastu
     * services, featured temples and library categories. Published records only; cached briefly.
     *
     * @return array<string, list<array{label: string, slug: string}>>
     */
    protected function navigation(): array
    {
        return Cache::remember('header.navigation.'.app()->getLocale(), 600, function (): array {
            $services = fn (ServiceDomain $domain): array => Service::query()->published()->where('domain', $domain)
                ->orderBy('id')->limit(4)->get()
                ->map(fn (Service $service): array => ['label' => (string) $service->translated('title'), 'slug' => $service->slug])->all();

            return [
                'poojaCategories' => ServiceCategory::query()->where('domain', ServiceDomain::Pooja)->orderBy('id')->limit(6)->get()
                    ->map(fn (ServiceCategory $category): array => ['label' => (string) $category->translated('name'), 'slug' => $category->slug])->all(),
                'astrologyServices' => $services(ServiceDomain::Astrology),
                'vastuServices' => $services(ServiceDomain::Vastu),
                'temples' => Temple::query()->published()->orderBy('id')->limit(5)->get()
                    ->map(fn (Temple $temple): array => ['label' => (string) $temple->translated('name'), 'slug' => $temple->slug])->all(),
                'libraryCategories' => LibraryCategory::query()->orderBy('id')->limit(6)->get()
                    ->map(fn (LibraryCategory $category): array => ['label' => (string) $category->translated('name'), 'slug' => $category->slug])->all(),
            ];
        });
    }

    /**
     * Today's tithi and nakshatra for the selected city, shown in the header's top bar.
     *
     * @return array{date: string, city: string, city_slug: string, tithi: string|null, paksha: string|null, nakshatra: string|null}|null
     */
    protected function todayPanchangam(Request $request): ?array
    {
        $city = $this->currentCity($request);

        if (! $city || ! ($city['is_panchangam_supported'] ?? true)) {
            return null;
        }

        $date = now($city['timezone'] ?? config('app.timezone'))->toDateString();

        return Cache::remember("header.today.{$city['slug']}.{$date}.".app()->getLocale(), 900, function () use ($city, $date): ?array {
            $day = PanchangamDay::query()
                ->where('city_id', $city['id'])
                ->whereDate('date', $date)
                ->where('status', 'published')
                ->first(['tithi', 'nakshatra']);

            return $day ? [
                'date' => $date,
                'city' => (string) $city['name'],
                'city_slug' => (string) $city['slug'],
                'tithi' => $day->tithi['name'] ?? null,
                'paksha' => $day->tithi['paksha'] ?? null,
                'nakshatra' => $day->nakshatra['name'] ?? null,
            ] : null;
        });
    }

    /**
     * Selected city from the explicit cookie choice, falling back to the default city.
     *
     * @return array<string, mixed>|null
     */
    protected function currentCity(Request $request): ?array
    {
        $slug = $request->cookie('city') ?: config('temple.default_city');

        return Cache::remember('city.summary.'.$slug.'.'.app()->getLocale(), 600, fn () => City::query()->where('slug', $slug)->first()?->toSummary()
            ?? City::query()->orderBy('sort')->first()?->toSummary());
    }
}
