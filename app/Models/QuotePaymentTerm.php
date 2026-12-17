<?php

namespace App\Models;

use App\Support\QuoteCatalogs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Forma de pago del catálogo de Cotizaciones v2 (F4 «Forma de pago»). La cotización guarda el texto
 * (quotes.payment_terms), no el id: renombrar, desactivar o eliminar aquí no toca las cotizaciones existentes.
 * advance_percent (0-100, opcional) es el anticipo que implica; al elegirla se llena «Anticipo».
 */
class QuotePaymentTerm extends Model
{
    protected $table = 'quote_payment_terms';

    protected $fillable = ['name', 'advance_percent', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer', 'advance_percent' => 'integer'];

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
        return Schema::hasTable('quote_payment_terms');
    }

    /**
     * Formas de pago activas: texto => anticipo % (o null). Si la tabla aún no existe, la lista fija.
     *
     * @return array<string,int|null>
     */
    public static function activeMap(): array
    {
        if (! self::tableExists()) {
            return QuoteCatalogs::PAYMENT_TERMS;
        }

        return static::active()->orderBy('sort_order')->orderBy('name')->get(['name', 'advance_percent'])
            ->mapWithKeys(fn ($t) => [$t->name => $t->advance_percent])->all();
    }
}
