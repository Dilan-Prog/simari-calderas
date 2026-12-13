<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Products;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Productos v2 (vista SAP) — apoyo del diálogo «Editar en lote».
 *
 * El diálogo calcula en el navegador el valor final de cada producto (Fijar, +%, −%, +$,
 * Agregar/Quitar/Reemplazar etiquetas…) y lo guarda con el editor en lote que ya existe
 * (`admin.products.bulk.save`), así que este controller solo:
 *  - entrega los valores actuales de los productos elegidos (`bulkValues`), y
 *  - aplica las categorías adicionales en modo Agregar / Quitar / Reemplazar
 *    (`bulkCategories`; el endpoint clásico solo agrega o quita).
 */
class BulkController extends Controller
{
    /** Tope de productos por lote: el diálogo arma todos los cambios en una sola petición. */
    public const MAX_IDS = 500;

    public function bulkValues(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1|max:' . self::MAX_IDS,
            'ids.*' => 'integer',
        ], [
            'ids.max' => 'Máximo ' . self::MAX_IDS . ' productos por lote.',
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $hasMaterialType = Schema::hasColumn('products', 'material_type_id');

        $products = Products::query()
            ->whereIn('id', $ids)
            ->with([
                'brand:id,name',
                'category:id,name,parent_id',
                'additionalCategories:id,name',
                'suppliers' => fn ($q) => $q->select('suppliers.id', 'suppliers.company_name'),
            ])
            ->orderBy('sku')
            ->get();

        $materialTypes = $hasMaterialType && Schema::hasTable('material_types')
            ? DB::table('material_types')->get(['id', 'code', 'name'])->keyBy('id')
            : collect();

        $rows = $products->map(function (Products $p) use ($hasMaterialType, $materialTypes) {
            $primary = $p->suppliers->first(fn ($s) => (bool) ($s->pivot->is_primary ?? false));
            $mtId = $hasMaterialType ? $p->material_type_id : null;
            $mt = $mtId ? ($materialTypes[$mtId] ?? null) : null;

            return [
                'id'                    => $p->id,
                'sku'                   => $p->sku,
                'name'                  => $p->name,
                'material_type_id'      => $mtId,
                'material_type_label'   => $mt ? ($mt->code . ' · ' . $mt->name) : null,
                'brand_id'              => $p->brand_id,
                'brand_label'           => $p->brand?->name,
                'category_id'           => $p->category_id,
                'category_label'        => $p->category?->name,
                'additional_categories' => $p->additionalCategories->map(fn ($c) => ['id' => $c->id, 'label' => $c->name])->values(),
                'tags'                  => array_values(array_filter((array) ($p->tags ?? []), fn ($t) => is_string($t) && $t !== '')),
                'supplier_id'           => $primary?->id,
                'supplier_label'        => $primary?->company_name,
                'currency'              => $p->currency ?: 'MXN',
                'price'                 => $p->price !== null ? (float) $p->price : null,
                'cost'                  => $p->cost !== null ? (float) $p->cost : null,
                'price_includes_tax'    => (bool) $p->price_includes_tax,
                'stock_unit'            => $p->stock_unit ?: 'pieza',
                'availability'          => $p->availability ?: 'available',
                'lead_time_text'        => $p->lead_time_text,
                'is_active'             => (bool) $p->is_active,
                'publish_on_website'    => (bool) $p->publish_on_website,
                'show_in_merchant_center' => (bool) $p->show_in_merchant_center,
                'is_featured'           => (bool) $p->is_featured,
                'is_new'                => (bool) $p->is_new,
                'is_recommended'        => (bool) $p->is_recommended,
                'accepts_msi'           => (bool) $p->accepts_msi,
            ];
        })->values();

        return response()->json([
            'products'        => $rows,
            'missing'         => array_values(array_diff($ids, $products->pluck('id')->all())),
            'iva_rate'        => (float) (\App\Models\Setting::get('ecommerce.iva_rate', 16) ?: 16),
            'material_types'  => $hasMaterialType,
        ]);
    }

    /**
     * Categorías adicionales en lote. Reemplazar deja exactamente las elegidas (sync);
     * la categoría principal de cada producto nunca queda como adicional
     * (`Products::syncAdditionalCategories` ya la excluye).
     */
    public function bulkCategories(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids'            => 'required|array|min:1|max:' . self::MAX_IDS,
            'ids.*'          => 'integer|exists:products,id',
            'category_ids'   => 'nullable|array',
            'category_ids.*' => 'integer|exists:product_categories,id',
            'mode'           => 'required|in:add,remove,replace',
        ]);

        $mode = $data['mode'];
        $categoryIds = array_values(array_unique(array_map('intval', $data['category_ids'] ?? [])));
        if ($mode !== 'replace' && !$categoryIds) {
            return response()->json(['message' => 'Elige al menos una categoría.', 'errors' => ['category_ids' => ['Elige al menos una categoría.']]], 422);
        }

        $changed = 0;
        $skippedPrincipal = 0;

        DB::transaction(function () use ($data, $mode, $categoryIds, &$changed, &$skippedPrincipal) {
            $products = Products::whereIn('id', $data['ids'])->with('additionalCategories:id')->get();
            foreach ($products as $p) {
                $current = $p->additionalCategories->pluck('id')->map(fn ($v) => (int) $v)->all();
                if (in_array((int) $p->category_id, $categoryIds, true) && $mode !== 'remove') {
                    $skippedPrincipal++;
                }
                $final = match ($mode) {
                    'add'     => array_values(array_unique(array_merge($current, $categoryIds))),
                    'remove'  => array_values(array_diff($current, $categoryIds)),
                    'replace' => $categoryIds,
                };
                $finalClean = array_values(array_filter($final, fn ($id) => $id !== (int) $p->category_id));
                sort($finalClean);
                $sortedCurrent = $current;
                sort($sortedCurrent);
                if ($finalClean === $sortedCurrent) {
                    continue;
                }
                $p->syncAdditionalCategories($finalClean);
                $changed++;
            }
        });

        return response()->json([
            'ok'                => true,
            'changed'           => $changed,
            'skipped_principal' => $skippedPrincipal,
        ]);
    }
}
