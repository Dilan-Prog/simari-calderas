<?php

namespace App\Http\Controllers\Backend\AudiencesV2;

use App\Models\Audience;
use App\Models\AudienceMember;
use App\Models\Lead;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Audiencias v2 — traducción entre el modelo real (Audience: type, entity, match, rules) y el formulario del
 * diseño Comunicacion-audiences.dc.html (M.form): tipo dinámica / manual, Origen por bandejas (chEnt, chCor, chCli)
 * y las reglas sencillas de la pestaña Reglas (rStage, rCanal, rTag, rResp, rAct, rCli, match).
 *
 * «Cómo se guarda» (del diseño): solo bandejas → entity leads; solo Clientes → customers; bandejas + Clientes → both;
 * solo Inbox de correo → regla lead.source es Correo; solo Inbox de entrada → regla lead.source no es Correo.
 * Las reglas reales que el formulario no sabe pintar (otros campos, varios valores…) se conservan tal cual
 * («Otras reglas»); así Guardar en v2 nunca borra lo que se armó en la pantalla clásica.
 */
class Shape
{
    public const TONES = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];

    public const CH = ['ent' => 'Inbox de entrada', 'cor' => 'Inbox de correo', 'cli' => 'Clientes', 'mix' => 'Mixta'];
    public const CH_TONE = ['ent' => 'ok', 'cor' => 'brand', 'cli' => 'info', 'mix' => 'neu'];

    /** Canal del lead (AU_SRC del diseño): [etiqueta, texto, fondo, punto]. «cotizacion» existe en el modelo real. */
    public const SRC = [
        'whatsapp' => ['WhatsApp', '#15803d', '#e6f4ea', '#16a34a'],
        'llamada' => ['Llamada', '#a16207', '#fef3c7', '#f59e0b'],
        'formulario' => ['Formulario', '#1d4ed8', '#e8effd', '#2563eb'],
        'manual' => ['Manual', '#4b5563', '#f0f1f3', '#9ca3af'],
        'correo' => ['Correo', '#c2410c', '#ffedd5', '#f97316'],
        'cotizacion' => ['Cotización', '#4b5563', '#f0f1f3', '#9ca3af'],
        'cliente' => ['Cliente', '#6d28d9', '#ede9fe', '#8b5cf6'],
    ];

    /** Última actividad (AU_ACT): clave → [etiqueta, op real, días]. */
    public const ACT = [
        'within7' => ['En los últimos 7 días', 'within', 7],
        'within30' => ['En los últimos 30 días', 'within', 30],
        'older30' => ['Hace más de 30 días', 'older', 30],
        'older90' => ['Hace más de 90 días', 'older', 90],
    ];

    public const TYPES = ['dinamica' => 'Dinámica por reglas', 'manual' => 'Personalizada manual'];

    /** Reglas del formulario que aceptan varios valores: viajan separados por coma («10,12»). */
    public static function many(?string $v): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $v)), fn ($x) => $x !== '')));
    }

    /** Del registro al formulario. $memberInboxes = ['ent' => bool, 'cor' => bool] (solo personalizadas). */
    public static function decode(Audience $a, array $memberInboxes = []): array
    {
        $f = [
            'name' => (string) $a->name, 'desc' => (string) ($a->description ?? ''),
            'tipo' => $a->isManual() ? 'manual' : 'dinamica',
            'chEnt' => false, 'chCor' => false, 'chCli' => false, 'match' => $a->match === 'any' ? 'any' : 'all',
            'rStage' => '', 'rCanal' => '', 'rTag' => '', 'rResp' => '', 'rAct' => '', 'rCli' => '',
            'extra' => [],
        ];

        if ($a->isManual()) {
            // Sin columna de origen: se deduce de las bandejas de sus miembros (sin miembros = Inbox de entrada).
            $f['chEnt'] = (bool) ($memberInboxes['ent'] ?? false);
            $f['chCor'] = (bool) ($memberInboxes['cor'] ?? false);
            $f['chCli'] = (bool) ($memberInboxes['cli'] ?? false);
            if (! $f['chEnt'] && ! $f['chCor'] && ! $f['chCli']) {
                $f['chEnt'] = true;
            }
            $f['match'] = 'all';

            return $f;
        }

        $entity = $a->entity ?: 'leads';
        $leads = $entity !== 'customers';
        $f['chCli'] = $entity !== 'leads';
        $f['chEnt'] = $leads;
        $f['chCor'] = $leads;

        $taken = [];
        foreach ((array) ($a->rules ?: []) as $r) {
            if (! is_array($r)) {
                continue;
            }
            $field = $r['field'] ?? '';
            $op = $r['op'] ?? '';
            $v = $r['value'] ?? null;
            $one = is_array($v) && count($v) === 1 ? (string) array_values($v)[0] : null;
            $list = is_array($v) && $v ? implode(',', array_map('strval', array_filter($v, 'is_scalar'))) : '';
            $slot = null;

            if ($field === 'lead.source' && $one === 'correo' && $f['match'] === 'all' && ! isset($taken['origin'])) {
                $slot = 'origin';
                $f['chEnt'] = $op === 'not_in';
                $f['chCor'] = $op === 'in';
            } elseif ($field === 'lead.source' && $op === 'in' && $list !== '' && ! isset($taken['rCanal'])) {
                $slot = 'rCanal';
                $f['rCanal'] = $list;
            } elseif ($field === 'lead.stage' && $op === 'in' && $list !== '' && ! isset($taken['rStage'])) {
                $slot = 'rStage';
                $f['rStage'] = $list;
            } elseif ($field === 'tags' && $op === 'any' && $list !== '' && ! isset($taken['rTag'])) {
                $slot = 'rTag';
                $f['rTag'] = $list;
            } elseif ($field === 'lead.assigned_to' && ! isset($taken['rResp']) && ($op === 'unassigned' || ($op === 'in' && $one !== null))) {
                $slot = 'rResp';
                $f['rResp'] = $op === 'unassigned' ? 'none' : $one;
            } elseif ($field === 'lead.last_activity' && ! isset($taken['rAct']) && is_numeric($v)) {
                foreach (self::ACT as $k => [, $aop, $days]) {
                    if ($aop === $op && (int) $v === $days) {
                        $slot = 'rAct';
                        $f['rAct'] = $k;
                    }
                }
            } elseif ($field === 'lead.converted' && in_array($op, ['yes', 'no'], true) && ! isset($taken['rCli'])) {
                $slot = 'rCli';
                $f['rCli'] = $op === 'yes' ? 'si' : 'no';
            }

            if ($slot) {
                $taken[$slot] = true;
            } else {
                $f['extra'][] = $r;
            }
        }

        return $f;
    }

    /** Del formulario a [entity, match, rules] (las reglas se limpian después con AudienceBuilder::normalizeSpec). */
    public static function encode(array $f): array
    {
        $leads = ! empty($f['chEnt']) || ! empty($f['chCor']);
        $cli = ! empty($f['chCli']);
        $entity = $leads && $cli ? 'both' : ($cli ? 'customers' : 'leads');
        $match = ($f['match'] ?? 'all') === 'any' ? 'any' : 'all';

        $rules = [];
        $canal = self::many($f['rCanal'] ?? '');
        if ($leads && ! $canal && (empty($f['chEnt']) xor empty($f['chCor']))) {
            // Una sola bandeja: la regla de origen (solo tiene sentido con «Cumplir todas»; lo valida el controlador).
            $rules[] = ['field' => 'lead.source', 'op' => ! empty($f['chCor']) ? 'in' : 'not_in', 'value' => ['correo']];
        }
        if ($s = self::many($f['rStage'] ?? '')) {
            $rules[] = ['field' => 'lead.stage', 'op' => 'in', 'value' => $s];
        }
        if ($canal) {
            $rules[] = ['field' => 'lead.source', 'op' => 'in', 'value' => $canal];
        }
        if ($t = self::many($f['rTag'] ?? '')) {
            $rules[] = ['field' => 'tags', 'op' => 'any', 'value' => $t];
        }
        if (($r = (string) ($f['rResp'] ?? '')) !== '') {
            $rules[] = $r === 'none' ? ['field' => 'lead.assigned_to', 'op' => 'unassigned', 'value' => null] : ['field' => 'lead.assigned_to', 'op' => 'in', 'value' => [$r]];
        }
        if (($act = (string) ($f['rAct'] ?? '')) !== '' && isset(self::ACT[$act])) {
            $rules[] = ['field' => 'lead.last_activity', 'op' => self::ACT[$act][1], 'value' => self::ACT[$act][2]];
        }
        if (($c = (string) ($f['rCli'] ?? '')) !== '') {
            $rules[] = ['field' => 'lead.converted', 'op' => $c === 'si' ? 'yes' : 'no', 'value' => null];
        }
        foreach ((array) ($f['extra'] ?? []) as $x) {
            if (is_array($x)) {
                $rules[] = $x;
            }
        }

        return ['entity' => $entity, 'match' => $match, 'rules' => $rules];
    }

    /** Clave de origen de la hoja: ent | cor | cli | mix. */
    public static function originKey(array $f): string
    {
        $ch = array_keys(array_filter(['ent' => ! empty($f['chEnt']), 'cor' => ! empty($f['chCor']), 'cli' => ! empty($f['chCli'])]));

        return count($ch) === 1 ? $ch[0] : (count($ch) ? 'mix' : 'ent');
    }

    public static function originLong(array $f): string
    {
        return implode(' + ', array_map(fn ($k) => self::CH[$k], array_keys(array_filter(['ent' => ! empty($f['chEnt']), 'cor' => ! empty($f['chCor']), 'cli' => ! empty($f['chCli'])])))) ?: '—';
    }

    /** Bandejas de los miembros de varias audiencias personalizadas: [audience_id => ['ent' => bool, 'cor' => bool]]. */
    public static function memberInboxes(array $audienceIds): array
    {
        if (! $audienceIds) {
            return [];
        }
        $rows = DB::table('audience_members')->join('leads', 'leads.id', '=', 'audience_members.lead_id')
            ->whereIn('audience_members.audience_id', $audienceIds)
            ->groupBy('audience_members.audience_id')
            ->selectRaw("audience_members.audience_id as aid, sum(case when leads.source = 'correo' then 1 else 0 end) as cor, sum(case when leads.source = 'correo' then 0 else 1 end) as ent")
            ->get();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->aid] = ['ent' => (int) $r->ent > 0, 'cor' => (int) $r->cor > 0];
        }

        if (AudienceMember::supportsCustomers()) {
            foreach (DB::table('audience_members')->whereIn('audience_id', $audienceIds)->whereNotNull('customer_id')->distinct()->pluck('audience_id') as $id) {
                $out[(int) $id] = ($out[(int) $id] ?? ['ent' => false, 'cor' => false]) + ['cli' => true];
            }
        }

        return $out;
    }

    public static function inboxLabel(?string $source): string
    {
        return Lead::inboxOf($source) === Lead::INBOX_CORREO ? 'Inbox de correo' : 'Inbox de entrada';
    }

    /** «AUD-0004» */
    public static function code($id): string
    {
        return 'AUD-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    /** «05 dic 2026» */
    public static function date($dt): string
    {
        if (! $dt) {
            return '—';
        }
        $m = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $d = Carbon::parse($dt);

        return $d->format('d') . ' ' . $m[$d->month - 1] . ' ' . $d->format('Y');
    }

    /** «05 dic» (sin año, como AU_ADDED del diseño). */
    public static function shortDate($dt): string
    {
        $m = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $d = Carbon::parse($dt);

        return $d->format('d') . ' ' . $m[$d->month - 1];
    }

    /** «Mariana R.» */
    public static function userShort($u): string
    {
        if (! $u) {
            return '—';
        }
        $first = trim((string) ($u->first_name ?? ''));
        $last = trim((string) ($u->last_name ?? ''));

        return trim($first . ($last !== '' ? ' ' . mb_substr($last, 0, 1) . '.' : '')) ?: '—';
    }

    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));

        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    public static function can(string $action): bool
    {
        $u = auth()->user();

        return $u && $u->hasPermission('audiences', $action);
    }

    public static function showUrl($id): string
    {
        return rtrim(route('admin.audiences-v2.index'), '/') . '/' . $id;
    }
}
