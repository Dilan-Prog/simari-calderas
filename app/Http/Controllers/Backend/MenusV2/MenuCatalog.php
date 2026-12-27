<?php

namespace App\Http\Controllers\Backend\MenusV2;

use App\Http\Controllers\Backend\CategoriesV2\CategoryTree;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Collection as Coll;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Products;
use App\Models\ServicePage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Menús v2 — catálogos y reglas que comparten la hoja, la ficha y los elementos: ubicaciones, tipos de destino reales,
 * árbol de dos niveles, URL resuelta por lote (igual que MenuItem::getResolvedUrlAttribute) y qué muestra el sitio.
 *
 * Qué usa el sitio (ShopMegaMenuComposer / ShopFooterComposer, sin caché: se leen en cada visita):
 *  - header-main: solo el PRIMER menú activo, y solo sus elementos raíz.
 *  - footer: cada menú activo es una columna y su NOMBRE es el título; aquí sí se ven los subelementos.
 *  - header-servicios: no se usa; el mega-menú Servicios se arma con las Páginas de servicio.
 */
class MenuCatalog
{
    public const LOCATIONS = [
        'header-main' => 'Encabezado — Enlace principal',
        'header-servicios' => 'Encabezado — Mega-menú Servicios',
        'footer' => 'Pie de página — Columna',
    ];

    public const TYPES = [
        'custom_url' => ['URL personalizada', 'neu'],
        'category' => ['Categoría', 'brand'],
        'collection' => ['Colección', 'info'],
        'brand' => ['Marca', 'info'],
        'product' => ['Producto', 'info'],
        'service_page' => ['Página de servicio', 'ok'],
        'static_page' => ['Página estática', 'neu'],
    ];

    public const ENTITIES = [
        'category' => Category::class,
        'collection' => Coll::class,
        'brand' => Brand::class,
        'product' => Products::class,
        'service_page' => ServicePage::class,
    ];

    /** Nombre de ruta => texto (las mismas tres del MenuController clásico). */
    public const STATIC_PAGES = [
        'privacy-notice' => 'Aviso de privacidad',
        'terms-of-service' => 'Términos y condiciones',
        'return-policy' => 'Política de devoluciones',
    ];

    public const TARGETS = ['_self' => 'Misma pestaña', '_blank' => 'Nueva pestaña'];

    public static function location(?string $key): string
    {
        return self::LOCATIONS[$key] ?? (string) $key;
    }

    /** Los elementos de antes (sin linked_entity_type) son URL personalizada, como los trata el sitio. */
    public static function type(MenuItem $i): string
    {
        return isset(self::TYPES[$i->linked_entity_type]) ? $i->linked_entity_type : 'custom_url';
    }

    /** El menú que hoy pinta el encabezado (misma consulta que ShopMegaMenuComposer). */
    public static function siteHeaderId(): ?int
    {
        return Menu::where('location', 'header-main')->where('is_active', true)->first()?->id;
    }

    /** Por qué el menú no se ve en el sitio, o null si se ve. */
    public static function hiddenReason(Menu $m): ?string
    {
        if (! $m->is_active) {
            return 'Está inactivo: el sitio no lo muestra.';
        }
        if ($m->location === 'header-servicios') {
            return 'El mega-menú Servicios se arma solo con las Páginas de servicio: un menú con esta ubicación no se muestra en el sitio.';
        }
        if ($m->location === 'header-main' && ($id = self::siteHeaderId()) !== $m->id) {
            return 'Hay otro menú activo en el encabezado («' . Menu::whereKey($id)->value('name') . '») y el sitio solo usa el primero.';
        }

        return null;
    }

    /** Por qué el elemento no se ve en el sitio, o null si se ve. */
    public static function itemHiddenReason(Menu $m, MenuItem $i): ?string
    {
        if (! $i->is_active) {
            return 'El elemento está inactivo.';
        }
        if ($i->parent_id) {
            if ($m->location === 'header-main') {
                return 'El encabezado solo muestra los elementos raíz: los subelementos no salen.';
            }
            if (! MenuItem::whereKey($i->parent_id)->value('is_active')) {
                return 'Su elemento padre está inactivo.';
            }
        }

        return self::hiddenReason($m);
    }

    /**
     * Elementos en el orden del sitio: cada raíz seguida de los suyos.
     *
     * @return Collection<int, object{item: MenuItem, level: int, pos: int, parent: ?MenuItem, kids: int}> por id
     */
    public static function tree(Menu $m): Collection
    {
        $items = $m->items()->orderBy('sort_order')->orderBy('id')->get();
        $ids = $items->keyBy('id');
        $byParent = $items->groupBy(fn (MenuItem $i) => $ids->has($i->parent_id) ? $i->parent_id : 0);
        $out = collect();
        $walk = function (int $parent, int $level) use (&$walk, $byParent, $ids, $out) {
            foreach ($byParent->get($parent, collect())->values() as $n => $i) {
                if ($out->has($i->id)) {
                    continue;
                }
                $out->put($i->id, (object) ['item' => $i, 'level' => $level, 'pos' => $n + 1, 'parent' => $ids->get($parent), 'kids' => $byParent->get($i->id, collect())->count()]);
                $walk($i->id, $level + 1);
            }
        };
        $walk(0, 0);
        // Datos viejos con un ciclo: no cuelgan de ninguna raíz, pero tienen que verse para poder corregirlos.
        foreach ($items->reject(fn (MenuItem $i) => $out->has($i->id)) as $i) {
            if (! $out->has($i->id)) {
                $out->put($i->id, (object) ['item' => $i, 'level' => 0, 'pos' => 1, 'parent' => null, 'kids' => $byParent->get($i->id, collect())->count()]);
                $walk($i->id, 1);
            }
        }

        return $out;
    }

    /**
     * URL, nombre y problema del destino de cada elemento, con una consulta por tipo.
     *
     * @param  iterable<MenuItem>  $items
     * @return array<int, array{url: string, name: ?string, issue: ?string}>
     */
    public static function resolve(iterable $items): array
    {
        $items = collect($items);
        $found = [];
        foreach (self::ENTITIES as $type => $class) {
            $ids = $items->where('linked_entity_type', $type)->pluck('linked_entity_id')->filter()->unique();
            $found[$type] = $ids->isEmpty() ? collect() : $class::query()->when($type === 'service_page', fn ($q) => $q->with('parent'))->whereIn('id', $ids)->get()->keyBy('id');
        }

        $out = [];
        foreach ($items as $i) {
            $type = self::type($i);
            if (isset(self::ENTITIES[$type])) {
                $m = $found[$type]->get($i->linked_entity_id);
                $out[$i->id] = $m
                    ? ['url' => self::entityUrl($type, $m), 'name' => $m->name, 'issue' => self::isLive($type, $m) ? null : 'El destino está inactivo o sin publicar']
                    : ['url' => '#', 'name' => null, 'issue' => 'El destino ya no existe'];
            } elseif ($type === 'static_page') {
                $ok = $i->url && Route::has($i->url);
                $out[$i->id] = ['url' => $ok ? self::path(route($i->url)) : '#', 'name' => self::STATIC_PAGES[$i->url] ?? $i->url, 'issue' => $ok ? null : 'La página ya no existe'];
            } else {
                $out[$i->id] = ['url' => $i->url ?: '#', 'name' => null, 'issue' => $i->url ? null : 'No tiene URL'];
            }
        }

        return $out;
    }

    public static function entityUrl(string $type, $m): string
    {
        return self::path(match ($type) {
            'category' => route('catalog.category', $m->slug),
            'collection' => route('collection.show', $m->slug),
            'brand' => route('catalog.index', ['marca' => [$m->id]]),
            'product' => route('product.show', $m->slug),
            'service_page' => url($m->publicPath()),
        });
    }

    public static function isLive(string $type, $m): bool
    {
        return (bool) $m->is_active && ($type !== 'product' || $m->publish_on_website);
    }

    /** Sin el dominio propio: /catalogo/calderas. */
    public static function path(string $url): string
    {
        $base = url('/');

        return str_starts_with($url, $base) ? (substr($url, strlen($base)) ?: '/') : $url;
    }

    /** Un destino que se puede abrir con un clic (nunca javascript:). */
    public static function safeUrl(string $url): bool
    {
        return (bool) preg_match('~^(https?://|/|#|mailto:|tel:)~i', $url);
    }

    /** Padres posibles: los elementos raíz del menú, menos él mismo. */
    public static function parentOptions(Menu $m, ?int $exceptId = null): Collection
    {
        return $m->items()->whereNull('parent_id')->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->orderBy('sort_order')->orderBy('id')->get();
    }

    /** Solo hay dos niveles. Devuelve el mensaje de error o null. */
    public static function parentError(Menu $m, ?MenuItem $item, $parentId): ?string
    {
        if ($parentId === null || $parentId === '') {
            return null;
        }
        if ($item && (string) $parentId === (string) $item->id) {
            return 'Un elemento no puede ser su propio padre.';
        }
        if (! is_scalar($parentId) || ! ctype_digit((string) $parentId) || ! $m->items()->whereNull('parent_id')->whereKey((int) $parentId)->exists()) {
            return 'Elige un elemento raíz de este menú: solo hay dos niveles.';
        }
        if ($item && $item->exists && ($n = MenuItem::where('parent_id', $item->id)->count())) {
            return '«' . $item->title . '» tiene ' . self::n($n, 'subelemento', 'subelementos') . ': solo hay dos niveles, así que no se puede anidar bajo otro.';
        }

        return null;
    }

    public static function nextOrder(Menu $m, ?int $parentId): int
    {
        $max = $m->items()->where('parent_id', $parentId)->max('sort_order');

        return $max === null ? 0 : $max + 1;
    }

    /** Transacción con el menú bloqueado: dos personas moviendo elementos a la vez no arman un tercer nivel ni un ciclo. */
    public static function locked(Menu $m, \Closure $fn)
    {
        return DB::transaction(function () use ($m, $fn) {
            abort_unless((bool) Menu::whereKey($m->id)->lockForUpdate()->first(), 404);

            return $fn();
        });
    }

    /** Copia los elementos (con sus subelementos, orden y estado) a otro menú. */
    public static function copyItems(Menu $from, Menu $to): int
    {
        $map = [];
        foreach (self::tree($from) as $id => $n) {
            $new = new MenuItem($n->item->only(['title', 'url', 'target', 'sort_order', 'is_active', 'linked_entity_type', 'linked_entity_id']));
            $new->menu_id = $to->id;
            $new->parent_id = $n->parent ? $map[$n->parent->id] : null;
            $new->save();
            $map[$id] = $new->id;
        }

        return count($map);
    }

    /** Fila de la ayuda F4 de destinos. */
    public static function targetRow(string $type, $m, ?Collection $tree = null): array
    {
        $url = self::entityUrl($type, $m);
        $label = $type === 'category' ? ($tree?->get($m->id)->path ?? $m->name) : ($type === 'service_page' && $m->parent ? $m->parent->name . ' › ' . $m->name : $m->name);

        return ['id' => $m->id, 'label' => $label, 'url' => $url, 'sku' => $type === 'product' ? $m->sku : null,
            'live' => self::isLive($type, $m) ? 'Sí' : 'No', 'dataAttrs' => ['url' => $url]];
    }

    public static function categoryTree(): Collection
    {
        return CategoryTree::all();
    }

    public static function n(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }
}
