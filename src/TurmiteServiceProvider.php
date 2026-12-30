<?php

namespace Turmite\Bagisto;

use Closure;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Turmite\Bagisto\Payments\OrderPayments;
use Webkul\Sales\Models\Order;
use Webkul\Theme\ViewRenderEventManager;

class TurmiteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/payment-methods.php', 'payment_methods');
        $this->mergeConfigFrom(__DIR__.'/config/system.php', 'core');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/resources/lang', 'turmite');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'turmite');

        $this->addToPage('bagisto.admin.sales.order.payment-method.after', 'turmite::admin.order', self::orderOfEvent(...));
        $this->addToPage('bagisto.shop.customers.account.orders.view.payment_method_details.after', 'turmite::shop.order', self::orderOfEvent(...));
        // The hooks inside the success page escape HTML, so this uses a hook of the layout.
        $this->addToPage('bagisto.shop.layout.content.before', 'turmite::shop.success', self::orderOfSuccessPage(...));
    }

    /**
     * Shows a view on a page of Bagisto when the page is about an order that has a Turmite invoice.
     *
     * @param  Closure(ViewRenderEventManager): ?Order  $findOrder
     */
    private function addToPage(string $event, string $view, Closure $findOrder): void
    {
        Event::listen($event, static function (ViewRenderEventManager $manager) use ($view, $findOrder): void {
            $order = $findOrder($manager);
            $payments = $order === null ? null : OrderPayments::of($order);
            if ($payments !== null) {
                $manager->addTemplate($view, ['payments' => $payments]);
            }
        });
    }

    private static function orderOfEvent(ViewRenderEventManager $manager): ?Order
    {
        $order = $manager->getParam('order');

        return $order instanceof Order ? $order : null;
    }

    private static function orderOfSuccessPage(): ?Order
    {
        return request()->routeIs('shop.checkout.onepage.success') ? Order::find(session('order_id')) : null;
    }
}
