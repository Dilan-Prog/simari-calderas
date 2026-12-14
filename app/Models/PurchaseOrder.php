<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use HasFactory, LogsActivity;

    protected static function logEntityType(): string
    {
        return 'purchase_order';
    }

    protected $fillable = [
        'po_number', 'supplier_id', 'created_by_user_id',
        'status', 'order_date', 'expected_delivery_date',
        'internal_reference', 'notes', 'currency', 'exchange_rate',
        'subtotal', 'discount_total', 'tax_rate',
        'tax_total', 'total',
        // Requisición de origen, almacén de recepción y condiciones de pago (migración 2026_12_14_100000).
        'sales_order_id', 'warehouse_id', 'payment_terms',
    ];

    protected $casts = [
        'order_date'             => 'date',
        'expected_delivery_date' => 'date',
        'subtotal'               => 'decimal:2',
        'discount_total'         => 'decimal:2',
        'tax_rate'               => 'decimal:2',
        'exchange_rate'          => 'decimal:4',
        'tax_total'              => 'decimal:2',
        'total'                  => 'decimal:2',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function isEditable(?\App\Models\User $user = null): bool
    {
        if ($user?->isAdmin()) {
            return true;
        }
        return $this->status === 'pending';
    }

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('sort_order');
    }

    // Auto-generate PO number: PO-YYYY-XXXX
    public static function generatePoNumber(): string
    {
        $year  = date('Y');
        $last  = static::whereYear('created_at', $year)->max('po_number');
        $seq   = $last ? (intval(substr($last, -4)) + 1) : 1;
        return 'PO-' . $year . '-' . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    // Auto-generate internal reference: PO-DDMMYYYY-XXXX (sequence resets daily)
    public static function generateInternalReference(): string
    {
        $date  = now()->format('dmY');
        $last  = static::where('internal_reference', 'like', "PO-{$date}-%")->max('internal_reference');
        $seq   = $last ? (intval(substr($last, -4)) + 1) : 1;
        return 'PO-' . $date . '-' . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }
}
