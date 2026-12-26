<?php

namespace App\Http\Controllers\Backend\CollectionsV2;

use App\Models\Collection;
use App\Models\Products;
use Illuminate\Support\Facades\Cache;

/**
 * Cuántos productos tiene cada colección. Manual: los elegidos. Automática: los que cumplen sus condiciones y se ven en la
 * tienda (Collection::productsQuery, la misma consulta de la página pública), en caché hasta que cambien sus condiciones
 * o los productos.
 */
class ProductCount
{
    /** @return array<int,int> id de colección => productos ($collections con withCount('manualProducts') y relaciones cargadas) */
    public static function for(iterable $collections): array
    {
        $stamp = null;
        $out = [];
        foreach ($collections as $c) {
            if ($c->type === 'manual') {
                $out[$c->id] = (int) ($c->manual_products_count ?? $c->manualProducts()->count());

                continue;
            }
            $stamp ??= Products::query()->max('updated_at') . '|' . Products::query()->count();
            $key = 'collections-v2.count.' . md5(json_encode([$stamp, $c->id, $c->match_type, $c->conditionGroups(), $c->includedProductIds(), $c->excludedProductIds()]));
            $out[$c->id] = (int) Cache::remember($key, 900, fn () => $c->productsQuery()->toBase()->getCountForPagination());
        }

        return $out;
    }

    /** Relaciones que usa for() para no consultar por fila. */
    public static function relations(): array
    {
        return array_merge(['rules'], Collection::supportsRuleGroups() ? ['ruleGroups'] : [], Collection::supportsProductOverrides() ? ['productOverrides'] : []);
    }
}
