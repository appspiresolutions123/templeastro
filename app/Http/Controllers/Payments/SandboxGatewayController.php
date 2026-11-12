<?php

namespace App\Http\Controllers\Payments;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentAttempt;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SandboxGateway;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Hosted checkout simulator standing in for the licensed gateway. No card or
 * UPI data is collected; the outcome is delivered as a signed webhook event.
 */
class SandboxGatewayController extends Controller
{
    /**
     * Show the hosted payment page.
     */
    public function show(string $order): Response
    {
        $attempt = PaymentAttempt::with('booking.service')->where('gateway_order_id', $order)->firstOrFail();

        return Inertia::render('sandbox/Gateway', [
            'order' => $order,
            'amount' => Money::format($attempt->amount_minor, $attempt->currency),
            'reference' => $attempt->booking->reference,
            'service' => $attempt->booking->service->title,
            'status' => $attempt->status->value,
            'locale' => $attempt->booking->user->preferred_locale ?: 'en',
            'returnUrl' => $this->returnUrl($attempt),
        ]);
    }

    /**
     * Complete the simulated payment with the chosen outcome.
     */
    public function complete(Request $request, string $order, PaymentService $payments, SandboxGateway $gateway): RedirectResponse
    {
        $validated = $request->validate([
            'outcome' => ['required', 'in:success,failure,pending'],
            'method' => ['nullable', 'in:upi,card,netbanking'],
        ]);

        $attempt = PaymentAttempt::where('gateway_order_id', $order)->firstOrFail();

        if ($attempt->status === PaymentStatus::Pending && $validated['outcome'] !== 'pending') {
            $type = $validated['outcome'] === 'success' ? 'payment.captured' : 'payment.failed';
            $payload = [
                'order_id' => $order,
                'payment_id' => 'pay_'.Str::lower(Str::random(14)),
                'method' => $validated['method'] ?? 'upi',
                'amount' => $attempt->amount_minor,
                'reason' => $validated['outcome'] === 'failure' ? 'Declined by issuing bank (sandbox).' : null,
            ];
            $body = json_encode(['event_id' => 'evt_'.Str::lower(Str::random(16)), 'type' => $type, 'payload' => $payload]);
            $signed = Request::create('/', 'POST', server: ['HTTP_X_SANDBOX_SIGNATURE' => SandboxGateway::sign((string) $body)], content: (string) $body);
            $decoded = json_decode((string) $body, true);

            $payments->handleEvent($decoded['event_id'], $type, $payload, $gateway->verifySignature($signed));
        }

        return redirect()->away($this->returnUrl($attempt));
    }

    /**
     * Where the payer goes back to. The return carries no payment authority.
     */
    private function returnUrl(PaymentAttempt $attempt): string
    {
        $locale = $attempt->booking->user->preferred_locale ?: 'en';

        return url('/'.$locale.'/checkout/'.$attempt->booking_id.'/return');
    }
}
