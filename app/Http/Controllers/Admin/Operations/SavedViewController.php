<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Http\Controllers\Controller;
use App\Models\SavedView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Per-staff saved views on the main console lists. Views store only the list's query string
 * (filters and sort), are private to their owner and are re-checked against the list's
 * permission on every request.
 */
class SavedViewController extends Controller
{
    /**
     * The viewer's saved views for one list.
     */
    public function index(Request $request): JsonResponse
    {
        $list = $request->validate(['list' => ['required', Rule::in(array_keys(SavedView::LISTS))]])['list'];
        abort_unless(SavedView::allows($request->user(), $list), 403);

        return response()->json(['views' => $this->views($request, $list)]);
    }

    /**
     * Save (or overwrite by name) the current filters as a view.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'list' => ['required', Rule::in(array_keys(SavedView::LISTS))],
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'query' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_unless(SavedView::allows($request->user(), $data['list']), 403);

        $name = trim($data['name']);
        $existing = SavedView::query()->where('user_id', $request->user()->id)->where('list', $data['list'])->where('name', $name)->first();

        if ($existing === null && SavedView::query()->where('user_id', $request->user()->id)->where('list', $data['list'])->count() >= SavedView::LIMIT) {
            return response()->json(['message' => 'You can keep up to '.SavedView::LIMIT.' saved views per list. Delete one first.', 'errors' => ['name' => ['Saved view limit reached.']]], 422);
        }

        $view = $existing ?? new SavedView(['list' => $data['list'], 'name' => $name]);
        $view->forceFill(['user_id' => $request->user()->id, 'query' => $this->cleanQuery((string) ($data['query'] ?? ''))])->save();

        return response()->json(['view' => $this->present($view), 'views' => $this->views($request, $data['list'])], $existing ? 200 : 201);
    }

    /**
     * Delete one of the viewer's own views.
     */
    public function destroy(Request $request, SavedView $savedView): JsonResponse
    {
        abort_unless($savedView->user_id === $request->user()->id, 404);
        $list = $savedView->list;
        $savedView->delete();

        return response()->json(['views' => $this->views($request, $list)]);
    }

    /**
     * Drop paging and anything that is not a plain key=value pair.
     */
    private function cleanQuery(string $query): string
    {
        parse_str(ltrim($query, '?'), $params);

        $params = array_filter(
            $params,
            fn ($value, $key) => is_string($key) && is_scalar($value) && $value !== '' && ! in_array($key, ['page', 'message'], true) && preg_match('/^[a-z_]{1,40}$/', $key) === 1,
            ARRAY_FILTER_USE_BOTH,
        );
        ksort($params);

        return http_build_query($params);
    }

    /**
     * @return list<array{id: int, name: string, query: string}>
     */
    private function views(Request $request, string $list): array
    {
        return SavedView::query()
            ->where('user_id', $request->user()->id)
            ->where('list', $list)
            ->orderBy('name')
            ->get()
            ->map(fn (SavedView $view) => $this->present($view))
            ->all();
    }

    /**
     * @return array{id: int, name: string, query: string}
     */
    private function present(SavedView $view): array
    {
        return ['id' => $view->id, 'name' => $view->name, 'query' => $view->query];
    }
}
