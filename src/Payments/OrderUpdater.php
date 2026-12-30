<?php

namespace Turmite\Bagisto\Payments;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Turmite\Bagisto\Models\TurmiteEvent;
use Turmite\Bagisto\Models\TurmiteInvoice;
use Turmite\Bagisto\TurmiteMethod;
use Turmite\Payment;
use Webkul\Core\Models\Channel;
use Webkul\Sales\Exceptions\InsufficientInventoryException;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderCommentRepository;
use Webkul\Sales\Repositories\OrderItemRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\OrderTransactionRepository;
use Webkul\Sales\Repositories\RefundRepository;

/**
 * Applies a payment update to an order.
 */
final class OrderUpdater
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderItemRepository $items,
        private readonly OrderCommentRepository $comments,
        private readonly OrderTransactionRepository $transactions,
        private readonly InvoiceRepository $invoices,
        private readonly RefundRepository $refunds,
    ) {}

    /**
     * @return bool false when this channel has no such order
     */
    public function apply(Payment $payment): bool
    {
        if (preg_match('/^\d{1,10}$/D', (string) $payment->orderId) !== 1) {
            return false;
        }

        /** @var Channel $channel */
        $channel = core()->getCurrentChannel();

        // The event and the change of the order are saved together, so a repeated IPN never does half of the work.
        return DB::transaction(function () use ($payment, $channel): bool {
            $order = Order::whereKey((int) $payment->orderId)->where('channel_id', $channel->id)->lockForUpdate()->first();
            $invoice = $order === null ? null : TurmiteInvoice::where('order_id', $order->id)->first();
            if ($order === null || $invoice === null) {
                return false;
            }
            $this->applyLocked($payment, $order, $invoice);

            return true;
        });
    }

    private function applyLocked(Payment $payment, Order $order, TurmiteInvoice $invoice): void
    {
        $events = TurmiteEvent::where('order_id', $order->id)->get();
        if ($events->contains(fn (TurmiteEvent $event): bool => $event->payment_id === $payment->paymentId
            && $event->status === $payment->paymentStatus && $event->actually_paid === $payment->actuallyPaid)
        ) {
            return;
        }

        $decision = Decision::make(
            $payment,
            $invoice->turmite_id,
            $invoice->amount,
            $order->order_currency_code,
            OrderState::of($order),
            $this->transactions->findOneWhere(['order_id' => $order->id, 'transaction_id' => $payment->paymentId]) !== null,
            $events->groupBy('payment_id')->map(fn ($group): int => (int) $group->max('payment_updated_at'))->all(),
        );
        TurmiteEvent::create([
            'order_id' => $order->id,
            'payment_id' => $payment->paymentId,
            'status' => $payment->paymentStatus,
            'actually_paid' => $payment->actuallyPaid,
            'pay_amount' => $payment->payAmount,
            'pay_currency' => $payment->payCurrency,
            'network' => $payment->network,
            'payin_hash' => (string) $payment->payinHash,
            'payment_updated_at' => (int) $payment->updatedAt->format('Uv'),
        ]);

        $comment = match ($decision->action) {
            Action::None => $decision->comment,
            Action::Pay => $this->pay($order, $payment) ? $decision->comment : 'stock',
            Action::Cancel => $this->cancel($order, $decision->comment),
            Action::Refund => $this->refund($order, $decision->comment),
        };
        if ($comment !== '') {
            $this->comments->create([
                'order_id' => $order->id,
                'comment' => trans('turmite::comments.'.$comment, [
                    'id' => $payment->paymentId,
                    'status' => $payment->paymentStatus,
                    'paid' => $payment->actuallyPaid,
                    'due' => $payment->payAmount,
                    'currency' => strtoupper($payment->payCurrency),
                    'network' => $payment->network,
                    'fields' => implode(', ', $decision->mismatch),
                ]),
                'customer_notified' => 0,
            ]);
        }
    }

    /**
     * Makes the paid invoice of the order. Bagisto then sets the order to processing, or to completed when nothing ships.
     *
     * @return bool false when the order was canceled and its products are sold out
     */
    private function pay(Order $order, Payment $payment): bool
    {
        if ($order->status === Order::STATUS_CANCELED && ! $this->reopen($order)) {
            return false;
        }

        $quantities = $this->itemsOf($order)->mapWithKeys(fn (OrderItem $item): array => [$item->id => $item->qty_to_invoice])->all();
        if (array_sum($quantities) <= 0) {
            throw new RuntimeException('Order '.$order->id.' has nothing to invoice.');
        }
        $invoice = $this->invoices->create(['order_id' => $order->id, 'invoice' => ['items' => $quantities]]);
        $this->transactions->create([
            'transaction_id' => $payment->paymentId,
            'status' => 'paid',
            'type' => TurmiteMethod::CODE,
            'payment_method' => TurmiteMethod::CODE,
            'order_id' => $order->id,
            'invoice_id' => $invoice->id,
            'amount' => $invoice->grand_total,
            'data' => json_encode([
                'turmite_invoice_id' => $payment->invoiceId,
                'actually_paid' => $payment->actuallyPaid,
                'pay_currency' => $payment->payCurrency,
                'network' => $payment->network,
                'payin_hash' => $payment->payinHash,
            ], JSON_THROW_ON_ERROR),
        ]);

        return true;
    }

    /**
     * Takes the products of a canceled order from the stock again, because its payment arrived late.
     */
    private function reopen(Order $order): bool
    {
        try {
            DB::transaction(function () use ($order): void {
                $order->all_items()->update(['qty_canceled' => 0]);
                $this->orders->updateOrderStatus($order, Order::STATUS_PENDING_PAYMENT);
                $order->load('items', 'all_items');
                foreach ($this->itemsOf($order) as $item) {
                    $this->items->manageInventory($item);
                }
            });
        } catch (InsufficientInventoryException) {
            $order->refresh();

            return false;
        }

        return true;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    private function itemsOf(Order $order): Collection
    {
        /** @var Collection<int, OrderItem> $items */
        $items = $order->items;

        return $items;
    }

    private function cancel(Order $order, string $comment): string
    {
        $this->orders->cancel($order, true);

        return $comment;
    }

    /**
     * Refunds all items and the shipping. The merchant can already have refunded a part of the order in Bagisto.
     */
    private function refund(Order $order, string $comment): string
    {
        $rest = round($order->baseRefundableAmount(), 4);
        if ($rest <= 0) {
            return $comment;
        }
        $refund = [
            'items' => $this->itemsOf($order)->filter(fn (OrderItem $item): bool => $item->qty_to_refund > 0)
                ->mapWithKeys(fn (OrderItem $item): array => [$item->id => $item->qty_to_refund])->all(),
            'shipping' => $order->baseRefundableShippingAmount(),
            'adjustment_refund' => 0,
            'adjustment_fee' => 0,
        ];
        $total = $this->refunds->getOrderItemsRefundSummary($refund, $order->id)['grand_total']['price'];
        $refund['adjustment_refund'] = max(0, round($rest - $total, 4));
        $refund['adjustment_fee'] = max(0, round($total - $rest, 4));
        $this->refunds->create(['order_id' => $order->id, 'refund' => $refund]);

        return $comment;
    }
}
