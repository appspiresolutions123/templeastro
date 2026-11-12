<?php

namespace App\Http\Controllers\Account;

use App\Enums\ServiceDomain;
use App\Http\Controllers\Account\Concerns\FindsOwnedRecords;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Participant;
use App\Models\Service;
use App\Services\Account\RebookDraft;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Shortcuts into the booking wizard: "Book again" from an earlier booking and "Book for this
 * day" from a family observance. Both only prepare a draft; the devotee reviews and submits.
 */
class BookAgainController extends Controller
{
    use FindsOwnedRecords;

    /**
     * Create a new controller instance.
     */
    public function __construct(private RebookDraft $rebook) {}

    /**
     * Copy an earlier booking into a new request and open the details step.
     */
    public function store(Request $request, string $locale, Booking $booking): RedirectResponse
    {
        $this->ensureOwnsBooking($request->user(), $booking);
        $booking->loadMissing('service');

        if (! $this->rebook->canRebook($booking)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This service is not taking new requests right now. Browse similar services instead.')]);

            return back();
        }

        $query = $this->rebook->fromBooking($booking);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We copied the details from :reference. Check them, then choose a new date.', ['reference' => $booking->reference])]);

        return redirect()->route('booking.details', ['serviceId' => $booking->service_id, ...$query]);
    }

    /**
     * Start a request for a service on a family observance day, optionally for a family member.
     */
    public function forDay(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('status', 'published')],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'participant_id' => ['nullable', 'integer'],
        ]);

        $service = Service::query()->whereKey($validated['service_id'])->where('domain', '!=', ServiceDomain::Pilgrimage->value)->firstOrFail();
        $participant = isset($validated['participant_id'])
            ? Participant::query()->where('user_id', $user->id)->find($validated['participant_id'])
            : null;

        $result = $this->rebook->forDay($user, $service, $validated['date'], $participant);

        Inertia::flash('toast', $result['date_kept']
            ? ['type' => 'success', 'message' => __('We picked :date for you. Add the details, then choose a time window.', ['date' => Carbon::parse($validated['date'])->locale(app()->getLocale())->translatedFormat('j F')])]
            : ['type' => 'info', 'message' => __('Requests open up to three weeks ahead and need :hours hours notice, so choose the nearest date that works on the schedule step.', ['hours' => $service->lead_time_hours])]);

        return redirect()->route('booking.details', ['serviceId' => $service->id, ...$result['query']]);
    }
}
