<?php

namespace App\Services\Products;

use App\Models\HomeSection;
use App\Models\ProductImage;
use App\Models\Products;
use App\Models\ProductSectionAssignment;
use App\Models\SystemLog;
use App\Support\ActivityContext;
use App\Traits\ImageUploadTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Papelera de Productos (vista SAP, fase 6).
 *
 * - trash(): borrado suave. El producto se desactiva y se quita de la tienda; guarda en la bitácora
 *   (acción 'trashed') cómo estaba, para que restore() lo regrese igual. SKU y slug siguen reservados.
 * - restore(): lo saca de la papelera con el estatus que tenía.
 * - purge(): borrado definitivo con sus archivos (lo usan «Eliminar definitivamente» y la purga de
 *   30 días). Quien llama revisa antes los bloqueos con ProductDependencies::forIds(..., true).
 *
 * Solo la vista SAP manda a la papelera: el panel clásico y la app móvil siguen borrando en duro
 * (ProductController::deleteProductAndFiles usa forceDelete).
 */
class ProductTrash
{
    use ImageUploadTrait;

    /** Días que un producto pasa en la papelera antes de la purga automática. */
    public const DAYS = 30;

    public const SOURCE = 'papelera';

    /**
     * @param  iterable<Products>  $products
     * @return int[] ids que quedaron en la papelera
     */
    public function trash(iterable $products): array
    {
        $done = [];
        $userId = auth()->id();

        ActivityContext::run(self::SOURCE, function () use ($products, $userId, &$done) {
            foreach ($products as $p) {
                if ($p->trashed()) {
                    continue;
                }
                $before = [
                    'is_active'          => (bool) $p->is_active,
                    'publish_on_website' => (bool) $p->publish_on_website,
                    'deleted_at'         => null,
                ];

                DB::transaction(function () use ($p, $userId) {
                    // Los carritos sin comprar no deben quedarse con un producto que ya no existe en la tienda
                    // (lo mismo hacía el borrado definitivo).
                    if (Schema::hasTable('cart_items')) {
                        DB::table('cart_items')->where('product_id', $p->id)->delete();
                    }
                    // Sin eventos: la bitácora la escribe log() con una sola fila clara («A la papelera»).
                    Products::withoutEvents(function () use ($p, $userId) {
                        $p->forceFill([
                            'is_active'          => false,
                            'publish_on_website' => false,
                            'deleted_by'         => $userId,
                        ])->save();
                        $p->delete();
                    });
                });

                $this->log($p->id, 'trashed', $before, [
                    'is_active'          => false,
                    'publish_on_website' => false,
                    'deleted_at'         => optional($p->deleted_at)->toDateTimeString(),
                ], 'Se movió a la papelera.');
                $done[] = $p->id;
            }
        });

        $this->bumpCatalog();

        return $done;
    }

    /**
     * @param  int[]  $ids
     * @return int[] ids restaurados
     */
    public function restore(array $ids): array
    {
        $done = [];
        $products = Products::onlyTrashed()->whereIn('id', $ids)->get();

        ActivityContext::run(self::SOURCE, function () use ($products, &$done) {
            foreach ($products as $p) {
                $prev = $this->previousState($p->id);
                Products::withoutEvents(function () use ($p, $prev) {
                    $p->restore();
                    $p->forceFill([
                        'is_active'          => $prev['is_active'],
                        'publish_on_website' => $prev['publish_on_website'],
                        'deleted_by'         => null,
                    ])->save();
                });
                $this->log($p->id, 'restored', [
                    'is_active'          => false,
                    'publish_on_website' => false,
                ], [
                    'is_active'          => $prev['is_active'],
                    'publish_on_website' => $prev['publish_on_website'],
                    'deleted_at'         => null,
                ], 'Se restauró de la papelera.');
                $done[] = $p->id;
            }
        });

        $this->bumpCatalog();

        return $done;
    }

    /** Borrado definitivo (con o sin papelera previa): producto, imágenes sin otra referencia, documentos. */
    public function purge(Products $product): void
    {
        $product->loadMissing(['images', 'documents']);

        $customSectionIds = ProductSectionAssignment::where('product_id', $product->id)
            ->whereIn('home_section_id', HomeSection::where('page', HomeSection::PAGE_PRODUCT_CUSTOM)->select('id'))
            ->pluck('home_section_id');

        $imageUrls = [];
        foreach ($product->images as $img) {
            $stillReferenced = ProductImage::where('image_url', $img->image_url)
                ->where('id', '!=', $img->id)
                ->exists();
            if (! $stillReferenced) {
                $imageUrls[] = $img->image_url;
            }
        }
        // Un PDF puede estar en varios productos: solo se borra el archivo si ningún otro lo usa.
        $docPaths = $product->documents->filter(fn ($d) => ! \App\Models\ProductDocument::where('path', $d->path)->where('id', '!=', $d->id)->exists())
            ->pluck('path')->unique()->values()->all();

        ActivityContext::run(self::SOURCE, function () use ($product) {
            DB::transaction(function () use ($product) {
                // Llaves restrictivas que no son bloqueos: renglones de existencia en cero y carritos sin comprar.
                if (Schema::hasTable('warehouse_product_stock')) {
                    DB::table('warehouse_product_stock')->where('product_id', $product->id)->where('quantity', 0)->delete();
                }
                if (Schema::hasTable('cart_items')) {
                    DB::table('cart_items')->where('product_id', $product->id)->delete();
                }
                $product->suppliers()->detach();
                $product->forceDelete();
            });
        });

        if ($customSectionIds->isNotEmpty()) {
            HomeSection::whereIn('id', $customSectionIds)->get()->each->delete();
        }

        // Los archivos se borran después de confirmar en BD: si algo falla antes, no se pierden.
        foreach ($imageUrls as $url) {
            $this->deleteImage($url);
        }
        foreach ($docPaths as $path) {
            $this->deleteImage($path);
        }
    }

    /** Días que le quedan en la papelera (0 = se purga en la próxima corrida). */
    public static function daysLeft(Products $p): int
    {
        if (! $p->deleted_at) {
            return self::DAYS;
        }

        return max(0, self::DAYS - (int) floor($p->deleted_at->diffInHours(now()) / 24));
    }

    /** Cómo estaba el producto justo antes de mandarlo a la papelera (si no hay registro: inactivo). */
    private function previousState(int $productId): array
    {
        $log = SystemLog::query()
            ->where('entity_type', 'product')
            ->where('entity_id', $productId)
            ->where('action', 'trashed')
            ->orderByDesc('id')
            ->first();
        $old = $log && is_array($log->old_value) ? $log->old_value : [];

        return [
            'is_active'          => (bool) ($old['is_active'] ?? false),
            'publish_on_website' => (bool) ($old['publish_on_website'] ?? false),
        ];
    }

    private function log(int $productId, string $action, array $old, array $new, string $description): void
    {
        $inConsole = app()->runningInConsole();
        SystemLog::create([
            'entity_type'          => 'product',
            'entity_id'            => $productId,
            'action'               => $action,
            'source'               => ActivityContext::source(),
            'batch_id'             => ActivityContext::batchId(),
            'description'          => $description,
            'old_value'            => $old,
            'new_value'            => $new,
            'performed_by_user_id' => auth()->user() instanceof \App\Models\User ? auth()->id() : null,
            'performed_at'         => now(),
            'ip_address'           => $inConsole ? null : request()?->ip(),
            'user_agent'           => $inConsole ? null : request()?->userAgent(),
        ]);
    }

    private function bumpCatalog(): void
    {
        try {
            \App\Services\Catalog\CatalogCache::bump();
        } catch (\Throwable $e) {
            // Sin caché disponible: no debe romper la operación.
        }
    }
}
