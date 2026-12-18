<?php

namespace App\Services\Mobile\Forms\Adapters\Tienda;

use App\Http\Controllers\Backend\ProductController;
use App\Models\ProductImage;
use App\Models\Products;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Productos (formulario individual del panel, solo con internet).
 *
 * Todo pasa por Backend\ProductController::store()/update()/destroy(): mismas
 * reglas de validación, asignación uno por uno de los campos fuera de $fillable
 * (availability, lead_time_text, warranty_text, specifications), regla de
 * lead_time_text (solo con «Sobre pedido»), slug (con la autocorrección de
 * variables), redirección 301 del slug viejo (Products::booted), categorías
 * adicionales con `additional_categories_present`, syncCoverAlt() y caché del
 * catálogo (CatalogCache::bump por eventos del modelo).
 *
 * `cost` es de solo escritura: nunca se devuelve en values(); vacío = conservar.
 */
class ProductAdapter extends TiendaAdapter
{
    /** Campos de la app que se copian tal cual al request del panel. */
    private const SCALARS = [
        'name', 'sku', 'model', 'category_id', 'brand_id', 'material_type_id', 'short_description', 'description',
        'price', 'compare_price', 'currency', 'stock_unit', 'reorder_point', 'availability',
        'lead_time_text', 'warranty_text', 'slug', 'seo_title', 'seo_description', 'seo_keywords',
        'cover_image_alt', 'shipping_cost', 'free_shipping_threshold',
    ];

    private const FLAGS = [
        'price_includes_tax', 'is_active', 'publish_on_website', 'is_featured', 'is_new',
        'is_recommended', 'accepts_msi', 'show_in_merchant_center',
    ];

    public function values(Model $record): array
    {
        /** @var Products $record */
        $out = [];
        foreach (self::SCALARS as $key) {
            $out[$key] = $record->getAttribute($key);
        }
        foreach (self::FLAGS as $key) {
            $out[$key] = (bool) $record->getAttribute($key);
        }
        foreach (['price', 'compare_price', 'shipping_cost', 'free_shipping_threshold'] as $money) {
            $out[$money] = $out[$money] !== null ? (float) $out[$money] : null;
        }
        $out['additional_category_ids'] = $record->additionalCategories()->pluck('product_categories.id')->map(fn ($id) => (int) $id)->all();
        $out['tags'] = array_values((array) ($record->tags ?? []));
        $out['specifications'] = $this->specs($record);
        $out['faqs'] = $this->faqItems($record->faqs);
        $out['redirect_old_slug'] = true;
        // Fotos actuales (para mostrarlas y elegir cuál borrar con la acción delete_photo).
        $out['images'] = $this->photoList($record->images()->get());
        // `cost` nunca sale (docs/api-movil-escrituras.md § 2).

        return $out;
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $this->validateShape($data);

        $input = $this->appToPanel($data, []);
        $input['additional_categories_present'] = '1';
        [$input, $files] = $this->withPhotos($input, $ctx->filesFor('images'));

        return DB::transaction(function () use ($input, $files, $ctx) {
            $this->callPanel(ProductController::class, 'store', $input, $ctx, [], $files);

            return Products::where('sku', $input['sku'] ?? null)->latest('id')->firstOrFail();
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Products $record */
        $this->validateShape($data);

        $input = $this->appToPanel($data, $this->currentInput($record));
        [$input, $files] = $this->withPhotos($input, $ctx->filesFor('images'));

        return $this->panelUpdate($record, $input, $ctx, $files);
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        /** @var Products $record */
        $blockers = $this->extraDeleteBlockers($record);
        if ($blockers) {
            throw new DomainException("No se puede eliminar \"{$record->name}\" porque tiene " . implode(', ', $blockers) . ' asociados.');
        }

        // Bloqueos del panel (órdenes de compra, inventario, servicios…) dentro de destroy().
        $this->guardForeignKeys(
            fn () => $this->callPanel(ProductController::class, 'destroy', [], $ctx, ['id' => (string) $record->getKey()]),
            "No se puede eliminar \"{$record->name}\" porque otros registros lo usan."
        );
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Products $record */
        return match ($action) {
            'add_photos' => $this->addPhotos($record, $ctx),
            'delete_photo' => $this->deletePhoto($record, $data, $ctx),
            default => throw new NotFoundHttpException("Acción «{$action}» no disponible."),
        };
    }

    // ── Acciones ────────────────────────────────────────────────────────────

    private function addPhotos(Products $product, WriteContext $ctx): Model
    {
        $photos = $ctx->filesFor('images');
        if (! $photos) {
            throw new DomainException('Toma o elige al menos una foto.');
        }
        [$input, $files] = $this->withPhotos($this->currentInput($product), $photos);

        return $this->panelUpdate($product, $input, $ctx, $files);
    }

    private function deletePhoto(Products $product, array $data, WriteContext $ctx): Model
    {
        $id = (int) ($data['image_id'] ?? 0);
        if (! ProductImage::where('id', $id)->where('product_id', $product->id)->exists()) {
            throw new DomainException('Esa foto ya no existe en este producto.');
        }
        $input = $this->currentInput($product);
        $input['delete_images'] = [$id];

        return $this->panelUpdate($product, $input, $ctx);
    }

    // ── Apoyo ───────────────────────────────────────────────────────────────

    private function panelUpdate(Products $product, array $input, WriteContext $ctx, array $files = []): Model
    {
        return DB::transaction(function () use ($product, $input, $files, $ctx) {
            $this->callPanel(ProductController::class, 'update', $input, $ctx, ['id' => (string) $product->getKey()], $files);

            return $product->fresh();
        });
    }

    private function validateShape(array $data): void
    {
        Validator::make($data, [
            'additional_category_ids'   => 'nullable|array',
            'additional_category_ids.*' => 'integer',
            'tags'                      => 'nullable|array',
            'tags.*'                    => 'nullable|string|max:100',
            'specifications'            => 'nullable|array',
            'specifications.*.key'      => 'nullable|string|max:255',
            'specifications.*.value'    => 'nullable|string|max:1000',
            'faqs'                      => 'nullable|array',
            'faqs.*.question'           => 'nullable|string|max:500',
            'faqs.*.answer'             => 'nullable|string|max:5000',
            'redirect_old_slug'         => 'nullable|boolean',
            'cost'                      => 'nullable|numeric|min:0',
        ], [], [
            'additional_category_ids' => 'categorías adicionales', 'tags' => 'etiquetas',
            'specifications' => 'especificaciones', 'faqs' => 'preguntas frecuentes',
        ])->validate();
    }

    /** Request del panel con los valores actuales del producto (nada se pierde al guardar). */
    private function currentInput(Products $p): array
    {
        $input = [];
        foreach (self::SCALARS as $key) {
            $input[$key] = $p->getAttribute($key);
        }
        foreach (self::FLAGS as $key) {
            $input[$key] = $this->bool($p->getAttribute($key));
        }
        $input['cost'] = $p->cost;
        $input['stock'] = $p->stock;
        $input['og_title'] = $p->og_title;
        $input['og_description'] = $p->og_description;
        $input['og_image'] = $p->og_image;
        $input['og_image_alt'] = $p->og_image_alt;
        $input['tags'] = $p->tags ? json_encode(array_values((array) $p->tags), JSON_UNESCAPED_UNICODE) : null;
        $input['faq_items'] = $this->faqItems($p->faqs);
        $specs = $this->specs($p);
        $input['spec_key'] = array_column($specs, 'key');
        $input['spec_value'] = array_column($specs, 'value');
        $input['additional_category_ids'] = $p->additionalCategories()->pluck('product_categories.id')->all();
        $input['additional_categories_present'] = '1';

        // Canónica: mismo criterio que el formulario (selector de producto, URL propia o personalizada).
        if ($p->canonical_product_id) {
            $input['canonical_product_id'] = $p->canonical_product_id;
        } elseif (filled($p->canonical_url)) {
            $input['is_canonical'] = '0';
            $input['canonical_url'] = $p->canonical_url;
        } else {
            $input['is_canonical'] = '1';
        }

        return array_filter($input, fn ($v) => $v !== null);
    }

    /** Pone encima del request lo que mandó la app, con los nombres del formulario del panel. */
    private function appToPanel(array $data, array $input): array
    {
        $input = $this->merge($input, $data, self::SCALARS);

        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $input[$flag] = $this->bool($data[$flag]);
            }
        }
        // Costo: solo escritura; vacío = conservar el actual (en alta el panel guarda 0).
        if (array_key_exists('cost', $data) && $data['cost'] !== null && $data['cost'] !== '') {
            $input['cost'] = $data['cost'];
        }
        if (array_key_exists('additional_category_ids', $data)) {
            $input['additional_category_ids'] = array_values(array_map('intval', (array) $data['additional_category_ids']));
            $input['additional_categories_present'] = '1';
        }
        if (array_key_exists('tags', $data)) {
            $tags = array_values(array_filter(array_map(fn ($t) => trim((string) $t), (array) $data['tags']), 'strlen'));
            $input['tags'] = $tags ? json_encode($tags, JSON_UNESCAPED_UNICODE) : null;
        }
        if (array_key_exists('specifications', $data)) {
            $specs = array_values((array) $data['specifications']);
            $input['spec_key'] = array_map(fn ($s) => (string) ($s['key'] ?? ''), $specs);
            $input['spec_value'] = array_map(fn ($s) => (string) ($s['value'] ?? ''), $specs);
        }
        if (array_key_exists('faqs', $data)) {
            $input['faq_items'] = $this->faqItems((array) $data['faqs']);
        }
        if (array_key_exists('redirect_old_slug', $data) && $data['redirect_old_slug'] !== null) {
            $input['redirect_old_slug'] = $this->bool($data['redirect_old_slug']);
        }

        return array_filter($input, fn ($v) => $v !== null);
    }

    /** Fotos nuevas de la cámara → images[] + image_source_order[] del panel (se agregan al final). */
    private function withPhotos(array $input, array $photos): array
    {
        if (! $photos) {
            return [$input, []];
        }
        $input['image_source_order'] = array_fill(0, count($photos), 'file');

        return [$input, ['images' => array_values($photos)]];
    }

    private function specs(Products $p): array
    {
        $raw = $p->getAttribute('specifications');
        $list = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);

        return array_values(array_map(
            fn ($s) => ['key' => (string) ($s['key'] ?? ''), 'value' => (string) ($s['value'] ?? '')],
            array_filter((array) $list, 'is_array')
        ));
    }

    /**
     * Tablas con FK restrict a products que el panel no revisa (su borrado truena
     * con error SQL): ERP (BOM, producción, traspasos, conteos), existencias por
     * almacén y carritos/pedidos de la tienda. Las BOM propias del producto se
     * borrarían en cascada sin aviso: también bloquean.
     *
     * @return string[]
     */
    private function extraDeleteBlockers(Products $p): array
    {
        $checks = [
            ['boms', 'product_id', 'listas de materiales'],
            ['bom_lines', 'component_product_id', 'renglones de listas de materiales'],
            ['production_orders', 'product_id', 'órdenes de producción'],
            ['production_order_components', 'component_product_id', 'componentes de órdenes de producción'],
            ['warehouse_transfer_lines', 'product_id', 'traspasos de almacén'],
            ['stock_count_lines', 'product_id', 'conteos físicos'],
            ['warehouse_product_stock', 'product_id', 'existencias por almacén'],
            ['store_order_items', 'product_id', 'pedidos de la tienda'],
            ['cart_items', 'product_id', 'carritos de la tienda'],
        ];

        $blockers = [];
        foreach ($checks as [$table, $column, $label]) {
            if (Schema::hasTable($table) && DB::table($table)->where($column, $p->id)->exists()) {
                $blockers[] = $label;
            }
        }

        return $blockers;
    }
}
