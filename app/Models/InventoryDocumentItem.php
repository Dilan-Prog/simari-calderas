<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Posición de un documento de inventario: lo contado contra el teórico del sistema. */
class InventoryDocumentItem extends Model
{
    protected $fillable = [
        'document_id', 'position', 'product_id', 'sku', 'description', 'lot',
        'counted_qty', 'recount_qty', 'book_qty', 'is_new_product',
    ];

    protected $casts = [
        'counted_qty' => 'integer',
        'recount_qty' => 'integer',
        'book_qty' => 'integer',
        'is_new_product' => 'boolean',
    ];

    public function document()
    {
        return $this->belongsTo(InventoryDocument::class, 'document_id');
    }

    public function product()
    {
        return $this->belongsTo(Products::class, 'product_id')->withTrashed();
    }

    /** Cantidad final: el reconteo manda sobre el conteo. */
    public function finalQty(): ?int
    {
        return $this->recount_qty ?? $this->counted_qty;
    }

    /** Diferencia contra el teórico (null si no se ha contado). */
    public function difference(): ?int
    {
        $q = $this->finalQty();

        return $q === null ? null : $q - (int) $this->book_qty;
    }
}
