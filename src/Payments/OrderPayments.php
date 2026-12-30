<?php

namespace Turmite\Bagisto\Payments;

use Illuminate\Database\Eloquent\Collection;
use Turmite\Bagisto\Models\TurmiteEvent;
use Turmite\Bagisto\Models\TurmiteInvoice;
use Webkul\Sales\Models\Order;

/**
 * The Turmite invoice of an order and its payment updates, for the pages about the order.
 */
final class OrderPayments
{
    /**
     * @param  Collection<int, TurmiteEvent>  $events  newest first
     */
    private function __construct(
        public readonly TurmiteInvoice $invoice,
        public readonly Collection $events,
        public readonly OrderState $state,
    ) {}

    public static function of(Order $order): ?self
    {
        $invoice = TurmiteInvoice::where('order_id', $order->id)->first();

        return $invoice === null ? null : new self(
            $invoice,
            TurmiteEvent::where('order_id', $order->id)->latest('id')->get(),
            OrderState::of($order),
        );
    }

    /**
     * True when money arrived that is not confirmed yet, or that is less than the price. IPNs can arrive in the wrong order, so the
     * update time decides which status of a payment is the last one.
     */
    public function hasFunds(): bool
    {
        return $this->events->sortBy('payment_updated_at')->keyBy('payment_id')->contains(
            fn (TurmiteEvent $event): bool => in_array($event->status, ['confirming', 'confirmed', 'partially_paid'], true)
        );
    }
}
