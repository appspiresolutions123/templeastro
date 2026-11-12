<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Account\Concerns\FindsOwnedRecords;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Refund;
use App\Services\Account\BookingPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S11: printable payment receipt (not a tax invoice until finance confirms tax rules).
 */
class ReceiptController extends Controller
{
    use FindsOwnedRecords;

    /**
     * Show the receipt for the captured payment.
     */
    public function __invoke(Request $request, string $locale, Booking $booking, BookingPresenter $presenter): Response
    {
        $user = $request->user();
        $this->ensureOwnsBooking($user, $booking);

        $payment = $booking->capturedPayment();

        abort_if($payment === null, 404);

        $booking->loadMissing(['service', 'assignedProvider', 'policy']);
        $quote = $payment->quote ?? $booking->acceptedQuote;

        return Inertia::render('account/bookings/Receipt', [
            'merchant' => [
                'name' => 'Temple Astro (demo)',
                'email' => config('temple.support.email'),
            ],
            'customer' => ['name' => $user->name, 'email' => $user->email],
            'booking' => $presenter->listItem($booking),
            'policy' => $booking->policy ? ['title' => $booking->policy->title, 'version' => $booking->policy->version] : null,
            'quote' => $quote?->toSummary(),
            'payment' => $payment->toSummary(),
            'refunds' => $booking->refunds()->get()->map(fn (Refund $refund) => $refund->toSummary())->values(),
            'issuedAt' => now()->toIso8601String(),
        ]);
    }
}
