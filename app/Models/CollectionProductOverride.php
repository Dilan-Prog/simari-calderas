<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Excepción manual de una colección automática: `include` agrega el producto
 * aunque no cumpla las reglas; `exclude` lo quita aunque las cumpla.
 */
class CollectionProductOverride extends Model
{
    public const MODES = ['include', 'exclude'];

    protected $fillable = ['collection_id', 'product_id', 'mode'];

    public function collection()
    {
        return $this->belongsTo(Collection::class);
    }

    public function product()
    {
        return $this->belongsTo(Products::class, 'product_id');
    }
}
