<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\WritesCategoryTranslations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Categories\LibraryCategoryRequest;
use App\Http\Requests\Admin\Operations\Categories\ReorderCategoriesRequest;
use App\Models\AuditEvent;
use App\Models\LibraryCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dharma Library category mutations. Editors may view; reviewers change. Every change is audited.
 */
class LibraryCategoryController extends Controller
{
    use FlashesToasts, WritesCategoryTranslations;

    /**
     * Add a library category (appended to the end unless a sort is given).
     */
    public function store(LibraryCategoryRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $category = LibraryCategory::create([
            ...$this->attributes($data),
            'sort' => $data['sort'] ?? ((int) LibraryCategory::query()->max('sort') + 1),
            'translations' => $this->mergeTelugu(null, $data),
        ]);

        AuditEvent::record('library_category.created', $category, null, ['slug' => $category->slug], $request->user());

        return $this->backWithToast("{$category->name} added to the library.");
    }

    /**
     * Edit a library category.
     */
    public function update(LibraryCategoryRequest $request, LibraryCategory $libraryCategory): RedirectResponse
    {
        $data = $request->validated();

        $libraryCategory->fill([
            ...$this->attributes($data),
            'sort' => $data['sort'] ?? $libraryCategory->sort,
            'translations' => $this->mergeTelugu($libraryCategory->translations, $data),
        ]);

        $changed = array_keys($libraryCategory->getDirty());
        $libraryCategory->save();

        AuditEvent::record('library_category.updated', $libraryCategory, null, ['fields' => $changed], $request->user());

        return $this->backWithToast("{$libraryCategory->name} saved.");
    }

    /**
     * Save a new display order.
     */
    public function reorder(ReorderCategoriesRequest $request): RedirectResponse
    {
        $ids = array_map('intval', $request->validated('ids'));

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                LibraryCategory::query()->whereKey($id)->update(['sort' => $position]);
            }
        });

        AuditEvent::record('library_category.reordered', null, null, ['order' => $ids], $request->user());

        return $this->backWithToast('Library category order saved.');
    }

    /**
     * Delete a category that has no articles.
     */
    public function destroy(Request $request, LibraryCategory $libraryCategory): RedirectResponse
    {
        $count = $libraryCategory->articles()->count();

        if ($count > 0) {
            throw DomainRuleException::because('IN_USE', trans_choice(
                '{1} :name has 1 article. Move it to another category before deleting.|[2,*] :name has :count articles. Move them to another category before deleting.',
                $count,
                ['name' => $libraryCategory->name, 'count' => $count],
            ));
        }

        $name = $libraryCategory->name;
        AuditEvent::record('library_category.deleted', $libraryCategory, null, ['slug' => $libraryCategory->slug], $request->user());
        $libraryCategory->delete();

        return $this->backWithToast("{$name} deleted.", 'info');
    }

    /**
     * Base attributes from validated input.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? null,
            'accent' => filled($data['accent'] ?? null) ? strtoupper($data['accent']) : null,
        ];
    }
}
