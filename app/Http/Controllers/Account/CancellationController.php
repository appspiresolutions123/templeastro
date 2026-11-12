<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Account\Concerns\FindsOwnedRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\CancelBookingRequest;
use App\Models\Booking;
use App\Services\Account\BookingPresenter;
use App\Services\Bookings\CancellationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S10: policy-based estimate and explicit final confirmation (F05, AC 07).
 */
class CancellationController extends Controller
{
    use FindsOwnedRecords;

    /**
     * Show the current estimate from the accepted policy snapshot.
     */
    public function create(Request $request, string $locale, Booking $booking, CancellationService $cancellations, BookingPresenter $presenter): Response
    {
        $this->ensureOwnsBooking($request->user(), $booking);

        $booking->loadMissing(['service', 'assignedProvider', 'policy']);

        return Inertia::render('account/bookings/Cancel', [
            'booking' => $presenter->listItem($booking),
            'version' => $booking->version,
            'estimate' => $cancellations->estimate($booking),
            'policy' => $booking->policy ? [
                'title' => $booking->policy->translated('title'),
                'version' => $booking->policy->version,
                'slug' => $booking->policy->slug,
                'tiers' => $booking->policy->cancellationTiers(),
            ] : null,
            'reasons' => collect(CancelBookingRequest::REASONS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => __($label)])->values(),
        ]);
    }

    /**
     * Cancel or withdraw after revalidating the estimate the devotee saw.
     */
    public function store(CancelBookingRequest $request, string $locale, Booking $booking, CancellationService $cancellations): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwnsBooking($user, $booking);

        $estimate = $cancellations->estimate($booking);

        if (! $estimate['eligible']) {
            throw DomainRuleException::because('NOT_CANCELLABLE', $estimate['reason']);
        }

        if ($estimate['mode'] !== $request->validated('expected_mode') || $estimate['refund_minor'] !== (int) $request->validated('expected_refund_minor')) {
            throw DomainRuleException::because('ESTIMATE_CHANGED', __('The refund estimate changed since you opened this page. Review the updated amount before confirming.'));
        }

        $cancellations->cancelByUser($booking, $user, $request->reasonText(), (int) $request->validated('version'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $estimate['mode'] === 'withdraw'
                ? __('Your request was withdrawn. You have not been charged.')
                : __('Your booking was cancelled. Refund status is shown below.'),
        ]);

        return redirect()->route('account.bookings.show', $booking);
    }
}
