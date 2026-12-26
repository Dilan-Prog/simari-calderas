<?php

namespace App\Http\Controllers\Backend\CategoriesV2;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategoryFilterGroup;
use App\Models\CategorySection;
use App\Models\CollectionRule;
use App\Models\Products;
use App\Models\ShippingRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Categorías v2 — Eliminar (definitivo). No deja si tiene subcategorías o productos que la usan como principal (la base de
 * datos lo impide: el clásico tronaba con un error genérico), avisa de lo que se borra con ella, pide escribir el slug
 * (una sola fila) y ofrece «Desactivar en su lugar».
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $cats = Category::whereIn('id', $this->ids($request))->orderBy('name')->get();
        $one = $cats->count() === 1 ? $cats->first() : null;

        return response()->json([
            'items' => $cats->map(fn (Category $c) => [
                'id' => $c->id,
                'label' => $c->name . ' · /catalogo/' . $c->slug,
                'meta' => $c->is_active ? 'Activa' : 'Inactiva',
                'blockers' => $this->blockers($c),
                'warnings' => $this->warnings($c),
            ])->values(),
            'note' => 'Solo se puede borrar si no tiene subcategorías ni productos que la usen como categoría principal. Queda registrado en Auditoría.',
            'confirm' => $one?->slug,
            'alternative' => $one && $one->is_active ? [
                'label' => 'Desactivar en su lugar (queda oculta en la tienda)', 'url' => route('admin.categories-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Categoría desactivada: queda oculta en la tienda.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $cats = Category::whereIn('id', $this->ids($request))->get();
        if ($cats->count() === 1 && mb_strtolower(trim((string) $request->input('confirm'))) !== mb_strtolower($cats->first()->slug)) {
            return response()->json(['message' => 'Escribe el slug «' . $cats->first()->slug . '» para confirmar.', 'errors' => ['confirm' => ['Escribe el slug para confirmar.']]], 422);
        }
        $deleted = [];
        $skipped = [];
        // De la ruta más larga a la más corta: si se eligen una categoría y todas sus hijas, primero se van las hijas.
        foreach ($cats->sortByDesc(fn ($c) => substr_count($c->slug, '/')) as $c) {
            $why = $this->blockers($c);
            if ($why) {
                $skipped[] = ['id' => $c->id, 'label' => $c->name, 'reason' => $why[0]];

                continue;
            }
            DB::transaction(fn () => $c->delete());
            $deleted[] = $c->id;
        }
        if (! $deleted && $skipped) {
            return response()->json(['message' => $skipped[0]['label'] . ': ' . $skipped[0]['reason'] . '.', 'deleted' => [], 'skipped' => $skipped], 422);
        }
        $n = count($deleted);

        return response()->json(['ok' => true, 'deleted' => $deleted, 'skipped' => $skipped, 'message' => $n === 1 ? 'Categoría eliminada.' : $n . ' categorías eliminadas.']);
    }

    private function blockers(Category $c): array
    {
        $out = [];
        $subs = $c->children()->orderBy('sort_order')->pluck('name');
        if ($subs->isNotEmpty()) {
            $out[] = self::n($subs->count(), 'subcategoría', 'subcategorías') . ' (' . $subs->take(3)->implode(', ') . ($subs->count() > 3 ? '…' : '') . '): primero muévelas o elimínalas';
        }
        $prods = Products::withTrashed()->where('category_id', $c->id)->count();
        $trash = $prods ? Products::onlyTrashed()->where('category_id', $c->id)->count() : 0;
        if ($prods) {
            $out[] = self::n($prods, 'producto la tiene', 'productos la tienen') . ' como categoría principal' . ($trash ? ' (' . $trash . ' en la papelera)' : '') . ': cámbialos de categoría en Productos';
        }

        return $out;
    }

    private function warnings(Category $c): array
    {
        $out = [];
        $extra = DB::table('product_category_map')->where('category_id', $c->id)->count();
        if ($extra) {
            $out[] = self::n($extra, 'producto la tiene', 'productos la tienen') . ' como categoría adicional: solo se les quita la asignación';
        }
        $groups = CategoryFilterGroup::where('category_id', $c->id)->count();
        if ($groups) {
            $out[] = self::n($groups, 'grupo', 'grupos') . ' de filtros técnicos se ' . ($groups === 1 ? 'borra' : 'borran') . ' con ella';
        }
        $blocks = CategorySection::where('category_id', $c->id)->count();
        if ($blocks) {
            $out[] = self::n($blocks, 'bloque', 'bloques') . ' del editor en vivo se ' . ($blocks === 1 ? 'borra' : 'borran') . ' con ella';
        }
        if (ShippingRule::where('category_id', $c->id)->exists()) {
            $out[] = 'Su regla de envío por categoría se borra con ella';
        }
        $rules = CollectionRule::where('field', 'category_id')->where('value', (string) $c->id)->distinct()->count('collection_id');
        if ($rules) {
            $out[] = self::n($rules, 'colección automática filtra', 'colecciones automáticas filtran') . ' por esta categoría: esa regla quedaría sin efecto';
        }
        $out[] = '/catalogo/' . $c->slug . ' dejará de existir (404) y el menú de Categorías ya no la mostrará';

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
