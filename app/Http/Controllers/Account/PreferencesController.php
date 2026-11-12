<?php

namespace App\Http\Controllers\Account;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePreferencesRequest;
use App\Models\CalendarFeed;
use App\Models\City;
use App\Models\Consent;
use App\Services\Notifications\MessagingPreferences;
use App\Services\Reminders\ReminderSubscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S05: UI language, city, service notices and the separate optional marketing choice, plus
 * optional SMS/WhatsApp channels, consented personal reminders and the private calendar feed link.
 */
class PreferencesController extends Controller
{
    /**
     * Show the preferences form.
     */
    public function edit(Request $request, ReminderSubscriptions $reminders, MessagingPreferences $messaging): Response
    {
        $user = $request->user();
        $feed = CalendarFeed::query()->where('user_id', $user->id)->first();

        return Inertia::render('account/Preferences', [
            'preferences' => [
                'preferred_locale' => $user->preferred_locale,
                'city_id' => $user->city_id,
                'service_notices' => $user->service_notices,
                'marketing_opt_in' => $user->marketing_opt_in,
            ],
            'hasActiveBookings' => $user->bookings()->submitted()
                ->whereNotIn('status', collect(BookingStatus::cases())->filter->isTerminal()->map->value->all())
                ->exists(),
            'marketingUpdatedAt' => Consent::query()->where('user_id', $user->id)->where('purpose', 'marketing')->latest('id')->first()?->created_at?->toIso8601String(),
            'messaging' => $messaging->stateFor($user),
            'reminders' => $reminders->listFor($user),
            'reminderConsent' => [
                'granted' => $reminders->hasConsent($user),
                'updated_at' => $reminders->consentUpdatedAt($user),
            ],
            'calendarFeed' => [
                'enabled' => $feed !== null,
                'created_at' => $feed?->updated_at?->toIso8601String(),
                'last_accessed_at' => $feed?->last_accessed_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Save preferences, record marketing consent changes and switch the UI language.
     */
    public function update(UpdatePreferencesRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $marketingChanged = (bool) $validated['marketing_opt_in'] !== $user->marketing_opt_in;

        $user->update($validated);

        if ($marketingChanged) {
            Consent::record($user, 'marketing', null, null, (bool) $validated['marketing_opt_in']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Preferences saved.', [], $validated['preferred_locale'])]);

        $response = to_route('account.preferences', ['locale' => $validated['preferred_locale']])
            ->withCookie(cookie('locale', $validated['preferred_locale'], 60 * 24 * 365));

        if ($slug = City::query()->whereKey($validated['city_id'] ?? 0)->value('slug')) {
            $response->withCookie(cookie('city', $slug, 60 * 24 * 365));
        }

        return $response;
    }
}
