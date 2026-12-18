<?php

namespace App\Services\Products;

use App\Models\HomeSection;
use App\Models\ImportBatch;
use App\Models\ProductImage;
use App\Models\Products;
use App\Models\ProductSectionAssignment;
use App\Support\ActivityContext;
use App\Traits\ImageUploadTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Deshacer importación» (Productos v2, fase 6). Revierte una importación del
 * asistente durante 15 minutos:
 *  - Los productos que creó se eliminan (en duro) si nadie los usa y nadie
 *    los modificó después; si no, se omiten y se reportan.
 *  - Los productos que actualizó regresan a sus valores anteriores si nadie
 *    los modificó después (se compara updated_at).
 * Las imágenes descargadas por URL y las categorías adicionales de los
 * productos ACTUALIZADOS no se revierten. Origen en bitácora: «importacion-deshacer».
 */
class ProductImportUndo
{
    use ImageUploadTrait;

    public const SOURCE = 'importacion-deshacer';

    public function __construct(private ProductDependencies $dependencies)
    {
    }

    /**
     * @return array{deleted:int, restored:int, skipped: array<int, array{id:int, sku:?string, name:?string, reason:string}>}
     */
    public function undo(ImportBatch $batch): array
    {
        $result = ['deleted' => 0, 'restored' => 0, 'skipped' => []];

        ActivityContext::run(self::SOURCE, function () use ($batch, &$result) {
            foreach ((array) $batch->updated_snapshot as $id => $snap) {
                $this->restoreUpdated((int) $id, (array) $snap, $result);
            }
            foreach ((array) $batch->created_ids as $id => $createdAt) {
                $this->deleteCreated((int) $id, (string) $createdAt, $result);
            }
        });

        $batch->forceFill(['undone_at' => now()])->save();

        return $result;
    }

    private function restoreUpdated(int $id, array $snap, array &$result): void
    {
        $product = Products::find($id);
        if (!$product) {
            $result['skipped'][] = ['id' => $id, 'sku' => null, 'name' => null, 'reason' => 'ya no existe'];

            return;
        }
        if ((string) $product->updated_at !== (string) ($snap['after'] ?? '')) {
            $result['skipped'][] = $this->skip($product, 'se modificó después de importar');

            return;
        }
        $old = (array) ($snap['old'] ?? []);
        if (!$old) {
            return;
        }
        $columns = Schema::getColumnListing('products');
        $old = array_intersect_key($old, array_flip($columns));
        DB::transaction(fn () => $product->forceFill($old)->save());
        $result['restored']++;
    }

    private function deleteCreated(int $id, string $createdAt, array &$result): void
    {
        $product = Products::with(['images', 'documents'])->find($id);
        if (!$product) {
            return; // alguien ya lo eliminó
        }
        if ($createdAt !== '' && (string) $product->updated_at !== $createdAt) {
            $result['skipped'][] = $this->skip($product, 'se modificó después de importar');

            return;
        }
        $report = $this->dependencies->forProduct($product);
        if (empty($report['deletable'])) {
            $reason = collect($report['blockers'] ?? [])->pluck('label')->implode(', ');
            $result['skipped'][] = $this->skip($product, $reason !== '' ? 'se usa en: ' . $reason : 'otros registros lo usan');

            return;
        }

        try {
            $this->hardDelete($product);
            $result['deleted']++;
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            $result['skipped'][] = $this->skip($product, 'otros registros lo usan');
        }
    }

    /** Mismo borrado que «Eliminar» (DeleteController), pero siempre en duro aunque haya papelera. */
    private function hardDelete(Products $product): void
    {
        $customSectionIds = ProductSectionAssignment::where('product_id', $product->id)
            ->whereIn('home_section_id', HomeSection::where('page', HomeSection::PAGE_PRODUCT_CUSTOM)->select('id'))
            ->pluck('home_section_id');

        $imageUrls = [];
        foreach ($product->images as $img) {
            if (!ProductImage::where('image_url', $img->image_url)->where('id', '!=', $img->id)->exists()) {
                $imageUrls[] = $img->image_url;
            }
        }
        $docPaths = $product->documents->pluck('path')->all();

        DB::transaction(function () use ($product) {
            if (Schema::hasTable('warehouse_product_stock')) {
                DB::table('warehouse_product_stock')->where('product_id', $product->id)->where('quantity', 0)->delete();
            }
            if (Schema::hasTable('cart_items')) {
                DB::table('cart_items')->where('product_id', $product->id)->delete();
            }
            $product->suppliers()->detach();
            method_exists($product, 'forceDelete') ? $product->forceDelete() : $product->delete();
        });

        if ($customSectionIds->isNotEmpty()) {
            HomeSection::whereIn('id', $customSectionIds)->get()->each->delete();
        }
        foreach ($imageUrls as $url) {
            if ($url) {
                $this->deleteImage((string) $url);
            }
        }
        foreach ($docPaths as $path) {
            if ($path) {
                $this->deleteImage((string) $path);
            }
        }
    }

    private function skip(Products $p, string $reason): array
    {
        return ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'reason' => $reason];
    }
}
