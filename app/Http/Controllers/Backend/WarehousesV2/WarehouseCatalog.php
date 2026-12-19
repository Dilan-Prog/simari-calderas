<?php

namespace App\Http\Controllers\Backend\WarehousesV2;

use App\Models\Setting;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\SapDate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Almacenes v2 — cifras y dependencias compartidas por la hoja, la ficha y el diálogo Eliminar
 * (Logistica-inventory--warehouses.dc.html). Clave = id a dos dígitos (Warehouse::code), como Inventario.
 * Las cifras se leen de las tablas reales: inventory_movements, warehouse_locations, warehouse_product_stock
 * (productos con saldo ≠ 0), warehouse_transfers (abiertos = borrador / en tránsito), stock_counts e
 * inventory_documents.
 */
class WarehouseCatalog
{
    public const TONES = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];

    /** Tinte del ícono de la ficha (M.rows[].tint del diseño), rotando por id. */
    public const TINTS = ['#e8effd', '#fef3c7', '#e6f4ea', '#fde8e8', '#f0f1f3'];

    public const OPEN_TRANSFER = ['borrador', 'en_transito'];

    public static function showUrl($id): string
    {
        return rtrim(route('admin.warehouses-v2.index'), '/') . '/' . $id;
    }

    public static function tint(?int $id): string
    {
        return $id ? self::TINTS[($id - 1) % count(self::TINTS)] : '#fff4ec';
    }

    public static function norm(string $s): string
    {
        return mb_strtolower(Str::ascii($s));
    }

    public static function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return Warehouse::query()
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->exists();
    }

    /**
     * Cifras por almacén: movs, locs, skus (saldo ≠ 0), trans (traspasos abiertos), transfers (todos), counts, docs.
     *
     * @param  int[]|null  $ids  null = todos
     * @return array<int, array<string,int>>
     */
    public static function stats(?array $ids = null): array
    {
        $count = function (string $table, string $col, ?callable $extra = null) use ($ids) {
            if (! Schema::hasTable($table)) {
                return collect();
            }
            $q = DB::table($table)->selectRaw("$col as wid, COUNT(*) as c")->groupBy($col);
            if ($ids !== null) {
                $q->whereIn($col, $ids ?: [0]);
            }
            if ($extra) {
                $extra($q);
            }

            return $q->pluck('c', 'wid');
        };

        $movs = $count('inventory_movements', 'warehouse_id');
        $locs = $count('warehouse_locations', 'warehouse_id');
        $skus = $count('warehouse_product_stock', 'warehouse_id', fn ($q) => $q->where('quantity', '!=', 0));
        $balances = $count('warehouse_product_stock', 'warehouse_id');
        $counts = $count('stock_counts', 'warehouse_id');
        $docs = $count('inventory_documents', 'warehouse_id');
        $tFrom = $count('warehouse_transfers', 'from_warehouse_id');
        $tTo = $count('warehouse_transfers', 'to_warehouse_id');
        $oFrom = $count('warehouse_transfers', 'from_warehouse_id', fn ($q) => $q->whereIn('status', self::OPEN_TRANSFER));
        $oTo = $count('warehouse_transfers', 'to_warehouse_id', fn ($q) => $q->whereIn('status', self::OPEN_TRANSFER));

        $all = $ids ?? Warehouse::pluck('id')->all();
        $out = [];
        foreach ($all as $id) {
            $out[(int) $id] = [
                'movs' => (int) ($movs[$id] ?? 0),
                'locs' => (int) ($locs[$id] ?? 0),
                'skus' => (int) ($skus[$id] ?? 0),
                'balances' => (int) ($balances[$id] ?? 0),
                'counts' => (int) ($counts[$id] ?? 0),
                'docs' => (int) ($docs[$id] ?? 0),
                'transfers' => (int) ($tFrom[$id] ?? 0) + (int) ($tTo[$id] ?? 0),
                'trans' => (int) ($oFrom[$id] ?? 0) + (int) ($oTo[$id] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * «Dónde se usa» del diálogo Eliminar (M.eliminar.deps). Bloquean: movimientos, traspasos, conteos físicos,
     * documentos de inventario y saldos (todas con FK restrict). Avisos: ubicaciones (se borran en cascada),
     * almacén predeterminado y documentos de venta / producción que lo traen sin llave foránea.
     *
     * @return array{id:int,name:string,label:string,is_active:bool,can_delete:bool,blockers:array,warnings:array}
     */
    public static function dependencies(Warehouse $w): array
    {
        $s = self::stats([$w->id])[$w->id];
        $plural = fn (int $n, string $one, string $many) => number_format($n) . ' ' . ($n === 1 ? $one : $many);
        $blockers = [];
        $warnings = [];

        if ($s['movs'] > 0) {
            $blockers[] = ['key' => 'movements', 'label' => $plural($s['movs'], 'movimiento de inventario', 'movimientos de inventario')];
        }
        if ($s['transfers'] > 0) {
            $open = DB::table('warehouse_transfers')->whereIn('status', self::OPEN_TRANSFER)
                ->where(fn ($q) => $q->where('from_warehouse_id', $w->id)->orWhere('to_warehouse_id', $w->id))
                ->orderBy('id')->limit(3)->pluck('number')->all();
            $label = $plural($s['transfers'], 'traspaso', 'traspasos');
            if ($s['trans'] > 0) {
                $label .= ' (' . $plural($s['trans'], 'abierto', 'abiertos') . ': ' . implode(', ', $open) . ($s['trans'] > count($open) ? '…' : '') . ')';
            }
            $blockers[] = ['key' => 'transfers', 'label' => $label];
        }
        if ($s['counts'] > 0) {
            $blockers[] = ['key' => 'counts', 'label' => $plural($s['counts'], 'conteo físico', 'conteos físicos')];
        }
        if ($s['docs'] > 0) {
            $blockers[] = ['key' => 'docs', 'label' => $plural($s['docs'], 'documento de inventario', 'documentos de inventario')];
        }
        if ($s['balances'] > 0 && $s['movs'] === 0) {
            $blockers[] = ['key' => 'balances', 'label' => $plural($s['balances'], 'saldo de producto', 'saldos de producto')];
        }

        if ($s['locs'] > 0) {
            $warnings[] = ['key' => 'locations', 'label' => $plural($s['locs'], 'ubicación (se borra con el almacén)', 'ubicaciones (se borran con el almacén)')];
        }
        if ((string) Setting::get('inventory.default_warehouse_id') === (string) $w->id) {
            $warnings[] = ['key' => 'default', 'label' => 'Es el almacén predeterminado de Inventario: se usará el primer almacén activo'];
        }
        foreach (['quotes' => ['cotización', 'cotizaciones'], 'sales_orders' => ['pedido', 'pedidos'], 'production_orders' => ['orden de producción', 'órdenes de producción']] as $table => [$one, $many]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'warehouse_id')) {
                $n = DB::table($table)->where('warehouse_id', $w->id)->count();
                if ($n > 0) {
                    $warnings[] = ['key' => $table, 'label' => $plural($n, $one, $many) . ' lo ' . ($n === 1 ? 'tiene' : 'tienen') . ' como almacén (quedarán sin almacén)'];
                }
            }
        }

        return [
            'id' => $w->id,
            'name' => $w->name,
            'label' => $w->label,
            'is_active' => (bool) $w->is_active,
            'status' => $w->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu'],
            'meta' => ($w->location ? $w->location . ' · ' : '') . $plural($s['movs'], 'movimiento', 'movimientos') . ' · ' . $plural($s['skus'], 'producto con stock', 'productos con stock'),
            'confirm' => $w->name,
            'can_delete' => ! $blockers,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'stats' => $s,
        ];
    }

    /**
     * Historial (pestaña «Historial», «Desde Auditoría»): system_logs con entity_type 'warehouse' y sus ubicaciones.
     *
     * @return list<array{what:string,dot:string,who:string,when_label:string}>
     */
    public static function history(Warehouse $w, int $limit = 200): array
    {
        $locIds = DB::table('warehouse_locations')->where('warehouse_id', $w->id)->pluck('id')->all();
        $logs = SystemLog::query()
            ->where(function ($q) use ($w, $locIds) {
                $q->where(fn ($x) => $x->where('entity_type', 'warehouse')->where('entity_id', $w->id));
                if ($locIds) {
                    $q->orWhere(fn ($x) => $x->where('entity_type', 'warehouse_location')->whereIn('entity_id', $locIds));
                }
            })
            ->orderByDesc('performed_at')->orderByDesc('id')->limit($limit)->get();

        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $out = [];
        foreach ($logs as $log) {
            $u = $users[$log->performed_by_user_id] ?? null;
            foreach (self::describe($log) as [$what, $dot]) {
                $out[] = [
                    'what' => $what, 'dot' => $dot,
                    'who' => $u ? trim($u->first_name . ' ' . $u->last_name) : 'Sistema',
                    'when_label' => $log->performed_at ? SapDate::dt($log->performed_at) : '',
                ];
            }
        }

        return $out;
    }

    /** @return list<array{0:string,1:string}> */
    private static function describe(SystemLog $log): array
    {
        $old = is_array($log->old_value) ? $log->old_value : [];
        $new = is_array($log->new_value) ? $log->new_value : [];
        [$green, $orange, $gray, $red] = ['#16a34a', '#f97316', '#9ca3af', '#dc2626'];

        if ($log->entity_type === 'warehouse_location') {
            $code = $new['code'] ?? $old['code'] ?? '';
            return match ($log->action) {
                'created' => [['Agregó la ubicación ' . $code, $green]],
                'deleted' => [['Quitó la ubicación ' . $code, $red]],
                default => [['Actualizó la ubicación ' . $code, $gray]],
            };
        }
        if ($log->action === 'created') {
            return [['Dio de alta el almacén', $green]];
        }
        if ($log->action === 'deleted') {
            return [['Eliminó el almacén', $red]];
        }
        $out = [];
        if (array_key_exists('name', $new)) {
            $out[] = ['Cambió el nombre a «' . $new['name'] . '»', $orange];
        }
        if (array_key_exists('location', $new)) {
            $out[] = [($new['location'] ?? '') !== '' ? 'Cambió la ubicación a «' . $new['location'] . '»' : 'Quitó la ubicación', $orange];
        }
        if (array_key_exists('is_active', $new)) {
            $out[] = [$new['is_active'] ? 'Activó el almacén' : 'Desactivó el almacén', $new['is_active'] ? $green : $gray];
        }

        return $out ?: [['Actualizó el almacén', $gray]];
    }

    /** URLs del menú de la fila (M.rowMenu): ubicaciones, movimientos y edición masiva del almacén. */
    public static function rowLinks(int $id): array
    {
        return [
            'locations' => Route::has('admin.warehouse-locations.index') ? route('admin.warehouse-locations.index', ['warehouse_id' => $id]) : null,
            'movements' => Route::has('admin.inventory-v2.index') ? route('admin.inventory-v2.index', ['wh' => $id]) : route('admin.inventory.index', ['warehouse_id' => $id]),
            'bulk' => Route::has('admin.inventory.bulk-edit') ? route('admin.inventory.bulk-edit', ['warehouse_id' => $id]) : null,
        ];
    }

    public static function rows(Collection $warehouses, array $stats): Collection
    {
        return $warehouses->map(function (Warehouse $w) use ($stats) {
            $s = $stats[$w->id] ?? ['movs' => 0, 'locs' => 0, 'skus' => 0, 'trans' => 0];

            return [
                'id' => $w->id,
                'code' => $w->code,
                'name' => $w->name,
                'label' => $w->label,
                'sku' => $w->label,
                'location' => (string) ($w->location ?? ''),
                'movements' => $s['movs'],
                'locations' => $s['locs'],
                'skus' => $s['skus'],
                'trans' => $s['trans'],
                'is_active' => $w->is_active ? '1' : '0',
                'status_label' => $w->is_active ? 'Activo' : 'Inactivo',
                'created' => $w->created_at ? SapDate::d($w->created_at) : '',
                'url' => self::showUrl($w->id),
                'links' => self::rowLinks($w->id),
            ];
        })->values();
    }
}
