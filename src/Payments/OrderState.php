<?php

namespace Turmite\Bagisto\Payments;

use Webkul\Sales\Models\Order;

/**
 * What a payment can do with an order.
 */
enum OrderState
{
    case Open;
    case Paid;
    case Canceled;
    /** Refunded in full, or marked as fraud. */
    case Closed;

    public static function of(Order $order): self
    {
        return match (true) {
            $order->status === Order::STATUS_CANCELED => self::Canceled,
            in_array($order->status, [Order::STATUS_CLOSED, Order::STATUS_FRAUD], true) => self::Closed,
            ! $order->canInvoice() => self::Paid,
            default => self::Open,
        };
    }
}
