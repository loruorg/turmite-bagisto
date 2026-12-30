<?php

namespace Turmite\Bagisto\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;
use Turmite\Bagisto\Payments\OrderUpdater;
use Turmite\Bagisto\TurmiteMethod;
use Turmite\Webhook;
use Turmite\WebhookException;

/**
 * Receives the payment updates of the Turmite server.
 */
class IpnController
{
    public function __invoke(Request $request, TurmiteMethod $method, OrderUpdater $orders): JsonResponse
    {
        $secret = $method->setting('ipn_secret');
        if ($secret === '') {
            return $this->reply(401, 'no secret');
        }

        try {
            $payment = Webhook::verify($request->getContent(), $request->headers->all(), $secret)->payment;
        } catch (WebhookException $e) {
            Log::warning('Turmite: refused an IPN. '.$e->getMessage());

            return $this->reply($e->httpStatus(), $e->httpStatus() === 401 ? 'bad signature' : 'bad body');
        }
        if ($payment === null) {
            // A test event has no payment.
            return $this->reply(200);
        }

        try {
            $found = $orders->apply($payment);
        } catch (Throwable $e) {
            Log::error(sprintf('Turmite: the IPN for payment %s failed: %s', $payment->paymentId, $e->getMessage()));

            return $this->reply(500, 'internal error');
        }

        return $found ? $this->reply(200) : $this->reply(404, 'order not found');
    }

    private function reply(int $status, string $error = ''): JsonResponse
    {
        return response()->json($error === '' ? ['ok' => true] : ['ok' => false, 'error' => $error], $status);
    }
}
