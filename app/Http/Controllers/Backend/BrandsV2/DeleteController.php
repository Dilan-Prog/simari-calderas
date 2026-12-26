<?php

namespace App\Http\Controllers\Backend\BrandsV2;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\CollectionRule;
use App\Models\MenuItem;
use App\Models\Products;
use App\Models\ShippingRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Marcas v2 — Eliminar (definitivo): no deja si tiene productos, avisa de lo que se queda sin efecto, pide escribir el
 * slug (una sola fila) y ofrece «Desactivar en su lugar».
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $brands = Brand::whereIn('id', $this->ids($request))->orderBy('name')->get();
        $one = $brands->count() === 1 ? $brands->first() : null;

        return response()->json([
            'items' => $brands->map(fn (Brand $b) => [
                'id' => $b->id,
                'label' => $b->name . ' · ' . $b->slug,
                'meta' => $b->is_active ? 'Activa' : 'Inactiva',
                'blockers' => $this->blockers($b),
                'warnings' => $this->warnings($b),
            ])->values(),
            'note' => 'Solo se puede borrar si ya no tiene productos asociados. Queda registrado en Auditoría.',
            'confirm' => $one?->slug,
            'alternative' => $one && $one->is_active ? [
                'label' => 'Desactivar en su lugar (deja de verse en la tienda y en el carrusel de marcas)', 'url' => route('admin.brands-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Marca desactivada: deja de verse en la tienda.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $brands = Brand::whereIn('id', $this->ids($request))->get();
        if ($brands->count() === 1 && mb_strtolower(trim((string) $request->input('confirm'))) !== mb_strtolower($brands->first()->slug)) {
            return response()->json(['message' => 'Escribe el slug «' . $brands->first()->slug . '» para confirmar.', 'errors' => ['confirm' => ['Escribe el slug para confirmar.']]], 422);
        }
        $deleted = [];
        $skipped = [];
        foreach ($brands as $b) {
            $why = $this->blockers($b);
            if ($why) {
                $skipped[] = ['id' => $b->id, 'label' => $b->name, 'reason' => $why[0]];

                continue;
            }
            DB::transaction(fn () => $b->delete());
            $deleted[] = $b->id;
        }
        if (! $deleted && $skipped) {
            return response()->json(['message' => $skipped[0]['label'] . ': ' . $skipped[0]['reason'] . '.', 'deleted' => [], 'skipped' => $skipped], 422);
        }
        $n = count($deleted);

        return response()->json(['ok' => true, 'deleted' => $deleted, 'skipped' => $skipped, 'message' => $n === 1 ? 'Marca eliminada.' : $n . ' marcas eliminadas.']);
    }

    private function blockers(Brand $b): array
    {
        $n = $b->products()->count();

        return $n ? [self::n($n, 'producto asociado', 'productos asociados') . ': primero cámbialos de marca en Productos'] : [];
    }

    private function warnings(Brand $b): array
    {
        $out = [];
        $trash = Products::onlyTrashed()->where('brand_id', $b->id)->count();
        if ($trash) {
            $out[] = self::n($trash, 'producto de la papelera se queda', 'productos de la papelera se quedan') . ' sin marca';
        }
        $rules = CollectionRule::where('field', 'brand_id')->where('value', (string) $b->id)->distinct()->count('collection_id');
        if ($rules) {
            $out[] = self::n($rules, 'colección automática filtra', 'colecciones automáticas filtran') . ' por esta marca: esa regla quedaría sin efecto';
        }
        if (ShippingRule::where('brand_id', $b->id)->exists()) {
            $out[] = 'Su regla de envío por marca se borra con ella';
        }
        $links = MenuItem::where('linked_entity_type', 'brand')->where('linked_entity_id', $b->id)->count();
        if ($links) {
            $out[] = self::n($links, 'enlace del menú apunta', 'enlaces del menú apuntan') . ' a esta marca: cámbialo en Menús';
        }
        $out[] = 'Deja de salir en los carruseles y filtros de marcas de la tienda';

        return $out;
    }

    private static function n(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
