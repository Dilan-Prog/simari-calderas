<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderItem extends Model
{
    protected $fillable = [
        'sales_order_id', 'product_id', 'product_name', 'product_sku',
        'unit', 'quantity_ordered', 'quantity_delivered', 'sort_order',
        // Pedidos v2 (migración 2026_12_13_800000).
        'quote_item_id', 'unit_price', 'discount_percent', 'warehouse_id', 'delivery_date',
    ];

    protected $casts = [
        'unit_price' => 'decimal:4',
        'discount_percent' => 'decimal:2',
        'delivery_date' => 'date',
    ];

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'product_id')->withTrashed(); // papelera: el documento sigue mostrando el producto
    }

    public function quoteItem(): BelongsTo
    {
        return $this->belongsTo(QuoteItem::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function deliveries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SalesOrderDelivery::class)->orderBy('delivered_on')->orderBy('id');
    }

    public function getPendingAttribute(): int
    {
        return max(0, $this->quantity_ordered - $this->quantity_delivered);
    }
}
