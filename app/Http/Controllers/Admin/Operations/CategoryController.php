<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\Permission;
use App\Enums\ServiceDomain;
use App\Http\Controllers\Controller;
use App\Models\LibraryCategory;
use App\Models\ServiceCategory;
use App\Support\CategoryIcons;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Category management: service categories per domain and Dharma Library categories.
 */
class CategoryController extends Controller
{
    /**
     * Tabbed category list. Each tab is visible only with its own permission.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canServices = $user->hasPermission(Permission::ManageServices);
        $canViewLibrary = $user->hasPermission(Permission::EditContent) || $user->hasPermission(Permission::ReviewContent);

        abort_unless($canServices || $canViewLibrary, 403);

        $available = array_values(array_filter([$canServices ? 'services' : null, $canViewLibrary ? 'library' : null]));
        $tab = in_array($request->query('tab'), $available, true) ? (string) $request->query('tab') : $available[0];
        $domain = ServiceDomain::tryFrom((string) $request->query('domain'));
        $filters = [
            'tab' => $tab,
            'q' => is_string($request->query('q')) ? Str::limit(trim($request->query('q')), 80, '') : '',
            'domain' => $domain && in_array($domain, ServiceDomain::catalog(), true) ? $domain->value : '',
            'telugu' => $request->query('telugu') === 'missing' ? 'missing' : '',
        ];

        return Inertia::render('admin/categories/Index', [
            'tab' => $tab,
            'filters' => $filters,
            'tabs' => array_map(fn (string $key): array => [
                'key' => $key,
                'label' => $key === 'services' ? 'Service categories' : 'Library categories',
                'count' => $key === 'services' ? ServiceCategory::count() : LibraryCategory::count(),
            ], $available),
            'serviceGroups' => $canServices ? $this->serviceGroups($filters) : [],
            'libraryCategories' => $canViewLibrary ? $this->libraryRows($filters) : [],
            'canManageServices' => $canServices,
            'canManageLibrary' => $user->hasPermission(Permission::ReviewContent),
            'icons' => CategoryIcons::options(),
            'domains' => collect(ServiceDomain::catalog())->map(fn (ServiceDomain $domain): array => ['value' => $domain->value, 'label' => $domain->label()])->all(),
        ]);
    }

    /**
     * Service categories grouped by domain, narrowed by search, domain and missing Telugu name.
     *
     * @param  array{q: string, domain: string, telugu: string}  $filters
     * @return list<array{domain: string, label: string, categories: list<array<string, mixed>>}>
     */
    private function serviceGroups(array $filters): array
    {
        $categories = $this->narrow(ServiceCategory::query(), $filters)
            ->when($filters['domain'] !== '', fn (Builder $q) => $q->where('domain', $filters['domain']))
            ->withCount(['services', 'services as published_services_count' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (ServiceCategory $category): string => $category->domain->value);

        return collect(ServiceDomain::catalog())
            ->filter(fn (ServiceDomain $domain): bool => $filters['domain'] === '' || $domain->value === $filters['domain'])
            ->values()
            ->map(fn (ServiceDomain $domain): array => [
                'domain' => $domain->value,
                'label' => $domain->label(),
                'categories' => ($categories[$domain->value] ?? collect())->map(fn (ServiceCategory $category): array => [
                    'id' => $category->id,
                    'domain' => $domain->value,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'description' => $category->description,
                    'icon' => $category->icon,
                    'sort' => $category->sort,
                    'name_te' => $category->translations['te']['name'] ?? null,
                    'description_te' => $category->translations['te']['description'] ?? null,
                    'services_count' => (int) $category->services_count,
                    'published_services_count' => (int) $category->published_services_count,
                    'updated_at' => $category->updated_at?->toIso8601String(),
                ])->values()->all(),
            ])->all();
    }

    /**
     * Library categories in display order, narrowed by search and missing Telugu name.
     *
     * @param  array{q: string, domain: string, telugu: string}  $filters
     * @return list<array<string, mixed>>
     */
    private function libraryRows(array $filters): array
    {
        return $this->narrow(LibraryCategory::query(), $filters)
            ->withCount(['articles', 'articles as published_articles_count' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('sort')
            ->orderBy('name')
            ->get()
            ->map(fn (LibraryCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'icon' => $category->icon,
                'accent' => $category->accent,
                'sort' => $category->sort,
                'name_te' => $category->translations['te']['name'] ?? null,
                'description_te' => $category->translations['te']['description'] ?? null,
                'articles_count' => (int) $category->articles_count,
                'published_articles_count' => (int) $category->published_articles_count,
                'updated_at' => $category->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Apply the name / slug search and the missing-Telugu filter.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array{q: string, domain: string, telugu: string}  $filters
     * @return Builder<TModel>
     */
    private function narrow(Builder $query, array $filters): Builder
    {
        $term = '%'.$filters['q'].'%';

        return $query
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('name', 'like', $term)->orWhere('slug', 'like', $term)))
            ->when($filters['telugu'] === 'missing', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereNull('translations->te->name')
                ->orWhere('translations->te->name', '')));
    }
}
