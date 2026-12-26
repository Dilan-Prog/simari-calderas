<?php

namespace App\Http\Controllers\Frontend\Shop\Concerns;

use App\Models\Cart;
use App\Models\StoreOrder;
use Illuminate\Support\Facades\Auth;

/**
 * Carrito con el que trabaja la petición. «Comprar ahora» usa uno aparte para no
 * mezclarse con el normal: su id vive en la sesión y cada URL de esa compra
 * lleva ?directo=1, así dos pestañas abiertas nunca cobran el carrito de la otra.
 */
trait ResolvesShopCart
{
    protected function isDirectPurchase(): bool
    {
        return request()->boolean('directo');
    }

    /** Parámetros para que route() se quede en la misma compra. */
    protected function checkoutParams(): array
    {
        return $this->isDirectPurchase() ? ['directo' => 1] : [];
    }

    protected function currentCart(): Cart
    {
        if ($this->isDirectPurchase()) {
            // Sin compra directa en la sesión: carrito vacío sin guardar, nunca el normal.
            return $this->directCart() ?? new Cart();
        }

        return $this->mainCart();
    }

    protected function mainCart(): Cart
    {
        return Cart::firstOrCreate(
            ['session_id' => session()->getId()],
            ['customer_id' => Auth::guard('customer')->id()]
        );
    }

    protected function directCart(): ?Cart
    {
        return Cart::find(session('checkout.direct_cart_id'));
    }

    /** true si el pedido salió de la compra directa de esta sesión. */
    protected function isDirectOrder(StoreOrder $order): bool
    {
        return $this->directCart()?->converted_to_store_order_id === $order->id;
    }
}
