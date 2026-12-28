<?php

namespace App\Models;

use App\Support\TrafficChannel;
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

    protected $fillable = ['code', 'channel', 'name', 'group', 'description', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public const GROUPS = ['E-commerce', 'Orgánico', 'Pagado', 'Directo', 'Referido', 'Evento'];

    /** Color del punto por grupo (igual que el diseño aprobado). */
    public const GROUP_COLORS = [
        'E-commerce' => '#7c3aed', 'Orgánico' => '#16a34a', 'Pagado' => '#2563eb',
        'Directo' => '#ea580c', 'Referido' => '#0d9488', 'Evento' => '#db2777',
    ];

    /** Grupo del origen que nace de un «Llegó por»; lo que no está aquí es Directo. */
    private const CHANNEL_GROUPS = [
        'google_ads' => 'Pagado', 'redes_ads' => 'Pagado', 'bing_ads' => 'Pagado', 'campana' => 'Pagado',
        'google_organico' => 'Orgánico', 'google_maps' => 'Orgánico', 'buscador' => 'Orgánico', 'ia' => 'Orgánico',
        'redes' => 'Orgánico', 'web' => 'Orgánico', 'referido' => 'Referido', 'recomendacion' => 'Referido',
    ];

    /**
     * Origen que corresponde a un «Llegó por» (canal del cliente). Si aún no está en el catálogo se agrega, y si el
     * equipo renombró la opción toma el nombre nuevo: la cotización siempre dice lo mismo que el cliente.
     */
    public static function forChannel(?string $channel): ?self
    {
        $name = trim((string) TrafficChannel::label($channel));
        if ($name === '' || ! self::tableExists()) {
            return null;
        }
        $byName = self::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        $o = self::where('channel', $channel)->first() ?? $byName;
        if (! $o) {
            return self::create([
                'code' => 'ORG-TMP-' . substr(md5($channel), 0, 4), 'channel' => $channel, 'name' => $name,
                'group' => self::CHANNEL_GROUPS[$channel] ?? 'Directo', 'description' => 'Tomado de «Llegó por» del cliente',
                'sort_order' => ((int) self::max('sort_order')) + 10, 'is_active' => true,
            ]);
        }
        $o->channel ??= $channel;
        if (! $byName || $byName->is($o)) {
            $o->name = $name;
        }
        if ($o->isDirty()) {
            $o->save();
        }

        return $o;
    }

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
        return Schema::hasColumn('quote_origins', 'channel');
    }

    public function label(): string
    {
        return $this->code . ' · ' . $this->name;
    }
}
