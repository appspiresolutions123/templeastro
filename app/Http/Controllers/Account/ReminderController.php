<?php

namespace App\Http\Controllers\Account;

use App\Enums\ReminderKind;
use App\Enums\ReminderLead;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\StoreReminderRequest;
use App\Models\City;
use App\Models\FamilyDate;
use App\Models\Festival;
use App\Models\ReminderSubscription;
use App\Services\Reminders\ReminderSubscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Consent-based personal reminders: festival days, family dates and the daily Panchangam summary.
 */
class ReminderController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private ReminderSubscriptions $reminders) {}

    /**
     * Turn on a reminder from a festival or Panchangam page, or for a family date.
     */
    public function store(StoreReminderRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $lead = ReminderLead::from($validated['lead']);

        if ($validated['kind'] === ReminderKind::Festival->value) {
            $festival = Festival::query()->where('status', 'published')->where('slug', $validated['festival'])->firstOrFail();
            $this->reminders->subscribeToFestival($user, $festival, $lead);
            $message = __('Reminder set for :festival.', ['festival' => $festival->translated('name')]);
        } elseif ($validated['kind'] === ReminderKind::FamilyDate->value) {
            $date = FamilyDate::query()->where('user_id', $user->id)->findOrFail($validated['family_date']);
            $this->reminders->subscribeToFamilyDate($user, $date, $lead);
            $message = __('Reminder set for :label.', ['label' => $date->label]);
        } else {
            $city = City::query()->where('slug', $validated['city'])->firstOrFail();
            $this->reminders->subscribeToPanchangam($user, $city);
            $message = __('Daily Panchangam summary turned on for :city.', ['city' => $city->translated('name')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /**
     * Pause or resume a reminder.
     */
    public function update(Request $request, string $locale, ReminderSubscription $reminder): RedirectResponse
    {
        abort_unless($reminder->user_id === $request->user()->id, 404);

        $validated = $request->validate(['active' => ['required', 'boolean']]);

        $this->reminders->setActive($reminder, (bool) $validated['active']);

        Inertia::flash('toast', ['type' => 'success', 'message' => $validated['active'] ? __('Reminder resumed.') : __('Reminder paused.')]);

        return back();
    }

    /**
     * Delete a reminder.
     */
    public function destroy(Request $request, string $locale, ReminderSubscription $reminder): RedirectResponse
    {
        abort_unless($reminder->user_id === $request->user()->id, 404);

        $reminder->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reminder deleted.')]);

        return back();
    }

    /**
     * Grant or withdraw consent for reminder emails. Withdrawing pauses every reminder.
     */
    public function consent(Request $request): RedirectResponse
    {
        $validated = $request->validate(['granted' => ['required', 'boolean']]);

        $this->reminders->recordConsent($request->user(), (bool) $validated['granted']);

        Inertia::flash('toast', ['type' => 'success', 'message' => $validated['granted']
            ? __('You agreed to receive reminder emails.')
            : __('Consent withdrawn. All your reminders are paused.')]);

        return back();
    }
}
