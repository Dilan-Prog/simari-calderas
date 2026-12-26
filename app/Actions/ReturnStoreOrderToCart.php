<?php

namespace App\Actions;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\StoreOrder;
use Illuminate\Support\Facades\DB;

/**
 * Regresa al carrito los artículos de un pedido que nunca se pagó y lo cancela
 * sin avisar por correo: el cliente no canceló nada, sus artículos siguen en el
 * carrito. Devuelve false, sin tocar nada, si el pedido ya avanzó o tiene un
 * cobro aprobado.
 */
class ReturnStoreOrderToCart
{
    public function __invoke(StoreOrder $order, Cart $cart, string $note): bool
    {
        return DB::transaction(function () use ($order, $cart, $note) {
            // El bloqueo evita regresar dos veces los artículos con un doble clic.
            $draft = StoreOrder::whereKey($order->id)->lockForUpdate()->first();

            if ($draft?->status !== 'pendiente_pago' || $draft->payments()->where('status', 'approved')->exists()) {
                return false;
            }

            foreach ($draft->items as $item) {
                $existing = CartItem::where('cart_id', $cart->id)->where('product_id', $item->product_id)->first();

                CartItem::updateOrCreate(
                    ['cart_id' => $cart->id, 'product_id' => $item->product_id],
                    ['quantity' => ($existing->quantity ?? 0) + $item->quantity, 'unit_price_snapshot' => $item->unit_price]
                );
            }

            $cart->update(['converted_to_store_order_id' => null, 'last_activity_at' => now()]);

            $draft->skipStatusEmail = true;

            return (new AdvanceStoreOrderStatus())($draft, 'cancelado', $note);
        });
    }
}
