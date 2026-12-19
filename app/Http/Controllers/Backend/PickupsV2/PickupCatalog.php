<?php

namespace App\Http\Controllers\Backend\PickupsV2;

use App\Models\Pickup;
use App\Models\User;
use App\Support\LogisticsV2\Grid;
use App\Support\PickupStatus;
use App\Support\SapDate;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Recolecciones v2 — datos compartidos por la hoja, la ficha y el diálogo Eliminar (Logistica-pickups.dc.html):
 * filas, filtros del diseño (Buscar, Estatus, Tipo, Chofer, Fecha), indicadores y tonos de estatus. Estatus, tipos y
 * transiciones vienen de App\Support\PickupStatus (los mismos del listado clásico).
 */
class PickupCatalog
{
    public const TONES = ['programada' => 'neu', 'en_ruta' => 'info', 'recolectada' => 'ok', 'entregada' => 'ok', 'cancelada' => 'bad', 'incidencia' => 'bad'];

    public const DOTS = ['programada' => '#6b7280', 'en_ruta' => '#2563eb', 'recolectada' => '#15803d', 'entregada' => '#15803d', 'cancelada' => '#b91c1c', 'incidencia' => '#b91c1c'];

    /** Tipos con el texto del diseño (PK_TYPES: «Requisiciones» en lugar de «Pedidos»). */
    public const TYPE_LABELS = ['pedidos' => 'Requisiciones', 'material' => 'Material', 'otro' => 'Otro'];

    public static function statusOptions(): array
    {
        $out = [];
        foreach (PickupStatus::META as $k => $m) {
            $out[] = ['value' => $k, 'label' => $m['label'], 'tone' => self::TONES[$k] ?? 'neu'];
        }

        return $out;
    }

    public static function typeOptions(): array
    {
        return collect(self::TYPE_LABELS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all();
    }

    public static function driverOptions(): array
    {
        return User::orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['value' => (string) $u->id, 'label' => Grid::userName($u)])->all();
    }

    /** «Qué se recolecta»: partidas resumidas. */
    public static function what(Pickup $p): string
    {
        $items = $p->items;
        if ($items->isEmpty()) {
            return 'Sin partidas';
        }
        $first = $items->first();
        $txt = rtrim(rtrim(number_format((float) $first->quantity, 2, '.', ''), '0'), '.') . ' ' . ($first->unit ? $first->unit . ' · ' : '') . $first->description;

        return $items->count() > 1 ? $txt . ' (+' . ($items->count() - 1) . ')' : $txt;
    }

    public static function crew(Pickup $p): string
    {
        if ($p->driver) {
            return Grid::userName($p->driver);
        }

        return $p->carrier?->name ?? 'Sin asignar';
    }

    public static function row(Pickup $p, bool $canEdit = false, bool $canDelete = false): array
    {
        $show = route('admin.pickups-v2.show', $p->id);
        $who = $p->counterpartLabel();
        $ev = (int) ($p->evidences_count ?? $p->evidences->count());
        $open = PickupStatus::isOpen($p->status);

        return [
            'id' => $p->id,
            'number' => $p->number,
            'name' => $p->number,
            'sku' => $p->number,
            'type' => $p->type,
            'type_label' => self::TYPE_LABELS[$p->type] ?? $p->type,
            'what' => self::what($p) . ' — ' . $who,
            'counterpart' => $who,
            'scheduled' => SapDate::d($p->scheduled_date, '—') . ' · ' . ($p->time_window ?: '—'),
            'crew' => self::crew($p),
            'driver_id' => $p->driver_user_id ? (string) $p->driver_user_id : 'none',
            'evidence' => $ev,
            'evidence_label' => $ev ? $ev . ' ' . ($ev === 1 ? 'foto' : 'fotos') : 'Pendiente',
            'evidence_tone' => $ev ? 'ok' : 'warn',
            'status' => $p->status,
            'status_label' => PickupStatus::label($p->status),
            'status_tone' => self::TONES[$p->status] ?? 'neu',
            'address' => (string) $p->address,
            'contact' => trim(($p->contact_name ?? '') . ' ' . ($p->contact_phone ?? '')),
            'items' => $p->items->count(),
            'url' => $show,
            'deletable' => in_array($p->status, ['programada', 'cancelada'], true),
            'next' => array_map(fn ($k) => ['value' => $k, 'label' => PickupStatus::label($k)], PickupStatus::allowedTransitions($p->status)),
            'row_class' => $p->status === 'cancelada' ? 'lgx-row-off' : '',
            'menu' => self::menu($p, $show, $open, $canEdit, $canDelete),
            '_search' => implode(' ', [$p->number, $who, $p->contact_name, $p->contact_phone, $p->address]),
            '_date' => $p->scheduled_date?->format('Y-m-d'),
        ];
    }

    /** Menú de la fila (M.rowMenu): Ver · Editar · Ruta del día · Captura móvil · Cambiar estatus · Eliminar. */
    private static function menu(Pickup $p, string $show, bool $open, bool $canEdit, bool $canDelete): array
    {
        $m = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($canEdit) {
            $m[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $open ? $show . '/editar' : null, 'disabled' => $open ? null : 'Recolección cerrada: ya no se edita'];
        }
        $m[] = ['id' => 'route', 'label' => 'Ruta del día', 'url' => route('admin.pickups.route', array_filter(['date' => $p->scheduled_date?->toDateString()]))];
        if ($canEdit) {
            $m[] = ['id' => 'mobile', 'label' => 'Captura móvil', 'url' => route('admin.pickups.mobile', $p->id)];
            $m[] = ['id' => 'status', 'label' => 'Cambiar estatus', 'action' => 'status',
                'disabled' => PickupStatus::allowedTransitions($p->status) ? null : 'Estatus final: ya no cambia'];
        }
        if ($canDelete) {
            $m[] = ['id' => '-'];
            $m[] = ['id' => 'delete', 'label' => 'Eliminar', 'action' => 'delete', 'danger' => true];
        }

        return $m;
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'est', 'type', 'drv', 'd']), fn ($v) => is_scalar($v) && $v !== '');
    }

    /** Filtros del diseño: q, est, type, drv (id | none), d (hoy | semana | mes, sobre la fecha programada). */
    public static function filter(Collection $rows, array $f): Collection
    {
        $rows = Grid::search($rows, $f['q'] ?? '');
        if (! empty($f['est']) && isset(PickupStatus::META[$f['est']])) {
            $rows = $rows->where('status', $f['est']);
        }
        if (! empty($f['type']) && isset(PickupStatus::TYPES[$f['type']])) {
            $rows = $rows->where('type', $f['type']);
        }
        if (! empty($f['drv'])) {
            $rows = $rows->where('driver_id', (string) $f['drv']);
        }
        $range = match ($f['d'] ?? '') {
            'hoy' => [today(), today()],
            'semana' => [today()->startOfWeek(), today()->endOfWeek()],
            'mes' => [today()->startOfMonth(), today()->endOfMonth()],
            default => null,
        };
        if ($range) {
            [$a, $b] = [$range[0]->toDateString(), $range[1]->toDateString()];
            $rows = $rows->filter(fn ($r) => $r['_date'] && $r['_date'] >= $a && $r['_date'] <= $b);
        }

        return $rows->values();
    }

    public static function kpis(): array
    {
        $c = Pickup::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $n = fn ($k) => (int) ($c[$k] ?? 0);

        return [
            ['key' => 'todas', 'label' => 'Todas', 'value' => (string) $c->sum(), 'desc' => 'Registradas', 'color' => '#374151', 'filter' => new \stdClass()],
            ['key' => 'programadas', 'label' => 'Programadas', 'value' => (string) $n('programada'), 'desc' => 'Por salir', 'color' => '#4b5563', 'filter' => ['est' => 'programada']],
            ['key' => 'ruta', 'label' => 'En ruta', 'value' => (string) $n('en_ruta'), 'desc' => 'Chofer en camino', 'color' => '#1d4ed8', 'filter' => ['est' => 'en_ruta']],
            ['key' => 'incidencia', 'label' => 'Incidencia', 'value' => (string) $n('incidencia'), 'desc' => 'Requieren atención', 'color' => '#b91c1c', 'filter' => ['est' => 'incidencia']],
        ];
    }
}
