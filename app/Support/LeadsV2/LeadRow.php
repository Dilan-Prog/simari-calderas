<?php

namespace App\Support\LeadsV2;

use App\Models\Lead;
use App\Models\User;
use App\Support\SapLeadsUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/**
 * Forma única de un lead para las vistas SAP de la Bandeja de leads (Vista general ALV, ficha, diálogo Eliminar,
 * F4 y, si lo necesita, el Inbox v2). Dueño: agente LIST. Mantener ESTABLE: otras pantallas la leen.
 *
 * LeadRow::query()  → consulta con las relaciones que make() usa (sin N+1).
 * LeadRow::make($l) → arreglo:
 *   id            int
 *   name          string   contacto (display_name: nombre, teléfono, correo o «Lead #id»)
 *   label         string   = name (la hoja lo usa en el pie)
 *   sku           string   = name (pie de la hoja compartida: «fila 2 de 40 (…)»)
 *   company       string   empresa del contacto o '' (la hoja pinta «—» vacío)
 *   phone         string   teléfono tal como se capturó, o ''
 *   email         string
 *   src           string   clave de Lead::SOURCES (whatsapp|formulario|llamada|correo|cotizacion|manual)
 *   src_label     string   «WhatsApp», «Formulario», …
 *   status        string   clave de Lead::STATUSES
 *   status_label  string   «Nuevo», …
 *   status_tone   string   tono del diseño: brand|info|ok|neu (ver STATUS_TONES)
 *   owner_id      ?int
 *   owner         string   «Mariana R.» o «Sin asignar»
 *   box           string   entrada|correo (Lead::inboxOf)
 *   closed        string   '1' conversación cerrada (fuera de la bandeja) · '0' abierta
 *   unatt         string   '1' sin atender (estado «nuevo» y conversación abierta, igual que el chip clásico)
 *   pend          string   «Sin atender» o '' (columna ATENCIÓN)
 *   last          string   «hace 6 min», «ayer 17:40», «05 dic 2026» o ''
 *   last_at       ?string  ISO-8601 de last_activity_at (o created_at)
 *   camp          string   utm_campaign o ''
 *   channel       string   «Llegó por» (clave de TrafficChannel::LABELS) o ''; channel_label su nombre
 *   tags          list<{id:int,name:string,color:?string}>
 *   deal_id       ?int
 *   customer_id   ?int
 *   url           string   ficha v2 (Ver)
 *   edit_url      string   ficha v2 (Editar)
 *   inbox_url     string   bandeja donde se conversa (Inbox v2 si está encendido; si no, la clásica)
 */
class LeadRow
{
    public const WITH = ['assignee:id,first_name,last_name', 'tags:id,name,color'];

    /** Tonos del diseño (LI_ST): nuevo brand, contactado info, calificado ok, descartado neu, convertido ok. */
    public const STATUS_TONES = [
        'nuevo' => 'brand', 'contactado' => 'info', 'calificado' => 'ok', 'descartado' => 'neu', 'convertido' => 'ok',
    ];

    /** [texto, fondo, punto] por tono (TONE del diseño). */
    public const TONES = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];

    public static function query(): Builder
    {
        return Lead::query()->with(self::WITH);
    }

    public static function make(Lead $lead): array
    {
        $closed = $lead->isInboxClosed();
        $unatt = ! $closed && $lead->status === 'nuevo';
        $at = $lead->last_activity_at ?: $lead->created_at;

        return [
            'id' => $lead->id,
            'name' => $lead->display_name,
            'label' => $lead->display_name,
            'sku' => $lead->display_name,
            'company' => (string) ($lead->contact_company ?? ''),
            'phone' => (string) ($lead->contact_phone ?? ''),
            'email' => (string) ($lead->contact_email ?? ''),
            'src' => (string) $lead->source,
            'src_label' => Lead::SOURCES[$lead->source] ?? (string) $lead->source,
            'status' => (string) $lead->status,
            'status_label' => Lead::STATUSES[$lead->status] ?? (string) $lead->status,
            'status_tone' => self::STATUS_TONES[$lead->status] ?? 'neu',
            'owner_id' => $lead->assigned_to ? (int) $lead->assigned_to : null,
            'owner' => self::userShort($lead->assignee),
            'box' => Lead::inboxOf($lead->source),
            'closed' => $closed ? '1' : '0',
            'unatt' => $unatt ? '1' : '0',
            'pend' => $unatt ? 'Sin atender' : '',
            'last' => self::relative($at),
            'last_at' => $at?->toIso8601String(),
            'camp' => (string) ($lead->utm_campaign ?? ''),
            'channel' => (string) ($lead->channel ?? ''),
            'channel_label' => (string) $lead->channel_label,
            'tags' => $lead->relationLoaded('tags') ? $lead->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color ?? null])->values()->all() : [],
            'deal_id' => $lead->deal_id ? (int) $lead->deal_id : null,
            'customer_id' => $lead->customer_id ? (int) $lead->customer_id : null,
            'url' => self::showUrl($lead->id),
            'edit_url' => self::showUrl($lead->id) . '/editar',
            'inbox_url' => self::inboxUrl($lead),
        ];
    }

    /** «Mariana R.» (nombre + inicial del apellido) o «Sin asignar». */
    public static function userShort(?User $u, string $none = 'Sin asignar'): string
    {
        if (! $u) {
            return $none;
        }
        $first = trim((string) $u->first_name);
        $last = trim((string) $u->last_name);

        return trim($first . ($last !== '' ? ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.' : '')) ?: $none;
    }

    /** «hace 6 min», «hace 1 h», «ayer 17:40» (como el diseño) o «05/12/2026». */
    public static function relative($at): string
    {
        if (! $at) {
            return '';
        }
        $at = Carbon::parse($at);
        $now = now();
        $mins = (int) floor(($now->getTimestamp() - $at->getTimestamp()) / 60);
        if ($mins >= 0 && $mins < 1) {
            return 'ahora';
        }
        if ($mins >= 0 && $mins < 60) {
            return 'hace ' . $mins . ' min';
        }
        if ($at->isSameDay($now) && $mins >= 0) {
            return 'hace ' . (int) floor($mins / 60) . ' h';
        }
        if ($at->isSameDay($now->copy()->subDay())) {
            return 'ayer ' . $at->format('H:i');
        }

        return self::date($at);
    }

    /** «05/12/2026» (fecha DD/MM/AAAA de las pantallas v2). */
    public static function date($at): string
    {
        if (! $at) {
            return '';
        }

        return \App\Support\SapDate::d($at);
    }

    /** «hoy 10:17», «ayer 17:40» (bitácora del diseño) o «02/12/2026». */
    public static function when($at): string
    {
        if (! $at) {
            return '';
        }
        $at = Carbon::parse($at);
        if ($at->isToday()) {
            return 'hoy ' . $at->format('G:i');
        }
        if ($at->isYesterday()) {
            return 'ayer ' . $at->format('G:i');
        }

        return self::date($at);
    }

    public static function showUrl($id): string
    {
        return rtrim(route('admin.leads-v2.index'), '/') . '/' . $id;
    }

    /** Bandeja donde se conversa con el lead: Inbox v2 si está encendido para el usuario; si no, la clásica. */
    public static function inboxUrl(Lead $lead): string
    {
        $box = Lead::inboxOf($lead->source);
        if (Route::has('admin.leads-v2.inbox') && SapLeadsUi::inboxEnabled($box)) {
            return route('admin.leads-v2.inbox', ['box' => $box, 'lead' => $lead->id]);
        }

        return route('admin.leads-inbox.index', ['inbox' => $box, 'lead' => $lead->id]);
    }

    /** Usuarios activos para «Responsable» (id => «Mariana R.»). */
    public static function owners(): array
    {
        return User::where('status', 'active')->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [$u->id => self::userShort($u)])->all();
    }

    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));

        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }
}
