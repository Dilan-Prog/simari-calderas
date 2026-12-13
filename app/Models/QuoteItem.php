<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteItem extends Model
{
    protected $fillable = [
        'quote_id',
        'product_id',
        'service_page_id',
        'product_name',
        'product_sku',
        'quantity',
        'unit_price',
        'discount_percent',
        'delivery_time',
        'delivery_date',
        'warehouse_id',
        'tax_percent',
        'line_total',
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'unit_price'       => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'tax_percent'      => 'decimal:2',
        'line_total'       => 'decimal:2',
        'delivery_date'    => 'date',
    ];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Products::class, 'product_id')->withTrashed(); // papelera: el documento sigue mostrando el producto
    }

    public function servicePage(): BelongsTo
    {
        return $this->belongsTo(ServicePage::class);
    }

    public function isService(): bool
    {
        return $this->service_page_id !== null;
    }

    public function isProduct(): bool
    {
        return $this->product_id !== null;
    }

    private const MONTHS_ES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** Fecha corta en español: «06 ene 2027». */
    public static function shortDate($date): ?string
    {
        if (! $date) {
            return null;
        }
        $d = $date instanceof \DateTimeInterface ? \Carbon\Carbon::instance($date) : \Carbon\Carbon::parse($date);

        return $d->format('d') . ' ' . self::MONTHS_ES[$d->month - 1] . ' ' . $d->format('Y');
    }

    /** Lo que se imprime como entrega de la partida: la fecha (si hay) o el texto del catálogo; null si nada. */
    public function deliveryLabel(): ?string
    {
        if ($this->delivery_date) {
            return self::shortDate($this->delivery_date);
        }

        return filled($this->delivery_time) ? $this->delivery_time : null;
    }
}
