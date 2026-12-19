<?php

namespace App\Http\Controllers\Backend\WarehousesV2;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Almacenes v2 — Ficha Ver / Crear / Editar (Logistica-inventory--warehouses.dc.html). Pestañas: General
 * (Nombre, Ubicación y Estado), Ubicaciones (warehouse_locations, solo lectura: se administran en Inventario ›
 * Ubicaciones), Existencias (productos con saldo ≠ 0) e Historial (Auditoría). Guarda con las mismas reglas que
 * InventoryController::warehousesStore / warehousesUpdate (nombre único, máx. 100; ubicación máx. 255).
 */
class FichaController extends Controller
{
    public const TABS = [
        'general' => ['General', 'info'],
        'ubicaciones' => ['Ubicaciones', 'layers'],
        'existencias' => ['Existencias', 'box'],
        'historial' => ['Historial', 'history'],
    ];

    public function create(Request $request)
    {
        $w = new Warehouse(['name' => '', 'location' => '', 'is_active' => true]);
        $note = null;
        if ($request->filled('copiar') && ($src = Warehouse::find((int) $request->query('copiar')))) {
            // M.copy del diseño: nombre + « (copia)» e inactivo; la ubicación se conserva.
            $w->name = $src->name . ' (copia)';
            $w->location = $src->location;
            $w->is_active = false;
            $note = 'Copia de «' . $src->name . '»: nace inactiva y sin stock ni ubicaciones.';
        }

        return $this->page($w, 'crear', $note, $request);
    }

    public function show(Request $request, Warehouse $warehouse)
    {
        return $this->page($warehouse, 'ver', null, $request);
    }

    public function edit(Request $request, Warehouse $warehouse)
    {
        return $this->page($warehouse, 'editar', null, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $w = new Warehouse();
        $w->name = $data['name'];
        $w->location = $data['location'];
        $w->is_active = $data['is_active'] ?? true;
        // $timestamps=false en el modelo: created_at a mano, igual que InventoryController::warehousesStore.
        $w->created_at = now();
        $w->save();

        return response()->json([
            'ok' => true, 'id' => $w->id, 'name' => $w->name, 'label' => $w->label,
            'url' => WarehouseCatalog::showUrl($w->id),
            'edit_url' => WarehouseCatalog::showUrl($w->id) . '/editar',
            'message' => 'Se creó el almacén «' . $w->label . '»',
        ]);
    }

    public function update(Request $request, Warehouse $warehouse): JsonResponse
    {
        $data = $this->validated($request, $warehouse);
        $warehouse->name = $data['name'];
        $warehouse->location = $data['location'];
        if ($data['is_active'] !== null) {
            $warehouse->is_active = $data['is_active'];
        }
        $warehouse->save();

        return response()->json([
            'ok' => true, 'id' => $warehouse->id, 'name' => $warehouse->name, 'label' => $warehouse->label,
            'url' => WarehouseCatalog::showUrl($warehouse->id),
            'message' => 'Se guardó el almacén «' . $warehouse->label . '»',
        ]);
    }

    public function history(Warehouse $warehouse): JsonResponse
    {
        return response()->json(['items' => WarehouseCatalog::history($warehouse)]);
    }

    /** Validación del diseño (M.validate) con los mensajes en español. */
    private function validated(Request $request, ?Warehouse $current = null): array
    {
        $v = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre admite máximo 100 caracteres.',
            'location.max' => 'La ubicación admite máximo 255 caracteres.',
            'is_active.boolean' => 'Elige Activo o Inactivo.',
        ]);
        $data = $v->validate();
        $name = trim((string) $data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'El nombre es obligatorio.']);
        }
        if (WarehouseCatalog::nameTaken($name, $current?->id)) {
            throw ValidationException::withMessages(['name' => 'Ya existe un almacén llamado «' . $name . '».']);
        }
        $loc = trim((string) ($data['location'] ?? ''));

        return [
            'name' => $name,
            'location' => $loc !== '' ? $loc : null,
            'is_active' => $request->has('is_active') && $data['is_active'] !== null ? (bool) $data['is_active'] : null,
        ];
    }

    // ── Página ────────────────────────────────────────────────────────────────

    private function page(Warehouse $w, string $mode, ?string $note, Request $request)
    {
        $exists = $w->exists;
        $stats = $exists ? WarehouseCatalog::stats([$w->id])[$w->id] : ['movs' => 0, 'locs' => 0, 'skus' => 0, 'trans' => 0, 'counts' => 0, 'docs' => 0, 'transfers' => 0, 'balances' => 0];

        $activeTab = (string) $request->query('tab', 'general');
        if (! isset(self::TABS[$activeTab])) {
            $activeTab = 'general';
        }
        $user = auth()->user();

        return view('admin.warehouses-v2.ficha.show', [
            'warehouse' => $w,
            'mode' => $mode,
            'tabs' => self::TABS,
            'activeTab' => $activeTab,
            'stats' => $stats,
            'note' => $note,
            'created' => $exists && $w->created_at ? SapDate::d($w->created_at) : 'Al guardar',
            'locationsTable' => $this->locationsTable($w),
            'stockTable' => $this->stockTable($w),
            'historyItems' => $exists ? WarehouseCatalog::history($w) : [],
            'links' => $exists ? WarehouseCatalog::rowLinks($w->id) : [],
            'canEdit' => $user && $user->hasPermission('inventory', 'edit'),
            'canCreate' => $user && $user->hasPermission('inventory', 'create'),
            'canDelete' => $user && $user->hasPermission('inventory', 'delete'),
        ]);
    }

    /** Pestaña Ubicaciones: CÓDIGO · NOMBRE · SALDOS · ESTADO (solo lectura). */
    private function locationsTable(Warehouse $w): array
    {
        $rows = [];
        if ($w->exists) {
            $locs = DB::table('warehouse_locations as l')
                ->leftJoin('warehouse_product_stock as s', 's.location_id', '=', 'l.id')
                ->where('l.warehouse_id', $w->id)
                ->groupBy('l.id', 'l.code', 'l.name', 'l.is_active')
                ->orderBy('l.code')
                ->get(['l.id', 'l.code', 'l.name', 'l.is_active', DB::raw('COUNT(s.id) as balances')]);
            $url = \Illuminate\Support\Facades\Route::has('admin.warehouse-locations.index') ? route('admin.warehouse-locations.index', ['warehouse_id' => $w->id]) : null;
            foreach ($locs as $l) {
                $rows[] = ['cells' => [
                    ['v' => $l->code, 'mono' => true, 'bold' => true],
                    ['v' => $l->name ?: '—', 'muted' => ! $l->name],
                    ['v' => (string) (int) $l->balances, 'n' => (int) $l->balances],
                    ['v' => $l->is_active ? 'Activa' : 'Inactiva', 'chip' => $l->is_active ? 'ok' : 'neu'],
                ], 'url' => $url];
            }
        }

        return [
            'id' => 'ubicaciones',
            'title' => 'Ubicaciones de ' . ($w->name ?: 'el almacén'),
            'meta' => 'Pasillo / rack / nivel · se asignan a cada saldo producto × almacén',
            'openLabel' => 'las ubicaciones',
            'footTotals' => false,
            'columns' => [['label' => 'CÓDIGO'], ['label' => 'NOMBRE'], ['label' => 'SALDOS', 'right' => true, 'type' => 'number'], ['label' => 'ESTADO']],
            'rows' => $rows,
        ];
    }

    /** Pestaña Existencias: productos con saldo ≠ 0 (PRODUCTO · SKU · UBICACIÓN · STOCK). */
    private function stockTable(Warehouse $w): array
    {
        $rows = [];
        if ($w->exists) {
            $q = DB::table('warehouse_product_stock as s')
                ->join('products as p', 'p.id', '=', 's.product_id')
                ->leftJoin('warehouse_locations as l', 'l.id', '=', 's.location_id')
                ->where('s.warehouse_id', $w->id)
                ->where('s.quantity', '!=', 0)
                ->orderBy('p.name')
                ->limit(1000)
                ->get(['s.id', 'p.name', 'p.sku', 'l.code as loc', 's.quantity']);
            $inv = \Illuminate\Support\Facades\Route::has('admin.inventory-v2.show');
            foreach ($q as $r) {
                $rows[] = ['cells' => [
                    ['v' => $r->name, 'bold' => true],
                    ['v' => (string) $r->sku, 'mono' => true],
                    $r->loc ? ['v' => $r->loc, 'mono' => true] : ['v' => '—', 'muted' => true],
                    ['v' => number_format((int) $r->quantity), 'n' => (int) $r->quantity],
                ], 'url' => $inv ? route('admin.inventory-v2.show', $r->id) : null];
            }
        }

        return [
            'id' => 'existencias',
            'title' => 'Productos con stock',
            'meta' => count($rows) . ' ' . (count($rows) === 1 ? 'producto' : 'productos') . ' con saldo distinto de 0',
            'openLabel' => 'la existencia',
            'footTotals' => false,
            'columns' => [['label' => 'PRODUCTO'], ['label' => 'SKU'], ['label' => 'UBICACIÓN'], ['label' => 'STOCK', 'right' => true, 'type' => 'number']],
            'rows' => $rows,
        ];
    }
}
