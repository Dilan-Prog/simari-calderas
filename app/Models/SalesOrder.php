<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrder extends Model
{
    use LogsActivity;

    protected static function logEntityType(): string
    {
        return 'sales_order';
    }

    protected $fillable = [
        'order_number', 'quote_id', 'project_id', 'customer_id', 'created_by_user_id',
        'status', 'notes',
        // Pedidos v2 (migración 2026_12_13_800000).
        'is_draft', 'cancel_reason', 'internal_note', 'warehouse_id', 'contact_id', 'customer_purchase_order_id',
        'delivery_date', 'currency',
        // Técnicos del servicio (migración 2026_12_13_810000): ids JSON + el primero en technician_user_id.
        'service_technician_ids', 'technician_user_id',
        // Requisiciones (migración 2026_12_14_100000): rechazo con motivo y aprobación.
        'reject_reason', 'approved_at', 'approved_by_user_id',
    ];

    protected $casts = [
        'is_draft' => 'boolean',
        'delivery_date' => 'date',
        'service_technician_ids' => 'array',
        'approved_at' => 'datetime',
    ];

    /**
     * Estados de la requisición (valor guardado → etiqueta). Mapeo compatible con los valores de antes:
     * pendiente = Revisión y en_preparacion (ya no se escribe) = Aprobada.
     */
    public const ST_REVISION = 'pendiente';
    public const ST_APPROVED = 'aprobado';
    public const ST_REJECTED = 'rechazado';
    public const ST_PURCHASE = 'en_orden_compra';
    public const ST_PARTIAL = 'parcialmente_entregado';
    public const ST_DELIVERED = 'entregado';
    public const ST_CANCELLED = 'cancelado';
    /** Valor viejo que se muestra como Aprobada. */
    public const ST_LEGACY_APPROVED = 'en_preparacion';

    public function isRevision(): bool
    {
        return $this->status === self::ST_REVISION;
    }

    public function isApproved(): bool
    {
        return in_array($this->status, [self::ST_APPROVED, self::ST_LEGACY_APPROVED], true);
    }

    /** ¿Ya tiene orden de compra (o entregas)? Entonces se puede entregar. */
    public function canDeliver(): bool
    {
        return in_array($this->status, [self::ST_PURCHASE, self::ST_PARTIAL], true);
    }

    /** Órdenes de compra creadas desde la requisición (purchase_orders.sales_order_id). */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->orderBy('id');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(CustomerContact::class, 'contact_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function customerPurchaseOrder(): BelongsTo
    {
        return $this->belongsTo(CustomerPurchaseOrder::class);
    }

    /** Entregas registradas (sales_order_deliveries) de todas las líneas del pedido. */
    public function deliveries(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(SalesOrderDelivery::class, SalesOrderItem::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class)->orderBy('sort_order');
    }

    // Folio de la requisición: REQ-YYYY-XXXX (mismo patrón que PurchaseOrder::generatePoNumber()). Los registros
    // de antes conservan su PED-…; el consecutivo del año sigue después del último folio (PED o REQ).
    public static function generateOrderNumber(): string
    {
        $year = date('Y');
        $last = static::whereYear('created_at', $year)->pluck('order_number')
            ->map(fn ($n) => intval(substr((string) $n, -4)))->max();
        $seq  = $last ? ($last + 1) : 1;

        return 'REQ-' . $year . '-' . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    /** Etiqueta general (portal, API, historial). Requisiciones v2 usa las suyas: OrderPresenter::STATUS. */
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'pendiente'               => 'Pendiente',
            'en_preparacion'          => 'En preparación',
            'aprobado'                => 'Aprobado',
            'rechazado'               => 'Rechazado',
            'en_orden_compra'         => 'En orden de compra',
            'parcialmente_entregado'  => 'Parcialmente entregado',
            'entregado'               => 'Entregado',
            'cancelado'               => 'Cancelado',
            default                   => $status,
        };
    }

    /**
     * Recalcula el status a partir del progreso de entrega de sus líneas.
     * No toca 'cancelado' — ese estado solo se cambia manualmente.
     */
    public function recalculateStatus(): void
    {
        if (in_array($this->status, ['cancelado', 'rechazado'], true)) {
            return;
        }

        // Consulta fresca (no la relación cacheada): recalculateStatus() puede
        // llamarse más de una vez sobre la misma instancia tras actualizar
        // líneas por separado, y una colección cacheada quedaría obsoleta.
        $items = $this->items()->get();
        $allComplete = $items->isNotEmpty() && $items->every(fn ($i) => $i->quantity_delivered >= $i->quantity_ordered);
        $anyDelivered = $items->contains(fn ($i) => $i->quantity_delivered > 0);

        $this->status = $allComplete ? 'entregado' : ($anyDelivered ? 'parcialmente_entregado' : $this->status);
        $this->save();
    }
}
