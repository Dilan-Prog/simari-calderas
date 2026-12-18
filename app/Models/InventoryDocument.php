<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * Documento de inventario (Logística › Gestión de materiales › Inventarios).
 * Estados: por_contar → contado → contabilizado.
 */
class InventoryDocument extends Model
{
    use LogsActivity;

    protected static function logEntityType(): string
    {
        return 'inventory_document';
    }

    public const STATUSES = [
        'por_contar' => ['Por contar', 'warn'],
        'contado' => ['Contado', 'info'],
        'contabilizado' => ['Contabilizado', 'ok'],
    ];

    public const SPECIAL_STOCK = ['K' => 'Consignación de proveedor', 'E' => 'Pedido de cliente', 'Q' => 'Stock de proyecto'];

    public const GROUPS = ['01' => 'Inventario anual', '02' => 'Inventario cíclico'];

    public const CENTERS = ['1000' => 'Planta Querétaro', '1100' => 'Equiterm Monterrey'];

    protected $fillable = [
        'number', 'doc_date', 'plan_date', 'center', 'warehouse_id', 'special_stock', 'block_posting', 'freeze_book',
        'batches', 'inv_reference', 'group_code', 'status', 'posted_at', 'created_by_user_id', 'posted_by_user_id', 'notes',
    ];

    protected $casts = [
        'doc_date' => 'date',
        'plan_date' => 'date',
        'block_posting' => 'boolean',
        'freeze_book' => 'boolean',
        'batches' => 'boolean',
        'posted_at' => 'datetime',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items()
    {
        return $this->hasMany(InventoryDocumentItem::class, 'document_id')->orderBy('position')->orderBy('id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function isPosted(): bool
    {
        return $this->status === 'contabilizado';
    }

    /** Siguiente folio INV-AAAA-NNNN del año. */
    public static function nextNumber(): string
    {
        $prefix = 'INV-' . now()->format('Y') . '-';
        $last = static::where('number', 'like', $prefix . '%')->orderByDesc('number')->value('number');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
