<?php

namespace Turmite\Bagisto\Http;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Turmite\Bagisto\Payments\Checkout;
use Turmite\Bagisto\Payments\CheckoutException;
use Turmite\Bagisto\TurmiteMethod;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\Cart as CartModel;

/**
 * The way of the customer to the Turmite invoice and back.
 */
class CheckoutController extends Controller
{
    private const SESSION_ORDER = 'turmite_order';

    public function __construct(private readonly Checkout $checkout, private readonly TurmiteMethod $method) {}

    public function redirect(Request $request): RedirectResponse
    {
        $cart = Cart::getCart();
        if (! $cart instanceof CartModel) {
            // A double click sends two requests. The first one already placed the order.
            $url = $this->checkout->paymentPage((int) session(self::SESSION_ORDER));

            return $url === null ? redirect()->route('shop.checkout.cart.index') : redirect()->away($url);
        }
        if (Cart::requiresSignInToCheckout()) {
            return redirect()->route('shop.checkout.onepage.index', $request->only('buy_now'));
        }
        if (! $this->isReady($cart)) {
            return $this->backToCart('turmite::checkout.failed');
        }

        try {
            $invoice = Cache::lock('turmite-cart-'.$cart->id, 60)->block(30, fn () => $this->checkout->placeOrder($cart));
        } catch (CheckoutException $e) {
            return $this->backToCart($e->customerText);
        } catch (LockTimeoutException) {
            return $this->backToCart('turmite::checkout.failed');
        }
        session()->put(self::SESSION_ORDER, $invoice->order_id);

        return redirect()->away($invoice->url);
    }

    /**
     * Shows the page of the placed order. Only an IPN marks an order as paid.
     */
    public function success(int $order, string $key): RedirectResponse
    {
        if ($this->checkout->findInvoice($order, $key) === null) {
            return redirect()->route('shop.home.index');
        }
        session()->flash('order_id', $order);

        return redirect()->route('shop.checkout.onepage.success');
    }

    /**
     * The customer comes back without a payment.
     */
    public function cancel(int $order, string $key): RedirectResponse
    {
        $invoice = $this->checkout->findInvoice($order, $key);
        if ($invoice === null) {
            return redirect()->route('shop.home.index');
        }
        if (! $this->checkout->cancel($invoice)) {
            return $this->success($order, $key);
        }
        session()->flash('warning', trans('turmite::checkout.canceled'));

        return redirect()->route('shop.checkout.cart.index');
    }

    /**
     * The checkout of Bagisto makes the same checks, but this address can also be opened directly.
     */
    private function isReady(CartModel $cart): bool
    {
        return ! Cart::hasError()
            && $this->method->isAvailable()
            && $cart->payment?->getAttribute('method') === TurmiteMethod::CODE
            && $cart->billing_address !== null
            && (! $cart->haveStockableItems() || ($cart->shipping_address !== null && $cart->selected_shipping_rate !== null));
    }

    private function backToCart(string $text): RedirectResponse
    {
        session()->flash('error', trans($text));

        return redirect()->route('shop.checkout.cart.index');
    }
}
