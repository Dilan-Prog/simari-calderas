<?php

namespace App\Models;

use App\Support\QuoteCatalogs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Garantía del catálogo de Cotizaciones v2 (F4 «Garantía»). La cotización guarda el texto (quotes.warranty),
 * no el id: renombrar o desactivar aquí no toca las cotizaciones existentes.
 */
class QuoteWarranty extends Model
{
    protected $table = 'quote_warranties';

    protected $fillable = ['name', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Activas primero, luego por orden y nombre. */
    public function scopeOrdered($query)
    {
        return $query->orderByDesc('is_active')->orderBy('sort_order')->orderBy('name');
    }

    public static function tableExists(): bool
    {
        return Schema::hasTable('quote_warranties');
    }

    /** Textos de las garantías activas (o la lista fija si la tabla aún no existe). */
    public static function activeNames(): array
    {
        if (! self::tableExists()) {
            return array_values(QuoteCatalogs::WARRANTIES);
        }

        return static::active()->orderBy('sort_order')->orderBy('name')->pluck('name')->all();
    }
}
