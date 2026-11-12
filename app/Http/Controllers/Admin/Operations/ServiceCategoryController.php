<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\ServiceDomain;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\WritesCategoryTranslations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Categories\ReorderCategoriesRequest;
use App\Http\Requests\Admin\Operations\Categories\ServiceCategoryRequest;
use App\Models\AuditEvent;
use App\Models\ServiceCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Service category mutations (pooja / astrology / vastu). Every change is audited.
 */
class ServiceCategoryController extends Controller
{
    use FlashesToasts, WritesCategoryTranslations;

    /**
     * Add a category to a domain (appended to the end unless a sort is given).
     */
    public function store(ServiceCategoryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $domain = ServiceDomain::from($data['domain']);

        $category = ServiceCategory::create([
            'domain' => $domain,
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? null,
            'sort' => $data['sort'] ?? ((int) ServiceCategory::query()->where('domain', $domain)->max('sort') + 1),
            'translations' => $this->mergeTelugu(null, $data),
        ]);

        AuditEvent::record('service_category.created', $category, null, ['domain' => $domain->value, 'slug' => $category->slug], $request->user());

        return $this->backWithToast("{$category->name} added to {$domain->label()}.");
    }

    /**
     * Edit name, slug, description, icon, order and Telugu copy. The domain never changes.
     */
    public function update(ServiceCategoryRequest $request, ServiceCategory $serviceCategory): RedirectResponse
    {
        $data = $request->validated();

        $serviceCategory->fill([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? null,
            'sort' => $data['sort'] ?? $serviceCategory->sort,
            'translations' => $this->mergeTelugu($serviceCategory->translations, $data),
        ]);

        $changed = array_keys($serviceCategory->getDirty());
        $serviceCategory->save();

        AuditEvent::record('service_category.updated', $serviceCategory, null, ['fields' => $changed], $request->user());

        return $this->backWithToast("{$serviceCategory->name} saved.");
    }

    /**
     * Save a new display order for one domain.
     */
    public function reorder(ReorderCategoriesRequest $request): RedirectResponse
    {
        $ids = array_map('intval', $request->validated('ids'));
        $domain = ServiceDomain::from($request->validated('domain'));

        DB::transaction(function () use ($ids, $domain): void {
            foreach ($ids as $position => $id) {
                ServiceCategory::query()->whereKey($id)->where('domain', $domain)->update(['sort' => $position]);
            }
        });

        AuditEvent::record('service_category.reordered', null, null, ['domain' => $domain->value, 'order' => $ids], $request->user());

        return $this->backWithToast("{$domain->label()} category order saved.");
    }

    /**
     * Delete a category that no service uses.
     */
    public function destroy(Request $request, ServiceCategory $serviceCategory): RedirectResponse
    {
        $count = $serviceCategory->services()->count();

        if ($count > 0) {
            throw DomainRuleException::because('IN_USE', trans_choice(
                '{1} :name is used by 1 service. Move it to another category before deleting.|[2,*] :name is used by :count services. Move them to another category before deleting.',
                $count,
                ['name' => $serviceCategory->name, 'count' => $count],
            ));
        }

        $name = $serviceCategory->name;
        AuditEvent::record('service_category.deleted', $serviceCategory, null, ['domain' => $serviceCategory->domain->value, 'slug' => $serviceCategory->slug], $request->user());
        $serviceCategory->delete();

        return $this->backWithToast("{$name} deleted.", 'info');
    }
}
