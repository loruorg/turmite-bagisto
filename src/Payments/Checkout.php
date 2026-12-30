<?php

namespace Turmite\Bagisto\Payments;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Turmite\Bagisto\Models\TurmiteInvoice;
use Turmite\Bagisto\TurmiteMethod;
use Turmite\TurmiteException;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\Cart as CartModel;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Sales\Exceptions\InsufficientInventoryException;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderCommentRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;

/**
 * Places the order of a cart with its Turmite invoice, and gives the cart back when the customer does not pay.
 */
final class Checkout
{
    public function __construct(
        private readonly TurmiteMethod $method,
        private readonly OrderRepository $orders,
        private readonly OrderCommentRepository $comments,
        private readonly CartRepository $carts,
    ) {}

    /**
     * The caller holds the lock of the cart.
     *
     * @throws CheckoutException
     */
    public function placeOrder(CartModel $cart): TurmiteInvoice
    {
        $placed = Order::where('cart_id', $cart->id)->where('status', Order::STATUS_PENDING_PAYMENT)->latest('id')->first();
        if ($placed !== null && ($invoice = TurmiteInvoice::where('order_id', $placed->id)->first()) !== null) {
            return $invoice;
        }

        Cart::collectTotals();

        try {
            /** @var Order $order */
            $order = $this->orders->create((new OrderResource(Cart::getCart()))->jsonSerialize());
        } catch (InsufficientInventoryException) {
            throw new CheckoutException('turmite::checkout.stock');
        } catch (CouponUsageLimitExceededException) {
            Cart::removeCouponCode();

            throw new CheckoutException('turmite::checkout.coupon');
        }
        $order = $this->orders->update(['status' => Order::STATUS_PENDING_PAYMENT], $order->id);

        $invoice = $this->createInvoice($order);
        Cart::deActivateCart();

        return $invoice;
    }

    public function findInvoice(int $orderId, string $key): ?TurmiteInvoice
    {
        $invoice = TurmiteInvoice::where('order_id', $orderId)->first();

        return $invoice !== null && hash_equals($invoice->key, $key) ? $invoice : null;
    }

    /**
     * The payment page of an order that still waits for the payment.
     */
    public function paymentPage(int $orderId): ?string
    {
        $order = Order::find($orderId);

        return $order instanceof Order && OrderState::of($order) === OrderState::Open ? OrderPayments::of($order)?->invoice->url : null;
    }

    /**
     * @return bool false when the order is paid or has money on the way
     */
    public function cancel(TurmiteInvoice $invoice): bool
    {
        $canceled = DB::transaction(function () use ($invoice): ?Order {
            $order = Order::whereKey($invoice->order_id)->lockForUpdate()->firstOrFail();
            $payments = OrderPayments::of($order);
            if ($payments === null || $payments->hasFunds() || in_array($payments->state, [OrderState::Paid, OrderState::Closed], true)) {
                return null;
            }
            if ($payments->state === OrderState::Open) {
                $this->orders->cancel($order, true);
                $this->comment($order, trans('turmite::comments.returned'));
            }

            return $order;
        });
        if ($canceled === null) {
            return false;
        }
        $this->restoreCart($canceled);

        return true;
    }

    /**
     * @throws CheckoutException
     */
    private function createInvoice(Order $order): TurmiteInvoice
    {
        $key = Str::random(40);
        $decimals = (int) (core()->getAllCurrencies()->firstWhere('code', $order->order_currency_code)->decimal ?? 2);
        $amount = number_format((float) $order->grand_total, $decimals, '.', '');

        try {
            $created = $this->method->client()->createInvoice(
                priceAmount: $amount,
                priceCurrency: strtolower($order->order_currency_code),
                orderId: (string) $order->id,
                orderDescription: trans('turmite::checkout.order', ['number' => $order->increment_id]),
                ipnCallbackUrl: route('turmite.ipn'),
                successUrl: route('turmite.success', ['order' => $order->id, 'key' => $key]),
                cancelUrl: route('turmite.cancel', ['order' => $order->id, 'key' => $key]),
            );
        } catch (TurmiteException|InvalidArgumentException $e) {
            $reason = $e instanceof TurmiteException ? sprintf('%s (HTTP %d %s)', $e->getMessage(), $e->status, $e->errorCode) : $e->getMessage();
            Log::error(sprintf('Turmite made no invoice for order %s: %s', $order->increment_id, $reason));
            $this->orders->cancel($order, true);
            $this->comment($order, trans('turmite::comments.no-invoice', ['reason' => $reason]));

            throw new CheckoutException('turmite::checkout.failed');
        }

        return TurmiteInvoice::create([
            'order_id' => $order->id,
            'turmite_id' => $created->id,
            'key' => $key,
            'amount' => $amount,
            'url' => $created->invoiceUrl,
        ]);
    }

    /**
     * A new cart of the customer has priority, and Bagisto makes a new "buy now" cart for each click.
     */
    private function restoreCart(Order $order): void
    {
        $cart = $this->carts->find($order->cart_id);
        if (! $cart instanceof CartModel || $cart->is_buy_now || Cart::getCart() !== null) {
            return;
        }
        $cart = $this->carts->update(['is_active' => true], $cart->id);
        Cart::setCart($cart);
        Cart::collectTotals();
    }

    private function comment(Order $order, string $text): void
    {
        $this->comments->create(['order_id' => $order->id, 'comment' => $text, 'customer_notified' => 0]);
    }
}
