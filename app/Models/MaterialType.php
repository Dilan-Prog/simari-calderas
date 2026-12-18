<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Tipo de material estilo SAP (FERT, ERSA, ROH, QUIM, HIBE, DIEN, RENT…). Los 7 estándar
 * (is_standard) solo permiten editar la descripción y no se borran; desactivar un tipo lo quita
 * de Crear, pero los productos que ya lo tienen lo conservan.
 */
class MaterialType extends Model
{
    /** Tipos que no llevan existencia (Servicio). */
    public const NO_STOCK_CODES = ['DIEN'];

    /** Tipos en los que Potencia/Alimentación serían obligatorias cuando existan plantillas de specs (por ahora solo avisan). */
    public const SPECS_REQUIRED_CODES = ['FERT', 'RENT'];

    public const DEFAULT_CODE = 'FERT';

    protected $fillable = ['code', 'name', 'description', 'is_active'];

    protected $casts = [
        'is_standard' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Products::class, 'material_type_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function tracksStock(): bool
    {
        return ! in_array($this->code, self::NO_STOCK_CODES, true);
    }

    /**
     * Sugerencia por categoría: «Refacciones…» → ERSA, «Químic…» → QUIM, cualquier otra → FERT.
     * Recibe el nombre o la ruta de la categoría («Bombas › Centrífugas»); revisa cada nivel.
     */
    public static function suggestCodeForCategoryName(string $path): string
    {
        $levels = preg_split('/\s*[›>\/]\s*/u', $path) ?: [$path];
        foreach ($levels as $level) {
            $plain = Str::lower(Str::ascii(trim($level)));
            if (str_starts_with($plain, 'refacci')) {
                return 'ERSA';
            }
            if (str_starts_with($plain, 'quimic')) {
                return 'QUIM';
            }
        }

        return self::DEFAULT_CODE;
    }

    public static function defaultId(): ?int
    {
        return static::where('code', self::DEFAULT_CODE)->value('id');
    }
}
