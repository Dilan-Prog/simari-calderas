<?php

namespace App\Http\Controllers\Backend\InventoryV2;

use App\Models\InventoryDocument;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\SalesOrderItem;
use App\Models\StockCount;
use App\Models\WarehouseTransfer;
use App\Support\SapDate;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Inventario v2 — catálogos y consultas compartidas por la hoja, la ficha y la exportación.
 *
 * Una fila = existencias de un producto en un almacén (warehouse_product_stock). Libre utilización = stock − reservado
 * (stock_reservations activas de ese almacén o sin almacén). Calidad y Bloqueado no tienen respaldo en la base hoy
 * (el diseño los pinta; Cotizaciones ya los muestra en 0): se muestran en 0. Los filtros Tipo, Tipo de referencia y
 * Fecha del diseño se aplican a los movimientos (inventory_movements): la fila aparece si tiene al menos uno que cumpla.
 */
class InventoryCatalog
{
    public const TYPES = ['entrada' => ['Entrada', 'ok'], 'salida' => ['Salida', 'bad'], 'ajuste' => ['Ajuste', 'warn']];

    /** clave del filtro → [etiqueta, clase guardada en reference_type (null = manual)] */
    public const REFS = [
        'SalesOrder' => ['Requisición de venta', SalesOrderItem::class],
        'PurchaseOrder' => ['Orden de compra', PurchaseOrder::class],
        'WarehouseTransfer' => ['Traspaso', WarehouseTransfer::class],
        'StockCount' => ['Conteo físico', StockCount::class],
        'ProductionOrder' => ['Orden de producción', ProductionOrder::class],
        'InventoryDocument' => ['Documento de inventario', InventoryDocument::class],
        'manual' => ['Manual', null],
    ];

    public const PERIODS = ['hoy' => 'Hoy', 'semana' => 'Últimos 7 días', 'mes' => 'Este mes'];

    public static function refKey(?string $class): string
    {
        foreach (self::REFS as $k => [, $c]) {
            if ($c !== null && $c === $class) {
                return $k;
            }
        }

        return $class ? class_basename($class) : 'manual';
    }

    public static function refLabel(?string $class): string
    {
        $k = self::refKey($class);

        return self::REFS[$k][0] ?? $k;
    }

    public static function periodStart(?string $per): ?Carbon
    {
        return match ($per) {
            'hoy' => now()->startOfDay(),
            'semana' => now()->subDays(6)->startOfDay(),
            'mes' => now()->startOfMonth(),
            default => null,
        };
    }

    public static function code(int $warehouseId): string
    {
        return str_pad((string) $warehouseId, 2, '0', STR_PAD_LEFT);
    }

    public static function showUrl(int $stockId): string
    {
        return rtrim(route('admin.inventory-v2.index'), '/') . '/' . $stockId;
    }

    /** Opciones de almacén (todos; los inactivos se marcan). */
    public static function warehouses(): array
    {
        return DB::table('warehouses')->orderBy('id')->get(['id', 'name', 'is_active'])
            ->map(fn ($w) => ['value' => (string) $w->id, 'label' => self::code($w->id) . ' · ' . $w->name . ($w->is_active ? '' : ' (inactivo)')])
            ->all();
    }

    /** Subconsulta del reservado activo por producto × almacén (reservas sin almacén cuentan para todos). */
    public static function reservedSql(): string
    {
        return "COALESCE((SELECT SUM(sr.quantity) FROM stock_reservations sr WHERE sr.product_id = s.product_id AND sr.status = 'activa'"
            . ' AND (sr.warehouse_id = s.warehouse_id OR sr.warehouse_id IS NULL)), 0)';
    }

    /**
     * Consulta base de la hoja: existencias con producto (no borrado) y almacén. Filtros: q (nombre o SKU), wh,
     * type / ref / per (sobre movimientos), ids.
     */
    public static function stockQuery(array $f = []): Builder
    {
        $hasReservations = \Illuminate\Support\Facades\Schema::hasTable('stock_reservations');
        $q = DB::table('warehouse_product_stock as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->join('warehouses as w', 'w.id', '=', 's.warehouse_id')
            ->whereNull('p.deleted_at')
            ->select([
                's.id', 's.warehouse_id', 's.product_id', 's.quantity', 's.updated_at',
                'p.name as product', 'p.sku', 'p.cost', 'p.reorder_point', 'p.stock_unit',
                'w.name as warehouse', 'w.is_active as wh_active',
            ])
            ->selectRaw(($hasReservations ? self::reservedSql() : '0') . ' as reserved')
            ->selectRaw('(SELECT MAX(m.created_at) FROM inventory_movements m WHERE m.warehouse_id = s.warehouse_id AND m.product_id = s.product_id) as last_at')
            ->selectRaw('(SELECT m.notes FROM inventory_movements m WHERE m.warehouse_id = s.warehouse_id AND m.product_id = s.product_id ORDER BY m.created_at DESC, m.id DESC LIMIT 1) as last_notes')
            ->selectRaw('(SELECT COUNT(*) FROM inventory_movements m WHERE m.warehouse_id = s.warehouse_id AND m.product_id = s.product_id) as movs');

        if (($t = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $t) . '%';
            $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.sku', 'like', $like));
        }
        if (! empty($f['wh'])) {
            $q->where('s.warehouse_id', (int) $f['wh']);
        }
        if (! empty($f['ids'])) {
            $q->whereIn('s.id', (array) $f['ids']);
        }
        $type = isset(self::TYPES[$f['type'] ?? '']) ? $f['type'] : null;
        $ref = isset(self::REFS[$f['ref'] ?? '']) ? $f['ref'] : null;
        $from = self::periodStart($f['per'] ?? null);
        if ($type || $ref || $from) {
            $q->whereExists(function ($sub) use ($type, $ref, $from) {
                $sub->from('inventory_movements as fm')->whereColumn('fm.warehouse_id', 's.warehouse_id')->whereColumn('fm.product_id', 's.product_id');
                self::applyMovementFilters($sub, 'fm', $type, $ref, $from);
            });
        }

        return $q;
    }

    public static function applyMovementFilters($q, string $alias, ?string $type, ?string $ref, ?Carbon $from): void
    {
        if ($type) {
            $q->where($alias . '.movement_type', $type);
        }
        if ($ref) {
            $class = self::REFS[$ref][1];
            $class === null ? $q->whereNull($alias . '.reference_type') : $q->where($alias . '.reference_type', $class);
        }
        if ($from) {
            $q->where($alias . '.created_at', '>=', $from);
        }
    }

    /** Fila de la hoja desde un registro de stockQuery(). */
    public static function row(object $r): array
    {
        $stock = (int) $r->quantity;
        $reserved = (float) $r->reserved;
        $free = max(0, $stock - (int) ceil($reserved));
        $code = self::code((int) $r->warehouse_id);

        return [
            'id' => (int) $r->id,
            'product_id' => (int) $r->product_id,
            'warehouse_id' => (int) $r->warehouse_id,
            'sku' => (string) ($r->sku ?? ''),
            'product' => (string) $r->product,
            'wh_code' => $code,
            'warehouse' => $code . ' · ' . $r->warehouse,
            'stock' => $stock,
            'reserved' => $reserved == (int) $reserved ? (int) $reserved : round($reserved, 2),
            'free' => $free,
            'quality' => 0,
            'blocked' => 0,
            'blank' => '',
            'last_at' => $r->last_at ? SapDate::dt($r->last_at) : '',
            'last_at_raw' => $r->last_at,
            'notes' => (string) ($r->last_notes ?? ''),
            'movs' => (int) $r->movs,
            'unit' => (string) ($r->stock_unit ?? ''),
            'url' => self::showUrl((int) $r->id),
        ];
    }

    /** Ligas del menú de fila (se calculan solo para la página visible: consultan el último documento). */
    public static function rowLinks(object|array $r): array
    {
        $r = (object) $r;
        $links = [
            'kardex' => self::showUrl((int) $r->id) . '?tab=kardex',
            'bulk' => route('admin.inventory.bulk-edit', ['warehouse_id' => $r->warehouse_id]),
            'warehouse' => Route::has('admin.warehouses-v2.show') ? route('admin.warehouses-v2.show', $r->warehouse_id) : null,
            'reference' => null,
        ];
        $last = DB::table('inventory_movements')->where('warehouse_id', $r->warehouse_id)->where('product_id', $r->product_id)
            ->whereNotNull('reference_type')->orderByDesc('created_at')->orderByDesc('id')->first(['reference_type', 'reference_id']);
        if ($last) {
            $links['reference'] = self::reference($last->reference_type, $last->reference_id)['url'];
        }

        return $links;
    }

    /** Documento de referencia: [label, folio, url]. */
    public static function reference(?string $class, $id): array
    {
        $label = self::refLabel($class);
        if (! $class || ! $id) {
            return ['label' => $label, 'folio' => '', 'url' => null];
        }
        $id = (int) $id;
        $folio = '#' . $id;
        $url = null;
        try {
            switch ($class) {
                case SalesOrderItem::class:
                    $item = SalesOrderItem::with('salesOrder')->find($id);
                    if ($item && $item->salesOrder) {
                        $folio = (string) ($item->salesOrder->order_number ?: '#' . $item->salesOrder->id);
                        $url = self::url('admin.sales-orders.show', $item->salesOrder->id);
                    }
                    break;
                case PurchaseOrder::class:
                    $po = PurchaseOrder::find($id);
                    $folio = $po ? (string) ($po->po_number ?: $folio) : $folio;
                    $url = self::url('admin.purchase-orders.show', $id);
                    break;
                case WarehouseTransfer::class:
                    $folio = (string) (WarehouseTransfer::whereKey($id)->value('number') ?: $folio);
                    $url = self::url('admin.warehouse-transfers.show', $id);
                    break;
                case StockCount::class:
                    $folio = (string) (StockCount::whereKey($id)->value('number') ?: $folio);
                    $url = self::url('admin.stock-counts.show', $id);
                    break;
                case ProductionOrder::class:
                    $folio = (string) (ProductionOrder::whereKey($id)->value('number') ?: $folio);
                    $url = self::url('admin.production-orders.show', $id);
                    break;
                case InventoryDocument::class:
                    $folio = (string) (InventoryDocument::whereKey($id)->value('number') ?: $folio);
                    $url = self::url('admin.inventory.docs.edit', $id);
                    break;
            }
        } catch (\Throwable $e) {
            // Referencia huérfana o modelo sin la columna: se muestra el id.
        }

        return ['label' => $label, 'folio' => $folio, 'url' => $url];
    }

    private static function url(string $name, $id): ?string
    {
        if (! Route::has($name)) {
            return null;
        }
        try {
            return route($name, $id);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Kárdex de un producto (opcional: un almacén): movimientos con saldo corrido por almacén, del más reciente al más
     * antiguo. El saldo parte de 0 y suma cada movimiento en orden cronológico (ajuste lleva su signo).
     */
    public static function kardex(int $productId, ?int $warehouseId = null, int $limit = 300): Collection
    {
        $q = DB::table('inventory_movements as m')
            ->leftJoin('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->leftJoin('inventory_logs as l', 'l.inventory_movement_id', '=', 'm.id')
            ->leftJoin('users as u', 'u.id', '=', 'l.performed_by_user_id')
            ->where('m.product_id', $productId)
            ->orderBy('m.created_at')->orderBy('m.id')
            ->select('m.*', 'w.name as warehouse', DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as user_name"));
        if ($warehouseId) {
            $q->where('m.warehouse_id', $warehouseId);
        }
        $bal = [];
        $rows = $q->get()->unique('id')->map(function ($m) use (&$bal) {
            $signed = self::signed($m->movement_type, (int) $m->quantity);
            $bal[$m->warehouse_id] = ($bal[$m->warehouse_id] ?? 0) + $signed;
            $ref = self::reference($m->reference_type, $m->reference_id);

            return [
                'id' => (int) $m->id,
                'date' => $m->created_at ? SapDate::dt($m->created_at) : '',
                'date_raw' => $m->created_at,
                'warehouse_id' => (int) $m->warehouse_id,
                'warehouse' => self::code((int) $m->warehouse_id) . ($m->warehouse ? ' · ' . $m->warehouse : ''),
                'type' => $m->movement_type,
                'type_label' => self::TYPES[$m->movement_type][0] ?? ucfirst((string) $m->movement_type),
                'tone' => self::TYPES[$m->movement_type][1] ?? 'neu',
                'qty' => $signed,
                'qty_label' => ($signed > 0 ? '+' : ($signed < 0 ? '−' : '')) . number_format(abs($signed)),
                'balance' => $bal[$m->warehouse_id],
                'ref_key' => self::refKey($m->reference_type),
                'ref_label' => $ref['label'],
                'ref_folio' => $ref['folio'],
                'ref_url' => $ref['url'],
                'notes' => (string) ($m->notes ?? ''),
                'user' => (string) ($m->user_name ?? ''),
            ];
        })->reverse()->values();

        return $limit ? $rows->take($limit)->values() : $rows;
    }

    /** Cantidad con signo: entrada +, salida −, ajuste con su signo guardado. */
    public static function signed(string $type, int $qty): int
    {
        return match ($type) {
            'entrada' => abs($qty),
            'salida' => -abs($qty),
            default => $qty,
        };
    }
}
