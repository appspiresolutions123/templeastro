<?php

namespace App\Http\Controllers\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Services\Concerns\PresentsCatalog;
use App\Http\Requests\Booking\AcceptOfferRequest;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bookings\QuoteService;
use App\Services\Calendar\CalendarExporter;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Shared checkout and payment return (B S01–S02, F04, AC 03–06).
 *
 * The browser never collects card data and the return URL never confirms:
 * status only changes from signed gateway events or server reconciliation.
 */
class CheckoutController extends Controller
{
    use PresentsCatalog;

    /**
     * Itemised offer review with policy acceptance.
     */
    public function show(Request $request, string $locale, string $bookingId, PaymentService $payments): Response
    {
        $booking = $this->ownedBooking($request, $bookingId);
        $latest = $this->refreshLatestAttempt($booking, $payments);
        $quote = $this->payableQuote($booking);

        return Inertia::render('booking/Checkout', [
            'booking' => $this->bookingSummary($booking),
            'quote' => $quote?->toSummary(),
            'policy' => $this->policySummary($quote?->policy ?? $booking->policy),
            'payment' => $latest?->toSummary(),
            'state' => $this->checkoutState($booking, $quote, $latest),
            'paidCheckoutEnabled' => Setting::enabled('paid_checkout'),
            'localeCheckoutEnabled' => $this->localeCheckoutEnabled($locale),
            'englishCheckoutUrl' => '/en/checkout/'.$booking->id,
        ]);
    }

    /**
     * Accept the exact offer (if not yet accepted) and hand off to the hosted gateway.
     */
    public function store(AcceptOfferRequest $request, string $locale, string $bookingId, QuoteService $quotes, PaymentService $payments): SymfonyResponse
    {
        /** @var User $user */
        $user = $request->user();
        $booking = $this->ownedBooking($request, $bookingId);

        if (! Setting::enabled('paid_checkout')) {
            throw DomainRuleException::because('CHECKOUT_DISABLED', __('Online payment is paused right now. You have not been charged — we will notify you when you can pay.'));
        }

        if (! $this->localeCheckoutEnabled($locale)) {
            throw DomainRuleException::because('CHECKOUT_DISABLED', __('Checkout in this language is not available yet. Please continue in English.'));
        }

        $quoteId = (int) $request->validated('quote_id');

        if ($booking->status === BookingStatus::OfferIssued) {
            $quote = $booking->openQuote();

            if ($quote === null || $quote->id !== $quoteId) {
                throw DomainRuleException::because('OFFER_EXPIRED', __('This offer changed while you were reviewing it. Please review the latest offer.'));
            }

            $booking = $quotes->accept($booking, $quote, $user);
            Consent::record($user, 'offer_acceptance', $quote->policy_version_id ?? $booking->policy_version_id, $booking);
        } elseif ((int) $booking->accepted_quote_id !== $quoteId) {
            throw DomainRuleException::because('OFFER_EXPIRED', __('This offer changed while you were reviewing it. Please review the latest offer.'));
        }

        $gatewayUrl = $payments->startCheckout($booking->fresh(), $user);

        return Inertia::location($gatewayUrl);
    }

    /**
     * Payment return: reconcile from the server and show pending, success or failure.
     */
    public function return(Request $request, string $locale, string $bookingId, PaymentService $payments): Response
    {
        $booking = $this->ownedBooking($request, $bookingId);
        $attempt = $this->refreshLatestAttempt($booking, $payments);

        $state = match (true) {
            $booking->status === BookingStatus::PaidNeedsResolution => 'needs_resolution',
            $attempt === null => 'none',
            $attempt->status === PaymentStatus::Captured => 'success',
            in_array($attempt->status, [PaymentStatus::Created, PaymentStatus::Pending], true) => 'pending',
            default => 'failed',
        };

        $acceptedQuote = $booking->acceptedQuote;

        return Inertia::render('booking/CheckoutReturn', [
            'booking' => $this->bookingSummary($booking),
            'payment' => $attempt?->toSummary(),
            'state' => $state,
            'checkedAt' => now()->toIso8601String(),
            'canRetry' => $state === 'failed'
                && $booking->status === BookingStatus::AwaitingPayment
                && $acceptedQuote !== null
                && $acceptedQuote->expires_at->isFuture()
                && Setting::enabled('paid_checkout'),
        ]);
    }

    /**
     * The signed-in user's booking, or 404 without revealing whether it exists (AC 01).
     */
    private function ownedBooking(Request $request, string $bookingId): Booking
    {
        return Booking::query()
            ->with(['service', 'policy', 'acceptedQuote.provider.city', 'acceptedQuote.policy'])
            ->where('user_id', $request->user()->id)
            ->findOrFail($bookingId);
    }

    /**
     * Reconcile the latest open attempt so the page reflects server truth.
     */
    private function refreshLatestAttempt(Booking $booking, PaymentService $payments): ?PaymentAttempt
    {
        $attempt = $booking->payments()->reorder()->orderByDesc('created_at')->orderByDesc('id')->first();

        if ($attempt !== null && ! $attempt->status->isFinal()) {
            $attempt = $payments->reconcile($attempt);
            $booking->refresh();
        }

        return $attempt;
    }

    /**
     * The offer shown on checkout: an open offer awaiting acceptance, else the accepted one.
     */
    private function payableQuote(Booking $booking): ?Quote
    {
        $quote = $booking->status === BookingStatus::OfferIssued
            ? ($booking->openQuote() ?? $booking->quotes()->where('status', QuoteStatus::Expired)->first())
            : $booking->acceptedQuote;

        return $quote?->loadMissing(['provider.city', 'policy']);
    }

    /**
     * Which checkout state to present.
     */
    private function checkoutState(Booking $booking, ?Quote $quote, ?PaymentAttempt $latest): string
    {
        return match (true) {
            $booking->status === BookingStatus::PaidNeedsResolution => 'needs_resolution',
            $booking->capturedPayment() !== null => 'paid',
            $latest !== null && in_array($latest->status, [PaymentStatus::Created, PaymentStatus::Pending], true) && $latest->expires_at?->isFuture() => 'pending',
            $quote === null || ! in_array($booking->status, [BookingStatus::OfferIssued, BookingStatus::AwaitingPayment], true) => 'not_due',
            $quote->expires_at->isPast() || $quote->status === QuoteStatus::Expired => 'expired',
            $booking->status === BookingStatus::OfferIssued => 'offer',
            default => 'awaiting_payment',
        };
    }

    /**
     * Whether checkout is allowed in the current locale (Telugu needs reviewed consent text).
     */
    private function localeCheckoutEnabled(string $locale): bool
    {
        return $locale === 'en' || Setting::enabled($locale === 'te' ? 'telugu_checkout' : $locale.'_checkout');
    }

    /**
     * Safe booking projection for checkout screens.
     *
     * @return array<string, mixed>
     */
    private function bookingSummary(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'status_label' => __($booking->status->label()),
            'tone' => $booking->status->tone(),
            'mode' => $booking->mode,
            'timezone' => $booking->timezone ?: 'Asia/Kolkata',
            'scheduled_start' => $booking->scheduled_start?->toIso8601String(),
            'service' => [
                'id' => $booking->service->id,
                'title' => $booking->service->translated('title'),
                'domain' => $booking->service->domain->value,
                'pricing_type' => $booking->service->pricing_type->value,
            ],
            'account_url' => route('account.bookings.show', ['booking' => $booking->id]),
            'receipt_url' => $booking->capturedPayment() !== null ? route('account.bookings.receipt', ['booking' => $booking->id]) : null,
            'calendar_url' => app(CalendarExporter::class)->canExport($booking) ? route('account.bookings.calendar', ['booking' => $booking->id]) : null,
        ];
    }
}
