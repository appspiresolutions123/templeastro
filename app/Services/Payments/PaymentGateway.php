<?php

namespace App\Services\Payments;

use App\Models\PaymentAttempt;
use App\Models\Refund;
use Illuminate\Http\Request;

/**
 * Hosted payment gateway boundary (REQ PAY03). The browser never collects
 * card data; status only changes from signed server events or reconciliation.
 */
interface PaymentGateway
{
    /**
     * Gateway identifier stored on attempts.
     */
    public function name(): string;

    /**
     * Create a gateway order and return the hosted checkout URL.
     */
    public function createOrder(PaymentAttempt $attempt): string;

    /**
     * Verify a webhook signature.
     */
    public function verifySignature(Request $request): bool;

    /**
     * Query the gateway for an order's current status: captured|failed|pending.
     *
     * @return array{status: string, payment_id: string|null, method: string|null}
     */
    public function fetchStatus(PaymentAttempt $attempt): array;

    /**
     * Submit an idempotent refund. Returns the gateway refund id.
     */
    public function refund(Refund $refund): string;
}
