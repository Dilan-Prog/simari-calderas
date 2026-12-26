<?php

namespace App\Http\Controllers\Backend\CategoriesV2;

use App\Models\Category;
use App\Models\Products;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Árbol de categorías en el orden del catálogo (orden, nombre) con su nivel, su ruta y sus padres posibles. Una sola
 * consulta: lo usan la hoja, la ficha y «Mover a otra categoría padre».
 */
class CategoryTree
{
    public const MAX_LEVEL = 3;

    public const LEVELS = [1 => ['Principal', 'brand'], 2 => ['Subcategoría', 'info'], 3 => ['Hija', 'neu']];

    /** @return Collection<int, object{cat: Category, level: int, path: string, parent: ?Category}> por id, padres antes que hijas */
    public static function all(): Collection
    {
        $cats = Category::orderBy('sort_order')->orderBy('name')->get();
        $byParent = $cats->groupBy(fn ($c) => (int) $c->parent_id);
        $ids = $cats->keyBy('id');
        $out = collect();
        $walk = function (Category $c, int $level, string $prefix) use (&$walk, $byParent, $ids, $out) {
            if ($out->has($c->id)) {
                return;
            }
            $path = $prefix . $c->name;
            $out->put($c->id, (object) ['cat' => $c, 'level' => $level, 'path' => $path, 'parent' => $ids->get($c->parent_id)]);
            foreach ($byParent->get($c->id, collect()) as $child) {
                $walk($child, $level + 1, $path . ' › ');
            }
        };
        foreach ($cats as $c) {
            if (! $c->parent_id || ! $ids->has($c->parent_id)) {
                $walk($c, 1, '');
            }
        }

        return $out;
    }

    /** Ids de la categoría y todo lo que cuelga de ella. */
    public static function subtree(Collection $tree, int $id): array
    {
        $ids = [$id];
        foreach ($tree as $key => $n) { // padres antes que hijas: basta una pasada
            if ($n->cat->parent_id && in_array((int) $n->cat->parent_id, $ids, true)) {
                $ids[] = (int) $key;
            }
        }

        return $ids;
    }

    /** Niveles que ocupa la categoría hacia abajo, contándose (1 = sin subcategorías). */
    public static function height(Collection $tree, int $id): int
    {
        $base = $tree[$id]->level ?? 1;

        return max(array_map(fn ($i) => $tree[$i]->level, array_filter(self::subtree($tree, $id), fn ($i) => $tree->has($i))) ?: [$base]) - $base + 1;
    }

    /** Por qué no puede colgar de ese padre, o null si sí puede. $id = null al crear. */
    public static function parentError(Collection $tree, ?int $id, int $parentId): ?string
    {
        $parent = $tree->get($parentId);
        if (! $parent) {
            return 'La categoría padre ya no existe.';
        }
        if ($id && in_array($parentId, self::subtree($tree, $id), true)) {
            return 'La categoría padre no puede ser ella misma ni una de sus subcategorías.';
        }
        if ($parent->level + ($id ? self::height($tree, $id) : 1) > self::MAX_LEVEL) {
            return $id && self::height($tree, $id) > 1
                ? 'Con sus subcategorías quedarían más de 3 niveles bajo «' . $parent->cat->name . '».'
                : '«' . $parent->cat->name . '» ya es una categoría hija: el catálogo admite 3 niveles.';
        }

        return null;
    }

    /** Productos por categoría (principal o adicional, sin repetir ni contar la papelera). @return array<int,int> */
    public static function productCounts(): array
    {
        $main = Products::whereNotNull('category_id')->selectRaw('category_id, count(*) as c')->groupBy('category_id')->pluck('c', 'category_id');
        $extra = DB::table('product_category_map as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->whereNull('p.deleted_at')->whereColumn('p.category_id', '<>', 'm.category_id')
            ->selectRaw('m.category_id, count(*) as c')->groupBy('m.category_id')->pluck('c', 'm.category_id');
        $out = $main->map(fn ($c) => (int) $c)->all();
        foreach ($extra as $id => $c) {
            $out[$id] = ($out[$id] ?? 0) + (int) $c;
        }

        return $out;
    }
}
