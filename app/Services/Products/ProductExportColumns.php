<?php

namespace App\Services\Products;

use App\Exports\ProductsExport;
use App\Models\Products;
use App\Support\CategoryPaths;

/**
 * Catálogo de columnas del panel «Exportar productos» de la vista SAP.
 *
 * Cada columna: etiqueta ES/EN, grupo, y banderas:
 * - sensitive: solo con el permiso «Ver costos» (se quita en el servidor sin él).
 * - resubible: la lee «Importar › Actualizar» (el encabezado ES es el de la plantilla).
 * - new: no se exportaba antes del rediseño («Nueva»).
 * - key: llave del archivo re-subible (SKU).
 */
class ProductExportColumns
{
    public const GROUPS = [
        'basicos' => 'Básicos',
        'precio' => 'Precio e inventario',
        'organizacion' => 'Organización',
        'seo' => 'SEO',
    ];

    /**
     * Campos simples del producto que se exportan y se vuelven a importar tal cual (18 dic 2026).
     * id => [columna de products, tipo: text | num | bool | tags | slug, etiqueta ES, etiqueta EN, grupo].
     */
    public const SIMPLE = [
        'tiempo_entrega' => ['lead_time_text', 'text', 'Tiempo de entrega', 'Lead time', 'precio'],
        'precio_incluye_iva' => ['price_includes_tax', 'bool', 'Precio incluye IVA', 'Price includes tax', 'precio'],
        'acepta_msi' => ['accepts_msi', 'bool', 'Acepta MSI', 'Accepts MSI', 'precio'],
        'peso' => ['weight', 'num', 'Peso (kg)', 'Weight (kg)', 'precio'],
        'alto' => ['height', 'num', 'Alto (cm)', 'Height (cm)', 'precio'],
        'ancho' => ['width', 'num', 'Ancho (cm)', 'Width (cm)', 'precio'],
        'largo' => ['length', 'num', 'Largo (cm)', 'Length (cm)', 'precio'],
        'etiquetas' => ['tags', 'tags', 'Etiquetas', 'Tags', 'organizacion'],
        'imagen_alt' => ['cover_image_alt', 'text', 'Texto alternativo de imagen', 'Image alt text', 'basicos'],
        'palabras_clave' => ['seo_keywords', 'text', 'Palabras clave SEO', 'SEO keywords', 'seo'],
        'og_titulo' => ['og_title', 'text', 'OG Título', 'OG title', 'seo'],
        'og_descripcion' => ['og_description', 'text', 'OG Descripción', 'OG description', 'seo'],
        'og_imagen' => ['og_image', 'text', 'OG Imagen URL', 'OG image URL', 'seo'],
        'og_imagen_alt' => ['og_image_alt', 'text', 'OG Imagen alt', 'OG image alt', 'seo'],
        'url_canonica' => ['canonical_url', 'text', 'URL canónica', 'Canonical URL', 'seo'],
    ];

    /** Obligatorios para CREAR un producto (encabezado naranja en el Excel re-subible). */
    public const REQUIRED_CREATE = ['nombre', 'sku', 'categoria_principal', 'marca', 'precio'];

    /** Orden por defecto = el de la exportación clásica, más las columnas nuevas al final de su grupo. */
    public static function all(): array
    {
        return [
            'nombre' => ['es' => 'Descripción', 'en' => 'Name', 'group' => 'basicos', 'resubible' => true],
            'sku' => ['es' => 'SKU interno', 'en' => 'SKU', 'group' => 'basicos', 'resubible' => true, 'key' => true],
            'modelo' => ['es' => 'Modelo', 'en' => 'Model', 'group' => 'basicos', 'resubible' => true],
            'tipo_material' => ['es' => 'Tipo de Material', 'en' => 'Material type', 'group' => 'basicos', 'resubible' => true, 'new' => true],
            'proveedor' => ['es' => 'Proveedor principal', 'en' => 'Main supplier', 'group' => 'basicos', 'resubible' => true, 'new' => true],
            'sku_proveedor' => ['es' => 'SKU de proveedor', 'en' => 'Supplier SKU', 'group' => 'basicos', 'resubible' => true],
            'proveedores' => ['es' => 'Proveedor(es)', 'en' => 'Supplier(s)', 'group' => 'basicos', 'resubible' => false],
            'categoria_principal' => ['es' => 'Categoría Principal', 'en' => 'Main category', 'group' => 'organizacion', 'resubible' => true],
            'subcategoria' => ['es' => 'Subcategoría', 'en' => 'Subcategory', 'group' => 'organizacion', 'resubible' => true],
            'categoria_hija' => ['es' => 'Categoría Hija', 'en' => 'Child category', 'group' => 'organizacion', 'resubible' => true],
            'marca' => ['es' => 'Marca', 'en' => 'Brand', 'group' => 'basicos', 'resubible' => true],
            'descripcion_corta' => ['es' => 'Descripción corta', 'en' => 'Short description', 'group' => 'basicos', 'resubible' => true],
            'descripcion' => ['es' => 'Descripción larga', 'en' => 'Long description', 'group' => 'basicos', 'resubible' => true],
            'garantia' => ['es' => 'Garantía', 'en' => 'Warranty', 'group' => 'basicos', 'resubible' => true, 'new' => true],
            'precio' => ['es' => 'Precio', 'en' => 'Price', 'group' => 'precio', 'resubible' => true, 'money' => true],
            'precio_comparativo' => ['es' => 'Precio Comparativo', 'en' => 'Compare-at price', 'group' => 'precio', 'resubible' => true, 'money' => true],
            'costo' => ['es' => 'Costo', 'en' => 'Cost', 'group' => 'precio', 'resubible' => true, 'sensitive' => true, 'money' => true],
            'stock' => ['es' => 'Stock', 'en' => 'Stock', 'group' => 'precio', 'resubible' => true],
            'unidad_stock' => ['es' => 'Unidad Stock', 'en' => 'Stock unit', 'group' => 'precio', 'resubible' => true],
            'moneda' => ['es' => 'Moneda', 'en' => 'Currency', 'group' => 'precio', 'resubible' => true],
            'disponibilidad' => ['es' => 'Disponibilidad', 'en' => 'Availability', 'group' => 'precio', 'resubible' => true],
            'costo_envio' => ['es' => 'Costo Envío', 'en' => 'Shipping cost', 'group' => 'precio', 'resubible' => true, 'money' => true],
            'envio_gratis_desde' => ['es' => 'Envío Gratis Desde', 'en' => 'Free shipping from', 'group' => 'precio', 'resubible' => true, 'money' => true],
            'punto_reorden' => ['es' => 'Punto Reorden', 'en' => 'Reorder point', 'group' => 'precio', 'resubible' => true],
            'activo' => ['es' => 'Activo', 'en' => 'Active', 'group' => 'organizacion', 'resubible' => true],
            'destacado' => ['es' => 'Destacado', 'en' => 'Featured', 'group' => 'organizacion', 'resubible' => true],
            'nuevo' => ['es' => 'Nuevo', 'en' => 'New', 'group' => 'organizacion', 'resubible' => true],
            'recomendado' => ['es' => 'Recomendado', 'en' => 'Recommended', 'group' => 'organizacion', 'resubible' => true],
            'publicar_web' => ['es' => 'Publicar Web', 'en' => 'Publish on website', 'group' => 'organizacion', 'resubible' => true],
            'mostrar_merchant_center' => ['es' => 'Mostrar Merchant Center', 'en' => 'Show in Merchant Center', 'group' => 'organizacion', 'resubible' => true],
            'categorias_adicionales' => ['es' => 'Categorías Adicionales', 'en' => 'Additional categories', 'group' => 'organizacion', 'resubible' => true],
            'imagen_url' => ['es' => 'Imagen URL', 'en' => 'Image URL', 'group' => 'basicos', 'resubible' => true],
            'slug' => ['es' => 'Slug', 'en' => 'Slug', 'group' => 'seo', 'resubible' => true, 'new' => true],
            'meta_titulo' => ['es' => 'Meta Título', 'en' => 'Meta title', 'group' => 'seo', 'resubible' => true, 'new' => true],
            'meta_descripcion' => ['es' => 'Meta Descripción', 'en' => 'Meta description', 'group' => 'seo', 'resubible' => true, 'new' => true],
        ] + array_map(fn ($d) => ['es' => $d[2], 'en' => $d[3], 'group' => $d[4], 'resubible' => true, 'new' => true], self::SIMPLE);
    }

    /** Las columnas que el usuario puede elegir (sin «Ver costos», Costo queda fuera). */
    public static function allowed(bool $canSeeCosts): array
    {
        return array_filter(self::all(), fn ($c) => $canSeeCosts || empty($c['sensitive']));
    }

    /**
     * Limpia la lista pedida: solo ids conocidos y permitidos, sin repetir, en el
     * orden pedido. Con «re-subible» fuerza SKU interno y Descripción al inicio y quita lo
     * que la importación no lee.
     *
     * @return string[]
     */
    public static function sanitize(array $requested, bool $canSeeCosts, bool $resubible): array
    {
        $allowed = self::allowed($canSeeCosts);
        $ids = [];
        foreach ($requested as $id) {
            $id = (string) $id;
            if (isset($allowed[$id]) && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        if ($resubible) {
            $ids = array_values(array_filter($ids, fn ($id) => !empty($allowed[$id]['resubible'])));
            $ids = array_values(array_unique(array_merge(['sku', 'nombre'], $ids)));
        }

        return $ids;
    }

    public static function heading(string $id, string $lang): string
    {
        $col = self::all()[$id] ?? null;

        return $col ? ($lang === 'en' ? $col['en'] : $col['es']) : $id;
    }

    /** Valor de una celda (sin formato; Si/No para banderas como la plantilla). */
    public static function value(string $id, Products $p, CategoryPaths $paths)
    {
        $yn = fn ($v) => $v ? 'Si' : 'No';
        switch ($id) {
            case 'nombre': return $p->name;
            case 'sku': return $p->sku;
            case 'modelo': return $p->model;
            case 'tipo_material':
                $t = $p->relationLoaded('materialType') ? $p->materialType : null;

                return $t ? $t->name : ''; // el nombre se lee mejor y la importación acepta código o nombre
            case 'proveedor': return ($p->suppliers->first(fn ($s) => $s->pivot->is_primary) ?? $p->suppliers->first())?->company_name;
            case 'sku_proveedor': return $p->suppliers->first(fn ($s) => $s->pivot->is_primary)?->pivot->sku;
            case 'proveedores': return $p->suppliers->map(fn ($s) => $s->company_name . ($s->pivot->sku ? " (SKU: {$s->pivot->sku})" : ''))->implode(', ');
            case 'categoria_principal': return ($p->category?->levelNames() ?? ['', '', ''])[0];
            case 'subcategoria': return ($p->category?->levelNames() ?? ['', '', ''])[1];
            case 'categoria_hija': return ($p->category?->levelNames() ?? ['', '', ''])[2];
            case 'marca': return $p->brand->name ?? '';
            case 'descripcion_corta': return $p->short_description;
            case 'descripcion': return $p->description;
            case 'garantia': return $p->warranty_text;
            case 'precio': return $p->price;
            case 'precio_comparativo': return $p->compare_price;
            case 'costo': return $p->cost;
            case 'stock': return $p->stock;
            case 'unidad_stock': return $p->stock_unit;
            case 'moneda': return $p->currency;
            case 'disponibilidad':
                return match ($p->availability) {
                    'out_of_stock' => 'Agotado',
                    'on_order' => 'Sobre Pedido',
                    'draft' => 'Borrador',
                    'discontinued' => 'Descontinuado',
                    default => 'Disponible',
                };
            case 'costo_envio': return $p->shipping_cost;
            case 'envio_gratis_desde': return $p->free_shipping_threshold;
            case 'punto_reorden': return $p->reorder_point;
            case 'activo': return $yn($p->is_active);
            case 'destacado': return $yn($p->is_featured);
            case 'nuevo': return $yn($p->is_new);
            case 'recomendado': return $yn($p->is_recommended);
            case 'publicar_web': return $yn($p->publish_on_website);
            case 'mostrar_merchant_center': return $yn($p->show_in_merchant_center);
            case 'categorias_adicionales': return ProductsExport::additionalCategoriesCell($p, $paths);
            case 'imagen_url': return $p->images->first()?->url ?? '';
            case 'slug': return $p->slug;
            case 'meta_titulo': return $p->seo_title;
            case 'meta_descripcion': return $p->seo_description;
        }
        if (isset(self::SIMPLE[$id])) {
            [$col, $kind] = self::SIMPLE[$id];
            $v = $p->{$col};

            return match ($kind) {
                'bool' => $yn($v),
                'tags' => is_array($v) ? implode(', ', $v) : (string) $v,
                default => $v,
            };
        }

        return '';
    }

    /** Categorías adicionales en columnas separadas (Adicional 1, 2, 3…). */
    public static function additionalList(Products $p, CategoryPaths $paths): array
    {
        return $p->additionalCategories
            ->map(fn ($c) => $paths->path((int) $c->id, ' > ') ?: $c->name)
            ->sort(fn ($a, $b) => strnatcasecmp($a, $b))
            ->values()
            ->all();
    }
}
