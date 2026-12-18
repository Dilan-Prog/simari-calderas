<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use LogsActivity;

    protected static function logEntityType(): string
    {
        return 'warehouse';
    }

    // Sin updated_at en la tabla (ver migración original de warehouses).
    public $timestamps = false;
    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    protected $fillable = ['name', 'location', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** Clave consecutiva del almacén (01, 02 … N), tomada de su id. */
    public function getCodeAttribute(): string
    {
        return str_pad((string) $this->id, 2, "0", STR_PAD_LEFT);
    }

    /** Nombre con clave, como se muestra en Inventario: «01 · Almacén Principal». */
    public function getLabelAttribute(): string
    {
        return $this->code . " · " . $this->name;
    }

    public function movements()
    {
        return $this->hasMany(InventoryMovement::class, 'warehouse_id');
    }

    public function stockBalances()
    {
        return $this->hasMany(WarehouseProductStock::class, 'warehouse_id');
    }
}
