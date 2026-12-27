<?php

namespace App\Http\Controllers\Backend\HomeSectionsV2;

use App\Models\Collection as Coll;
use App\Models\HomeSection;
use App\Models\Products;
use App\Models\ProductSectionAssignment;
use App\Services\SectionProducts;
use App\Support\LinkTarget;
use App\Support\LogisticsV2\Grid;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/** Inicio - Secciones v2: textos, posiciones, destino y productos de una sección, compartidos por hoja, ficha y eliminar. */
class Sections
{
    public const TYPES = [
        'hero_slider' => 'Slider Principal', 'banner' => 'Banner', 'dual_banner' => 'Banner Doble', 'product_carousel' => 'Carrusel de Productos',
        'product_carousel_banner' => 'Carrusel con Banner', 'card_carousel' => 'Carrusel de Fichas', 'category_grid' => 'Grid de Categorías',
        'brand_carousel' => 'Carrusel de Marcas', 'html_block' => 'Bloque HTML', 'faq' => 'Preguntas Frecuentes', 'pool_calculator' => 'Calculadora de alberca',
    ];

    public const PAGES = [
        'home' => 'Inicio', 'product' => 'Producto (globales)', 'product_template' => 'Plantillas de producto',
        'product_custom' => 'Producto (personalizada)', 'collection' => 'Páginas de colección',
    ];

    public const ZONES = ['stack' => 'Pila', 'sidebar' => 'Barra lateral'];

    public const SOURCES = [
        'related_category' => 'Misma categoría del producto', 'related_brand' => 'Misma marca del producto', 'featured' => 'Destacados', 'new' => 'Nuevos',
        'recommended' => 'Recomendados', 'category' => 'Por categoría', 'brand' => 'Por marca', 'collection' => 'Por colección', 'tag' => 'Por etiqueta', 'manual' => 'Selección manual', 'best_sellers' => 'Más vendidos',
    ];

    /** Páginas cuyo orden se decide aquí; en plantillas y personalizadas lo decide cada producto. */
    public const ORDERED = ['home', 'product', 'collection'];

    public static function label(HomeSection $s): string
    {
        return ($s->name ?: trim(strip_tags((string) $s->title))) ?: (self::TYPES[$s->type] ?? $s->type);
    }

    public static function isBlock(?string $page): bool
    {
        return in_array($page, ['product_template', 'product_custom'], true);
    }

    /** ids de una página en su orden real. */
    public static function order(string $page): array
    {
        return HomeSection::where('page', $page)->orderBy('sort_order')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** [posición, total] dentro de su página; null si ahí el orden no aplica. */
    public static function position(HomeSection $s): ?array
    {
        if (! in_array($s->page, self::ORDERED, true)) {
            return null;
        }
        $ids = self::order($s->page);
        $i = array_search((int) $s->id, $ids, true);

        return $i === false ? null : [$i + 1, count($ids)];
    }

    /** Sube o baja un lugar los elegidos, sin cambiar el orden entre ellos. */
    public static function shift(array $ids, array $chosen, bool $up): array
    {
        $list = $up ? array_values($ids) : array_reverse($ids);
        for ($i = 1; $i < count($list); $i++) {
            if (in_array($list[$i], $chosen, true) && ! in_array($list[$i - 1], $chosen, true)) {
                [$list[$i - 1], $list[$i]] = [$list[$i], $list[$i - 1]];
            }
        }

        return $up ? $list : array_reverse($list);
    }

    /** Lleva un id a la posición indicada (desde 1). */
    public static function place(array $ids, int $id, int $position): array
    {
        $rest = array_values(array_filter($ids, fn ($i) => $i !== $id));
        array_splice($rest, max(0, min(count($rest), $position - 1)), 0, [$id]);

        return $rest;
    }

    public static function destination(?array $link): string
    {
        return $link && ! empty($link['type']) ? LinkTarget::label($link) . (LinkTarget::isBroken($link) ? ' (enlace roto)' : '') : '—';
    }

    /** Dónde se ve. $counts = plantilla => productos; $owners = sección propia => producto. */
    public static function use(HomeSection $s, Collection $counts, Collection $owners): string
    {
        return match ($s->page) {
            'home' => 'Inicio',
            'collection' => 'Colecciones sin bloques propios',
            'product' => config('shop.product_global_sections') ? 'Todos los productos' : 'Apagadas en el sitio',
            'product_template' => ($n = (int) ($counts[$s->id] ?? 0)) ? $n . ($n === 1 ? ' producto' : ' productos') : 'Sin asignar',
            default => $owners[$s->id] ?? 'Sin producto',
        };
    }

    /** sección propia => nombre de su producto. */
    public static function owners(): Collection
    {
        return ProductSectionAssignment::query()->join('products', 'products.id', '=', 'product_section_assignments.product_id')
            ->join('home_sections', 'home_sections.id', '=', 'product_section_assignments.home_section_id')->where('home_sections.page', 'product_custom')
            ->pluck('products.name', 'product_section_assignments.home_section_id');
    }

    /**
     * Productos que mostrará en el sitio, con la misma consulta que lo pinta (SectionProducts / calculadora). null = el tipo
     * no muestra productos. $sample: producto de ejemplo para los orígenes que dependen del producto que se está viendo.
     */
    public static function products(string $type, ?array $config, ?Products $sample = null): ?array
    {
        $config = $config ?? [];
        $note = '';
        if ($type === 'pool_calculator') {
            if (($config['source'] ?? 'collection') === 'collection' && ! empty($config['collection_id'])) {
                $list = Coll::find($config['collection_id'])?->resolveProducts() ?? collect();
            } else {
                $list = Products::whereIn('id', (array) ($config['product_ids'] ?? []))->where('is_active', true)->where('publish_on_website', true)->get();
            }
            $note = 'La calculadora solo recomienda los que tienen la especificación «Capacidad (BTU/h)».';
        } elseif (in_array($type, ['product_carousel', 'product_carousel_banner'], true)) {
            $related = in_array($config['source'] ?? '', ['related_category', 'related_brand'], true);
            if ($related && ! $sample) {
                return ['items' => [], 'note' => 'Depende del producto que se esté viendo: en cada uno muestra los de su misma ' . ($config['source'] === 'related_brand' ? 'marca' : 'categoría') . '.'];
            }
            try {
                $list = SectionProducts::resolve($config, null, min(50, (int) ($config['limit'] ?? 12)), $sample);
            } catch (QueryException $e) {
                report($e); // la ficha debe abrir para poder corregir la sección

                return ['items' => [], 'note' => 'No se pudo calcular la lista: esta configuración da error al consultarla y en el sitio también fallaría. Revisa el origen.'];
            }
            if ($sample) {
                $note = $list->isEmpty() ? 'Con el producto «' . $sample->name . '» de ejemplo no hay productos que mostrar.' : 'Ejemplo con el producto «' . $sample->name . '».';
            }
        } else {
            return null;
        }

        return ['note' => $note, 'items' => collect($list)->take(50)->map(fn (Products $p) => [
            'id' => $p->id, 'name' => $p->name, 'sub' => ($p->sku ?: 'Sin SKU') . ' · ' . Grid::money($p->price) . ($p->currency === 'USD' ? ' USD' : ''),
            'url' => route('admin.products-v2.show', $p->id),
        ])->values()->all()];
    }

    /** Producto con el que se ejemplifica: el suyo, o el primero que usa la plantilla. */
    public static function sample(?HomeSection $s): ?Products
    {
        return $s && $s->exists && self::isBlock($s->page) ? $s->productAssignments()->with('product')->orderBy('id')->first()?->product : null;
    }

    public static function n(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }
}
