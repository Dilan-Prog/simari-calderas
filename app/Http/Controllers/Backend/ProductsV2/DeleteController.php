<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\HomeSection;
use App\Models\ProductImage;
use App\Models\Products;
use App\Models\ProductSectionAssignment;
use App\Services\Products\ProductDependencies;
use App\Support\ActivityContext;
use App\Traits\ImageUploadTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Eliminar de la vista SAP de Productos (v2): «Dónde se usa», «Desactivar en su lugar» (con
 * Deshacer) y el borrado definitivo de los que no tienen bloqueos. Sin papelera: eso es fase 6
 * (ver nota de la bóveda 66-Productos-SAP-Plan-de-Integracion), así que eliminar no se deshace.
 *
 * El borrado replica ProductController::deleteProductAndFiles() (imágenes sin otra referencia,
 * documentos, proveedores y secciones propias de bloques) sin tocar ese controlador.
 */
class DeleteController extends Controller
{
    use ImageUploadTrait;

    /** Máximo de productos por petición (la selección del listado es acotada). */
    private const MAX_IDS = 200;

    /** Minutos que dura el «Deshacer» de una desactivación. */
    private const UNDO_MINUTES = 10;

    public function __construct(private ProductDependencies $dependencies)
    {
    }

    /** GET ids[] → dependencias por producto. */
    public function dependencies(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $products = $this->dependencies->forIds($ids);

        $deletable = count(array_filter($products, fn ($p) => $p['deletable']));

        return response()->json([
            'products' => $products,
            'summary'  => [
                'total'     => count($products),
                'deletable' => $deletable,
                'blocked'   => count($products) - $deletable,
            ],
        ]);
    }

    /** POST ids[] → los desactiva (y los quita del sitio web) guardando cómo estaban, para Deshacer. */
    public function deactivate(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $products = Products::whereIn('id', $ids)->get();

        $previous = [];
        ActivityContext::run('ficha', function () use ($products, &$previous) {
            foreach ($products as $p) {
                $previous[$p->id] = [
                    'is_active'          => (bool) $p->is_active,
                    'publish_on_website' => (bool) $p->publish_on_website,
                ];
                if ($p->is_active || $p->publish_on_website) {
                    $p->is_active = false;
                    $p->publish_on_website = false;
                    $p->save();
                }
            }
        });

        $token = (string) Str::uuid();
        Cache::put($this->undoKey($token), [
            'user_id' => auth()->id(),
            'items'   => $previous,
        ], now()->addMinutes(self::UNDO_MINUTES));

        $n = count($previous);

        return response()->json([
            'ok'      => true,
            'token'   => $token,
            'count'   => $n,
            'ids'     => array_keys($previous),
            'message' => $n === 1
                ? 'Desactivado: «' . $products->first()->name . '» ya no se ve en la tienda.'
                : "Desactivados {$n} productos: ya no se ven en la tienda.",
        ]);
    }

    /** POST token → Deshacer: regresa cada producto al estatus que tenía antes de desactivarlo. */
    public function reactivate(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:64']]);
        $key = $this->undoKey($data['token']);
        $entry = Cache::get($key);

        if (! $entry || (int) $entry['user_id'] !== (int) auth()->id()) {
            return response()->json([
                'ok'      => false,
                'message' => 'Ya no se puede deshacer: pasó el tiempo o el cambio no es tuyo.',
            ], 410);
        }

        $restored = 0;
        ActivityContext::run('ficha', function () use ($entry, &$restored) {
            $products = Products::whereIn('id', array_keys($entry['items']))->get();
            foreach ($products as $p) {
                $prev = $entry['items'][$p->id] ?? null;
                if (! $prev) {
                    continue;
                }
                $p->is_active = $prev['is_active'];
                $p->publish_on_website = $prev['publish_on_website'];
                if ($p->isDirty()) {
                    $p->save();
                }
                $restored++;
            }
        });

        Cache::forget($key);

        return response()->json([
            'ok'      => true,
            'count'   => $restored,
            'message' => $restored === 1 ? 'Se deshizo: el producto quedó como estaba.' : "Se deshizo: {$restored} productos quedaron como estaban.",
        ]);
    }

    /** POST ids[] → elimina en definitivo los que no tienen bloqueos; los demás se reportan como omitidos. */
    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $report = $this->dependencies->forIds($ids);

        $deleted = [];
        $skipped = [];
        foreach ($report as $entry) {
            if (! $entry['deletable']) {
                $skipped[] = [
                    'id'     => $entry['id'],
                    'sku'    => $entry['sku'],
                    'name'   => $entry['name'],
                    'reason' => collect($entry['blockers'])->pluck('label')->implode(', '),
                ];
                continue;
            }

            $product = Products::with(['images', 'documents'])->find($entry['id']);
            if (! $product) {
                continue;
            }

            try {
                $this->deleteProductAndFiles($product);
                $deleted[] = ['id' => $entry['id'], 'sku' => $entry['sku'], 'name' => $entry['name']];
            } catch (\Illuminate\Database\QueryException $e) {
                // Una referencia que el análisis no conoce (llave restrictiva nueva): no se borra.
                report($e);
                $skipped[] = [
                    'id'     => $entry['id'],
                    'sku'    => $entry['sku'],
                    'name'   => $entry['name'],
                    'reason' => 'otros registros lo usan',
                ];
            }
        }

        $nd = count($deleted);
        $ns = count($skipped);
        $message = $nd === 1 ? 'Se eliminó «' . $deleted[0]['name'] . '».' : "Se eliminaron {$nd} productos.";
        if ($nd === 0) {
            $message = 'No se eliminó ningún producto.';
        }
        if ($ns) {
            $message .= ' ' . ($ns === 1 ? '1 no se pudo eliminar' : "{$ns} no se pudieron eliminar") . ' porque se usan en otros documentos.';
        }

        return response()->json([
            'ok'      => $nd > 0,
            'deleted' => $deleted,
            'skipped' => $skipped,
            'message' => $message,
        ], $nd === 0 && $ns > 0 ? 422 : 200);
    }

    // ── Internos ────────────────────────────────────────────────────────────

    /** @return int[] */
    private function ids(Request $request): array
    {
        $data = $request->validate([
            'ids'   => ['required', 'array', 'min:1', 'max:' . self::MAX_IDS],
            'ids.*' => ['integer', 'min:1'],
        ], [
            'ids.required' => 'Elige al menos un producto.',
            'ids.max'      => 'Elige como máximo ' . self::MAX_IDS . ' productos a la vez.',
        ]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }

    private function undoKey(string $token): string
    {
        return 'sap-products:deactivate-undo:' . $token;
    }

    /** Copia de ProductController::deleteProductAndFiles() más la limpieza de lo que no bloquea. */
    private function deleteProductAndFiles(Products $product): void
    {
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
        $docPaths = $product->documents->pluck('path')->all();

        DB::transaction(function () use ($product) {
            // Llaves restrictivas que no son bloqueos: renglones de existencia en cero y carritos sin comprar.
            if (Schema::hasTable('warehouse_product_stock')) {
                DB::table('warehouse_product_stock')->where('product_id', $product->id)->where('quantity', 0)->delete();
            }
            if (Schema::hasTable('cart_items')) {
                DB::table('cart_items')->where('product_id', $product->id)->delete();
            }
            $product->suppliers()->detach();
            $product->delete();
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
}
