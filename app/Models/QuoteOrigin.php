<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Origen de la cotización (F4 «Origen de la cotización» en la pestaña Seguimiento de Cotizaciones v2).
 * code = ORG-### (se asigna solo con el id). group agrupa para medir: E-commerce, Orgánico, Pagado, Directo,
 * Referido, Evento.
 */
class QuoteOrigin extends Model
{
    protected $table = 'quote_origins';

    protected $fillable = ['code', 'name', 'group', 'description', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public const GROUPS = ['E-commerce', 'Orgánico', 'Pagado', 'Directo', 'Referido', 'Evento'];

    /** Color del punto por grupo (igual que el diseño aprobado). */
    public const GROUP_COLORS = [
        'E-commerce' => '#7c3aed', 'Orgánico' => '#16a34a', 'Pagado' => '#2563eb',
        'Directo' => '#ea580c', 'Referido' => '#0d9488', 'Evento' => '#db2777',
    ];

    protected static function booted(): void
    {
        // ID visible ORG-### con el id real, en cuanto existe.
        static::created(function (self $o) {
            if (! $o->code || str_starts_with($o->code, 'ORG-TMP')) {
                $o->code = sprintf('ORG-%03d', $o->id);
                $o->saveQuietly();
            }
        });
    }

    public function scopeOrdered($query)
    {
        return $query->orderByDesc('is_active')->orderBy('sort_order')->orderBy('name');
    }

    public static function tableExists(): bool
    {
        return Schema::hasTable('quote_origins');
    }

    public function label(): string
    {
        return $this->code . ' · ' . $this->name;
    }
}
