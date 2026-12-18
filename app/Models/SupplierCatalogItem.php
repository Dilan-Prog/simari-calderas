<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Artículo del catálogo de un proveedor: su SKU, su nombre y su costo (lupa «SKU del proveedor»). */
class SupplierCatalogItem extends Model
{
    protected $fillable = ['supplier_id', 'sku', 'name', 'cost'];

    protected $casts = ['cost' => 'decimal:2'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }
}
