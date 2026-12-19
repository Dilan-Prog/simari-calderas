<?php

namespace App\Http\Controllers\Backend\InventoryV2;

use App\Http\Controllers\Controller;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Inventario v2 — ficha de existencias de un producto en un almacén (Logistica-inventory.dc.html, pantalla ficha).
 * Pestañas: General (Datos + Valor del inventario), Existencias (stock del producto por almacén), Kárdex
 * (movimientos con saldo; buscador de SKU con lupa) e Historial (bitácora inventory_logs). Solo lectura:
 * el stock cambia con «Crear documento de inventario» (admin.inventory.docs.create) o la «Edición masiva».
 */
class FichaController extends Controller
{
    public const TABS = [
        'general' => ['General', 'info'],
        'existencias' => ['Existencias', 'layers'],
        'kardex' => ['Kárdex', 'list'],
        'historial' => ['Historial', 'history'],
    ];

    public function show(Request $request, int $stock)
    {
        $row = InventoryCatalog::stockQuery(['ids' => [$stock]])->first();
        abort_unless($row, 404);
        $r = InventoryCatalog::row($row);
        $links = InventoryCatalog::rowLinks($r);

        $perWarehouse = InventoryCatalog::stockQuery([])->where('s.product_id', $r['product_id'])->orderBy('s.warehouse_id')->get()
            ->map(fn ($x) => InventoryCatalog::row($x));
        $kardex = InventoryCatalog::kardex($r['product_id']);
        $history = $this->history($r['product_id'], $r['warehouse_id']);

        $tab = (string) $request->query('tab', 'general');
        $activeTab = array_key_exists($tab, self::TABS) ? $tab : 'general';
        $cost = (float) ($row->cost ?? 0);

        return view('admin.inventory-v2.ficha.show', [
            'r' => $r,
            'row' => $row,
            'tabs' => self::TABS,
            'activeTab' => $activeTab,
            'links' => $links,
            'cost' => $cost,
            'value' => $cost * $r['stock'],
            'reorderPoint' => $row->reorder_point !== null ? (int) $row->reorder_point : null,
            'warehousesTable' => $this->warehousesTable($perWarehouse, $r['id']),
            'kardex' => $kardex,
            'kardexTable' => $this->kardexTable($kardex),
            'history' => $history,
            'canEdit' => $this->can('edit'),
            'canCreate' => $this->can('create'),
            'productUrl' => Route::has('admin.products-v2.show') ? $this->tryRoute('admin.products-v2.show', $r['product_id']) : null,
        ]);
    }

    /** Lupa del Kárdex: ir a la ficha de otro producto (mismo almacén si tiene existencias ahí, si no la primera). */
    public function go(Request $request): RedirectResponse
    {
        $productId = (int) $request->query('product_id');
        $wh = (int) $request->query('wh');
        $q = DB::table('warehouse_product_stock')->where('product_id', $productId);
        $id = (clone $q)->where('warehouse_id', $wh)->value('id') ?: $q->orderBy('warehouse_id')->value('id');
        if (! $id) {
            return redirect()->route('admin.inventory-v2.index')->with('error', 'Ese producto no tiene existencias registradas en ningún almacén.');
        }

        return redirect()->to(InventoryCatalog::showUrl((int) $id) . '?tab=' . (array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'kardex'));
    }

    /** Ayuda de valores F4 de productos con existencias (búsqueda en servidor por nombre o SKU). */
    public function f4Products(Request $request): JsonResponse
    {
        $t = trim((string) $request->query('q', ''));
        $q = DB::table('products as p')->whereNull('p.deleted_at')
            ->whereExists(fn ($s) => $s->from('warehouse_product_stock as s')->whereColumn('s.product_id', 'p.id'))
            ->orderBy('p.name')->limit(200);
        if ($t !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $t) . '%';
            $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.sku', 'like', $like));
        }
        $rows = $q->get(['p.id', 'p.name', 'p.sku', 'p.stock'])->map(fn ($p) => [
            'id' => (string) $p->id, 'label' => ($p->sku ? $p->sku . ' · ' : '') . $p->name, 'sku' => (string) $p->sku, 'name' => $p->name, 'stock' => (int) $p->stock,
        ])->values();

        return response()->json([
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU', 'width' => '140px'],
                ['key' => 'name', 'label' => 'Producto'],
                ['key' => 'stock', 'label' => 'Stock total', 'type' => 'number', 'width' => '100px'],
            ],
            'rows' => $rows,
            'serverSearch' => true,
        ]);
    }

    private function warehousesTable($rows, int $currentId): array
    {
        return [
            'id' => 'inv-warehouses',
            'title' => 'Stock por inventario',
            'meta' => count($rows) . ' ' . (count($rows) === 1 ? 'almacén' : 'almacenes') . ' · Σ ' . number_format($rows->sum('stock')),
            'columns' => [
                ['label' => 'INVENTARIO'],
                ['label' => 'STOCK', 'right' => true, 'type' => 'num'],
                ['label' => 'RESERVADO', 'right' => true, 'type' => 'num'],
                ['label' => 'LIBRE UTILIZACIÓN', 'right' => true, 'type' => 'num'],
                ['label' => 'CALIDAD', 'right' => true, 'type' => 'num'],
                ['label' => 'BLOQUEADO', 'right' => true, 'type' => 'num'],
            ],
            'rows' => $rows->map(fn ($x) => [
                'cells' => [
                    ['v' => $x['warehouse'], 'mono' => true, 'bold' => $x['id'] === $currentId],
                    ['v' => number_format($x['stock']), 'n' => $x['stock'], 'mono' => true],
                    ['v' => number_format((float) $x['reserved']), 'n' => $x['reserved'], 'mono' => true, 'muted' => ! $x['reserved']],
                    ['v' => number_format($x['free']), 'n' => $x['free'], 'mono' => true, 'bold' => true],
                    ['v' => '0', 'n' => 0, 'mono' => true, 'muted' => true],
                    ['v' => '0', 'n' => 0, 'mono' => true, 'muted' => true],
                ],
                'url' => $x['id'] === $currentId ? null : $x['url'],
            ])->values()->all(),
            'openLabel' => 'Abrir',
        ];
    }

    private function kardexTable($kardex): array
    {
        $cnt = fn ($t) => $kardex->where('type', $t)->count();

        return [
            'id' => 'inv-kardex',
            'title' => 'Movimientos del producto',
            'meta' => $kardex->count() . ' movimientos · ' . $cnt('entrada') . ' entradas · ' . $cnt('salida') . ' salidas · ' . $cnt('ajuste') . ' ajustes',
            'columns' => [
                ['label' => 'FECHA', 'type' => 'date'],
                ['label' => 'INVENTARIO'],
                ['label' => 'TIPO'],
                ['label' => 'CANTIDAD', 'right' => true, 'type' => 'num'],
                ['label' => 'SALDO', 'right' => true, 'type' => 'num'],
                ['label' => 'REFERENCIA'],
                ['label' => 'NOTAS'],
            ],
            'rows' => $kardex->map(fn ($m) => [
                'cells' => [
                    ['v' => $m['date'], 'mono' => true, 'sort' => (string) $m['date_raw']],
                    ['v' => $m['warehouse'], 'mono' => true],
                    ['v' => $m['type_label'], 'chip' => $m['tone']],
                    ['v' => $m['qty_label'], 'n' => $m['qty'], 'mono' => true, 'bold' => true],
                    ['v' => number_format($m['balance']), 'n' => $m['balance'], 'mono' => true],
                    ['v' => $m['ref_label'] . ($m['ref_folio'] ? ' ' . $m['ref_folio'] : ''), 'mono' => (bool) $m['ref_folio']],
                    ['v' => $m['notes'] ?: '—', 'muted' => ! $m['notes']],
                ],
                'url' => $m['ref_url'],
            ])->values()->all(),
            'openLabel' => 'Abrir documento',
        ];
    }

    /** Bitácora de los movimientos de este producto en este almacén (inventory_logs), más reciente primero. */
    private function history(int $productId, int $warehouseId): array
    {
        return DB::table('inventory_logs as l')
            ->join('inventory_movements as m', 'm.id', '=', 'l.inventory_movement_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.performed_by_user_id')
            ->where('m.product_id', $productId)->where('m.warehouse_id', $warehouseId)
            ->orderByDesc('l.created_at')->orderByDesc('l.id')->limit(100)
            ->get(['l.action', 'l.reason', 'l.created_at', DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as user_name"), 'm.movement_type', 'm.quantity', 'm.reference_type'])
            ->map(function ($l) {
                $signed = InventoryCatalog::signed((string) $l->movement_type, (int) $l->quantity);
                $tone = InventoryCatalog::TYPES[$l->movement_type][1] ?? 'neu';

                return [
                    'what' => (InventoryCatalog::TYPES[$l->movement_type][0] ?? ucfirst((string) $l->movement_type)) . ' '
                        . ($signed > 0 ? '+' : ($signed < 0 ? '−' : '')) . number_format(abs($signed))
                        . ' · ' . InventoryCatalog::refLabel($l->reference_type) . ($l->reason ? ' — ' . $l->reason : ''),
                    'who' => $l->user_name ?: 'Sistema',
                    'when_label' => SapDate::dt($l->created_at),
                    'dot' => ['ok' => '#16a34a', 'bad' => '#dc2626', 'warn' => '#d97706'][$tone] ?? '#9ca3af',
                ];
            })->all();
    }

    private function tryRoute(string $name, $id): ?string
    {
        try {
            return route($name, $id);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function can(string $action): bool
    {
        $u = auth()->user();

        return $u && $u->hasPermission('inventory', $action);
    }
}
