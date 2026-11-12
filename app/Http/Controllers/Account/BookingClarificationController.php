<?php

namespace App\Http\Controllers\Account;

use App\Enums\BookingStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Account\Concerns\FindsOwnedRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ClarificationRequest;
use App\Models\Booking;
use App\Services\Bookings\BookingWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Devotee answers an "awaiting your details" request; the booking returns to review.
 */
class BookingClarificationController extends Controller
{
    use FindsOwnedRecords;

    /**
     * Record the reply on the public timeline and move the request back to review.
     */
    public function __invoke(ClarificationRequest $request, string $locale, Booking $booking, BookingWorkflow $workflow): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwnsBooking($user, $booking);

        if ($booking->status !== BookingStatus::AwaitingClarification) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('This request is not waiting for details any more. Reload to see the latest state.'));
        }

        DB::transaction(function () use ($workflow, $booking, $user, $request): void {
            $workflow->transition($booking, BookingStatus::UnderReview, $user, __('You sent the requested details. Our team is reviewing them.'), [], (int) $request->validated('version'));
            $workflow->log($booking, null, null, $user, $request->validated('message'), 'public', 'message');
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thanks — your details were sent to our team.')]);

        return redirect()->route('account.bookings.show', $booking);
    }
}
