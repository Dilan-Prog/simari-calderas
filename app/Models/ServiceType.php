<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ServiceType extends Model
{
    protected $table = 'service_types';

    // La tabla no tiene created_at/updated_at (sin esto el panel daba 500 al guardar).
    public $timestamps = false;

    // code: «Clave» de la ayuda F4 de Cotizaciones v2 (SRV-MANT…). Ver 2026_12_13_600100_add_code_to_service_types.
    protected $fillable = ['code', 'name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        // Altas que no mandan clave (Configuración ERP, app móvil): se propone SRV- + 4 letras del nombre.
        static::creating(function (ServiceType $t) {
            if (empty($t->code) && Schema::hasColumn('service_types', 'code')) {
                $t->code = self::suggestCode((string) $t->name);
            }
        });
    }

    public static function suggestCode(string $name): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($name)));
        $base = 'SRV-' . (substr($base, 0, 4) ?: 'TIPO');
        $code = $base;
        $n = 2;
        while (static::where('code', $code)->exists()) {
            $code = $base . $n++;
        }

        return $code;
    }

    // ── Relations ──────────────────────────────────────────────────────────────

    public function services(): HasMany
    {
        return $this->hasMany(TechnicalService::class, 'service_type_id');
    }

    // ── Scopes ─────────────────────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
