<?php

namespace Turmite\Bagisto\Tests;

use LogicException;
use Turmite\Payment;
use Turmite\Webhook;

/**
 * Makes signed payment updates.
 */
final class Ipn
{
    public const SECRET = 'test-secret';

    /**
     * @param  array<string, mixed>  $change
     */
    public static function body(string $status, array $change = []): string
    {
        return json_encode($change + [
            'payment_id' => 200,
            'purchase_id' => '1',
            'invoice_id' => 7,
            'payment_status' => $status,
            'pay_address' => 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh',
            'price_amount' => 49.9,
            'price_currency' => 'eur',
            'pay_amount' => 0.001,
            'actually_paid' => 0.001,
            'pay_currency' => 'btc',
            'order_id' => '42',
            'order_description' => 'Order #42',
            'outcome_amount' => null,
            'outcome_currency' => 'btc',
            'network' => 'btc',
            'network_precision' => 8,
            'smart_contract' => null,
            'payin_hash' => null,
            'payout_hash' => null,
            'payment_url' => 'https://pay.example.com/pay/x',
            'created_at' => '2026-10-23T12:00:00.000Z',
            'updated_at' => '2026-10-23T12:00:05.000Z',
            'expiration_estimate_date' => '2026-10-23T13:00:00.000Z',
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    public static function payment(string $status, array $change = []): Payment
    {
        $body = self::body($status, $change);
        $time = (string) time();
        $headers = ['x-turmite-timestamp' => $time, 'x-turmite-signature' => 'v1='.hash_hmac('sha256', $time.'.'.$body, self::SECRET)];

        return Webhook::verify($body, $headers, self::SECRET)->payment ?? throw new LogicException('The test IPN has no payment.');
    }
}
