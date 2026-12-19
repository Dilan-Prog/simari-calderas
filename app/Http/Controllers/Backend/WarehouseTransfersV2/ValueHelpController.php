<?php

namespace App\Http\Controllers\Backend\WarehouseTransfersV2;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Models\WarehouseProductStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ayuda de valores F4 (lupa) de las partidas del traspaso: productos activos con su saldo en el almacén origen.
 * Catálogo grande → búsqueda del lado del servidor (?q= por SKU o nombre). ?warehouse_id = almacén origen.
 */
class ValueHelpController extends Controller
{
    public function products(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $warehouseId = (int) $request->input('warehouse_id');
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';

        $products = Products::where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('sku', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderBy('sku')->limit(200)->get(['id', 'sku', 'name']);
        $bal = $warehouseId ? WarehouseProductStock::where('warehouse_id', $warehouseId)->whereIn('product_id', $products->pluck('id'))
            ->pluck('quantity', 'product_id') : collect();

        return response()->json([
            'columns' => [
                ['key' => 'sku', 'label' => 'SKU'],
                ['key' => 'name', 'label' => 'Descripción'],
                ['key' => 'available', 'label' => 'Disponible en origen', 'right' => true],
            ],
            'rows' => $products->map(fn ($p) => [
                'id' => (string) $p->id, 'label' => trim($p->sku . ' · ' . $p->name, ' ·'), 'sku' => (string) $p->sku, 'name' => (string) $p->name,
                'available' => (int) ($bal[$p->id] ?? 0),
            ])->values(),
            'serverSearch' => true,
        ]);
    }
}
