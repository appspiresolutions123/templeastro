<?php

namespace App\Services\Payments;

use App\Exceptions\DomainRuleException;
use App\Models\PaymentAttempt;
use App\Models\PaymentEvent;
use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Local hosted-checkout simulator. It behaves like a real hosted gateway:
 * the payer completes payment on a separate page, the gateway posts a signed
 * webhook, and the return URL carries no authority. Replace with a licensed
 * provider driver (e.g. Razorpay/Cashfree) once merchant onboarding is approved.
 */
class SandboxGateway implements PaymentGateway
{
    /**
     * Gateway identifier stored on attempts.
     */
    public function name(): string
    {
        return 'sandbox';
    }

    /**
     * Create a gateway order and return the hosted checkout URL.
     */
    public function createOrder(PaymentAttempt $attempt): string
    {
        $attempt->update(['gateway_order_id' => 'order_'.Str::lower(Str::random(14))]);

        return route('sandbox-gateway.show', $attempt->gateway_order_id);
    }

    /**
     * Verify a webhook signature.
     */
    public function verifySignature(Request $request): bool
    {
        $signature = (string) $request->header('X-Sandbox-Signature');

        return hash_equals(static::sign($request->getContent()), $signature);
    }

    /**
     * Sign a payload with the sandbox secret.
     */
    public static function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, (string) config('services.payments.sandbox_secret'));
    }

    /**
     * Query the gateway for an order's current status.
     *
     * @return array{status: string, payment_id: string|null, method: string|null}
     */
    public function fetchStatus(PaymentAttempt $attempt): array
    {
        $event = PaymentEvent::query()
            ->where('payment_attempt_id', $attempt->id)
            ->where('signature_valid', true)
            ->whereIn('type', ['payment.captured', 'payment.failed'])
            ->latest('id')
            ->first();

        return [
            'status' => match ($event?->type) {
                'payment.captured' => 'captured',
                'payment.failed' => 'failed',
                default => 'pending',
            },
            'payment_id' => $event?->payload['payment_id'] ?? null,
            'method' => $event?->payload['method'] ?? null,
        ];
    }

    /**
     * Submit an idempotent refund.
     */
    public function refund(Refund $refund): string
    {
        if (Str::contains((string) $refund->reason_detail, '[simulate-failure]')) {
            throw DomainRuleException::because('REFUND_FAILED', 'Sandbox gateway declined the refund.');
        }

        return 'rfnd_'.substr(hash('sha256', $refund->idempotency_key), 0, 14);
    }
}
