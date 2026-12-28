<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Respuesta rápida de la bandeja de leads (botones naranjas del compositor).
 * Variables: {nombre} = nombre completo del contacto (como está guardado, p. ej. "Lic Arturo Keri"),
 * {primer_nombre} = solo el nombre de pila sin título ("Arturo"), {empresa} = empresa del contacto,
 * {negocio} = nombre del negocio abierto del lead (si tiene varios, la bandeja pide elegir al insertar).
 */
class LeadQuickReply extends Model
{
    public const CHANNELS = [
        'wa_api' => 'WhatsApp API',
        'wa_qr'  => 'WhatsApp Web (QR)',
        'email'  => 'Correo',
    ];

    protected $fillable = ['name', 'body', 'channels', 'sort_order', 'is_active'];

    protected $casts = [
        'channels'   => 'array',
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    /** La tabla existe (en producción puede faltar la migración: se usan las respuestas de siempre). */
    public static function supported(): bool
    {
        return (bool) Cache::rememberForever('lead_quick_replies.table', fn () => Schema::hasTable('lead_quick_replies'));
    }

    /**
     * Respuestas activas de un canal, ya con las variables reemplazadas: [nombre del botón => texto].
     *
     * @return array<string, string>
     */
    public static function forChannel(string $channel, ?Lead $lead = null): array
    {
        $items = static::supported()
            ? static::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->filter(fn (self $r) => in_array($channel, (array) $r->channels, true))
                ->mapWithKeys(fn (self $r) => [$r->name => $r->body])->all()
            : static::fallback();

        return array_map(fn (string $t) => static::fillVars($t, $lead), $items);
    }

    public static function fillVars(string $text, ?Lead $lead): string
    {
        $full = $lead ? trim(preg_replace('/\s+/u', ' ', (string) $lead->contact_name)) : '';
        $company = $lead ? trim((string) ($lead->contact_company ?: optional($lead->customer)->company)) : '';

        $deals = static::openDeals($lead);
        $vars = [
            '{nombre}'        => $full !== '' ? $full : 'buen día',
            '{primer_nombre}' => static::firstName($full) ?: ($full !== '' ? $full : 'buen día'),
            '{empresa}'       => $company !== '' ? $company : 'tu empresa',
        ];
        // Con varios negocios abiertos {negocio} se deja tal cual: la bandeja muestra un selector al insertar.
        if (count($deals) <= 1) {
            $vars['{negocio}'] = $deals[0] ?? 'tu proyecto';
        }

        return strtr($text, $vars);
    }

    /** @var array<int, array<int, string>> negocios abiertos por lead (se piden una vez por petición) */
    private static array $dealCache = [];

    /**
     * Nombres de los negocios abiertos del lead, el más reciente primero (sin repetidos).
     *
     * @return array<int, string>
     */
    public static function openDeals(?Lead $lead): array
    {
        if (! $lead?->id) {
            return [];
        }

        return static::$dealCache[$lead->id] ??= $lead->relatedDealsQuery()->open()->pluck('name')
            ->map(fn ($n) => trim((string) $n))->filter()->unique()->values()->all();
    }

    /** Nombre de pila: la primera palabra que no sea un título (Lic, Ing, Dr, Sr, Arq...). */
    public static function firstName(string $full): string
    {
        $titles = ['lic', 'licda', 'ing', 'dr', 'dra', 'sr', 'sra', 'srta', 'arq', 'mtro', 'mtra', 'c.p', 'cp', 'prof', 'profa', 'don', 'doña'];
        foreach (preg_split('/\s+/u', $full) ?: [] as $word) {
            if ($word !== '' && ! in_array(mb_strtolower(rtrim($word, '.')), $titles, true)) {
                return $word;
            }
        }

        return '';
    }

    /** Las 6 respuestas que había antes de poder configurarlas (sin la tabla). */
    private static function fallback(): array
    {
        return [
            'Saludo' => 'Hola {nombre}, gracias por escribir a Equiterm Industries. ¿En qué podemos ayudarte?',
            'Pedir datos' => 'Para preparar tu cotización, ¿nos compartes tu nombre, empresa, ciudad y correo electrónico?',
            'Cotización en proceso' => 'Perfecto, ya estamos preparando tu cotización. Te la enviamos por este medio en breve.',
            'Confirmar modelo' => '¿Nos confirmas el modelo exacto y la cantidad de piezas que necesitas?',
            'Horario' => 'Nuestro horario de atención es de lunes a viernes de 9:00 a 18:00 h y sábados de 9:00 a 14:00 h.',
            'Agendar llamada' => '¿Te parece si te llamamos para revisar los detalles? Indícanos el horario que te acomode.',
        ];
    }
}
