<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\SavedItem;
use App\Services\Ecosystem\SavedItems;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Save buttons on public cards and pages; the list lives in the family hub.
 */
class SavedItemController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private SavedItems $saved) {}

    /**
     * Save or un-save a public record.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(SavedItem::TYPES))],
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $isSaved = $this->saved->toggle($request->user(), $validated['type'], (int) $validated['id']);

        Inertia::flash('toast', ['type' => 'success', 'message' => $isSaved ? __('Saved to My family.') : __('Removed from saved.')]);

        return back();
    }

    /**
     * Remove a saved item from the hub (also works for records that are no longer public).
     */
    public function destroy(Request $request, string $locale, SavedItem $savedItem): RedirectResponse
    {
        abort_unless($savedItem->user_id === $request->user()->id, 404);

        $savedItem->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed from saved.')]);

        return back();
    }
}
