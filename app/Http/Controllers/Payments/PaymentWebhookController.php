<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    /**
     * Receive a signed gateway event. Replays are ignored by event id.
     */
    public function __invoke(Request $request, string $gateway, PaymentGateway $driver, PaymentService $payments): JsonResponse
    {
        abort_unless($gateway === $driver->name(), 404);

        $event = $payments->handleEvent(
            (string) $request->input('event_id'),
            (string) $request->input('type'),
            (array) $request->input('payload', []),
            $driver->verifySignature($request),
        );

        return response()->json(['received' => true, 'outcome' => $event->outcome], $event->signature_valid ? 200 : 400);
    }
}
