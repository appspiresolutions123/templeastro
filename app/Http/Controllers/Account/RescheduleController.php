<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Account\Concerns\FindsOwnedRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\RescheduleBookingRequest;
use App\Models\Booking;
use App\Services\Account\BookingPresenter;
use App\Services\Bookings\RescheduleService;
use App\Services\Pilgrimage\TripReschedules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S09: reschedule request and acceptance of a proposed replacement (F06, AC 08).
 */
class RescheduleController extends Controller
{
    use FindsOwnedRecords;

    /**
     * Show eligibility and the request form.
     */
    public function create(Request $request, string $locale, Booking $booking, BookingPresenter $presenter, TripReschedules $trips): Response
    {
        $this->ensureOwnsBooking($request->user(), $booking);

        $trip = $trips->tripFor($booking);

        $hoursBefore = $booking->scheduled_start ? (int) floor(now()->diffInMinutes($booking->scheduled_start, false) / 60) : null;

        return Inertia::render('account/bookings/Reschedule', [
            'booking' => $presenter->listItem($booking->loadMissing(['service', 'assignedProvider'])),
            'version' => $booking->version,
            'eligible' => $presenter->canReschedule($booking),
            'hoursBefore' => $hoursBefore,
            'windows' => RescheduleBookingRequest::WINDOWS,
            'minDate' => now('Asia/Kolkata')->addDays(2)->toDateString(),
            'maxDate' => now('Asia/Kolkata')->addDays(90)->toDateString(),
            'trip' => $trip ? [
                'current' => $trip->departure->toSummary(),
                'seats' => $trip->seats(),
                'departures' => $trips->choices($trip),
            ] : null,
        ]);
    }

    /**
     * Ask operations to move the booking. The original time stays reserved.
     */
    public function store(RescheduleBookingRequest $request, string $locale, Booking $booking, RescheduleService $reschedules, TripReschedules $trips): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwnsBooking($user, $booking);

        if ($request->isTrip()) {
            $trips->request($booking, $user, (int) $request->validated('departure_id'), $request->validated('note'), (int) $request->validated('version'));
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Reschedule requested. Your current departure stays reserved until a new one is confirmed.')]);

            return redirect()->route('account.bookings.show', $booking);
        }

        $reschedules->request(
            $booking,
            $user,
            $request->validated('preferred_date'),
            $request->validated('preferred_window'),
            $request->validated('note'),
            (int) $request->validated('version'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reschedule requested. Your current time stays reserved until a new one is confirmed.')]);

        return redirect()->route('account.bookings.show', $booking);
    }

    /**
     * Accept the proposed replacement. On failure the original appointment is kept.
     */
    public function accept(Request $request, string $locale, Booking $booking, RescheduleService $reschedules): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwnsBooking($user, $booking);

        $validated = $request->validate(['quote_id' => ['required', 'integer']]);
        $quote = $booking->quotes()->whereKey($validated['quote_id'])->firstOrFail();

        $reschedules->accept($booking, $quote, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your booking moved to the new time.')]);

        return redirect()->route('account.bookings.show', $booking);
    }
}
