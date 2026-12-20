<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Opción de un catálogo editable de las lupas F4 (ver App\Support\SapCatalog). Los documentos guardan el CÓDIGO
 * (quotes.cfdi_use, finance_cfdis.payment_form…), no el id: renombrar, desactivar o eliminar una opción no
 * reescribe los documentos que ya la usan.
 */
class SapCatalogOption extends Model
{
    protected $table = 'sap_catalog_options';

    protected $fillable = ['catalog', 'code', 'base', 'name', 'description', 'is_standard', 'is_active', 'sort_order'];

    protected $casts = ['is_standard' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];

    private static ?bool $tableReady = null;

    public static function tableExists(): bool
    {
        return self::$tableReady ??= Schema::hasTable('sap_catalog_options');
    }

    /** Para pruebas: olvida el resultado guardado de tableExists(). */
    public static function flushTableCache(): void
    {
        self::$tableReady = null;
    }

    public function scopeOf($query, string $catalog)
    {
        return $query->where('catalog', $catalog);
    }

    /** Activas primero, luego por orden y código. */
    public function scopeOrdered($query)
    {
        return $query->orderByDesc('is_active')->orderBy('sort_order')->orderBy('code');
    }
}
