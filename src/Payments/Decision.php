<?php

namespace Turmite\Bagisto\Payments;

use Turmite\Payment;
use Turmite\PaymentStatus;

/**
 * Decides what an IPN changes. It has no side effects.
 */
final class Decision
{
    /**
     * @param  string  $comment  for the merchant, on the order: a key of the language file comments.php, or empty
     * @param  string[]  $mismatch  fields of the IPN that do not agree with the order
     */
    private function __construct(
        public readonly Action $action,
        public readonly string $comment = '',
        public readonly array $mismatch = [],
    ) {}

    /**
     * @param  string  $invoiceId  Turmite invoice of the order
     * @param  string  $amount  price of the Turmite invoice as a decimal string
     * @param  string  $currency  currency code of the order
     * @param  bool  $paidByThis  this payment paid the order
     * @param  array<string|int, int>  $seen  latest update time of each payment of the order, by payment ID
     */
    public static function make(
        Payment $payment,
        string $invoiceId,
        string $amount,
        string $currency,
        OrderState $order,
        bool $paidByThis,
        array $seen,
    ): self {
        $mismatch = array_keys(array_filter([
            'invoice_id' => $payment->invoiceId !== $invoiceId,
            'price_currency' => strtolower($payment->priceCurrency) !== strtolower($currency),
            'price_amount' => (float) $payment->priceAmount !== (float) $amount,
        ]));
        if ($mismatch) {
            return new self(Action::None, 'mismatch', $mismatch);
        }

        // Turmite repeats a failed IPN for two days, so an old status can arrive after a newer one.
        if ((int) $payment->updatedAt->format('Uv') < ($seen[$payment->paymentId] ?? 0)) {
            return new self(Action::None);
        }

        if ($payment->isPaid()) {
            return match (true) {
                $paidByThis => new self(Action::None, 'more'),
                $order === OrderState::Paid => new self(Action::None, 'double'),
                $order === OrderState::Closed => new self(Action::None, 'closed'),
                default => new self(Action::Pay, 'paid'),
            };
        }
        if ($payment->paymentStatus === PaymentStatus::REFUNDED && $paidByThis) {
            return new self(Action::Refund, 'refunded');
        }
        if ($order !== OrderState::Open) {
            return new self(Action::None);
        }

        // The customer can change the coin, which makes a new payment. The old one then expires.
        foreach (array_keys($seen) as $id) {
            if (self::compareIds((string) $id, $payment->paymentId) > 0) {
                return new self(Action::None);
            }
        }

        return match ($payment->paymentStatus) {
            PaymentStatus::PARTIALLY_PAID => new self(Action::None, 'partial'),
            PaymentStatus::EXPIRED, PaymentStatus::FAILED => new self(Action::Cancel, 'expired'),
            PaymentStatus::REFUNDED => new self(Action::Cancel, 'refunded'),
            default => new self(Action::None),
        };
    }

    /**
     * Compares two decimal IDs that can be larger than an integer.
     */
    private static function compareIds(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }
}
