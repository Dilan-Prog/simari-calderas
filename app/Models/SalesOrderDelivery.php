<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una entrega registrada contra una línea del pedido (Pedidos v2). La escribe SalesOrderService::registerDelivery;
 * el acumulado sigue en sales_order_items.quantity_delivered (las entregas anteriores a esta tabla solo viven ahí).
 */
class SalesOrderDelivery extends Model
{
    protected $fillable = [
        'sales_order_item_id', 'quantity', 'delivered_on', 'remision', 'warehouse_id', 'notes', 'user_id',
        // Folio de la entrega parcial (migración 2026_12_14_100000).
        'delivery_number',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'delivered_on' => 'date',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class, 'sales_order_item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
