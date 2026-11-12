<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\FamilyDateRequest;
use App\Models\FamilyDate;
use App\Models\User;
use App\Services\Reminders\ReminderSubscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Family birthdays, anniversaries and shraddhams in the family hub. Owner-only.
 */
class FamilyDateController extends Controller
{
    /**
     * Maximum family dates per devotee.
     */
    public const LIMIT = 60;

    /**
     * Add a family date.
     */
    public function store(FamilyDateRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->familyDates()->count() >= self::LIMIT) {
            throw DomainRuleException::because('LIMIT_REACHED', __('You can keep up to :count family dates.', ['count' => self::LIMIT]));
        }

        $user->familyDates()->create($request->dateAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Family date saved.')]);

        return back();
    }

    /**
     * Update a family date.
     */
    public function update(FamilyDateRequest $request, string $locale, FamilyDate $familyDate): RedirectResponse
    {
        $this->ensureOwns($request->user(), $familyDate);

        $familyDate->update($request->dateAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Family date updated.')]);

        return back();
    }

    /**
     * Delete a family date.
     */
    public function destroy(Request $request, string $locale, FamilyDate $familyDate, ReminderSubscriptions $reminders): RedirectResponse
    {
        $this->ensureOwns($request->user(), $familyDate);

        $reminders->forgetFamilyDate($familyDate);
        $familyDate->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Family date deleted.')]);

        return back();
    }

    /**
     * 404 unless the date belongs to the user.
     */
    private function ensureOwns(User $user, FamilyDate $familyDate): void
    {
        abort_unless($familyDate->user_id === $user->id, 404);
    }
}
