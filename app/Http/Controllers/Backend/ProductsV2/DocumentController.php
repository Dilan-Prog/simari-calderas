<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\ProductDocument;
use App\Models\ProductLock;
use App\Models\Products;
use App\Support\ProductAudit;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Quitar» de la Documentación técnica en la ficha SAP (20 dic 2026).
 *
 * Guardar la ficha solo reemplaza o liga documentos; nunca quitaba uno. Un renglón de product_documents cuyo
 * archivo ya no está en el servidor («PDF roto», p. ej. producto 449) se quedaba para siempre. Esto borra el
 * renglón al momento y el archivo solo si existe y ningún otro producto lo usa (un archivo faltante no es error).
 */
class DocumentController extends Controller
{
    public function destroy(Request $request, int $id, int $doc): JsonResponse
    {
        $product = Products::findOrFail($id);
        $document = ProductDocument::where('product_id', $product->id)->find($doc);
        if (! $document) {
            return response()->json(['message' => 'El documento ya no está en este producto. Recarga la ficha.'], 404);
        }

        if (class_exists(ProductLock::class) && ($locked = ProductLock::conflictResponse($product, $request))) {
            return $locked;
        }

        $before = $this->snapshot($product);
        $wasBroken = $document->fileMissing();
        $path = trim((string) $document->path);
        $document->delete();

        if ($path !== '' && ! ProductDocument::where('path', $path)->exists()) {
            $this->deleteFile($path);
        }

        ProductAudit::log($product, 'documents', $before, $this->snapshot($product));
        // El indicador «PDF rotos» del Índice cachea por petición; que no quede viejo si algo lo lee después.
        $request->attributes->remove('sap_broken_docs');

        $label = ProductDocument::typeLabel((string) $document->type);

        return response()->json([
            'ok' => true,
            'message' => $label . ' quitado' . ($wasBroken ? ' (era un PDF roto).' : '.'),
            'type' => $document->type,
            'count' => ProductDocument::where('product_id', $product->id)->count(),
            'brokenDocs' => ProductDocument::where('product_id', $product->id)->get()
                ->filter(fn (ProductDocument $d) => $d->fileMissing())
                ->map(fn (ProductDocument $d) => ProductDocument::typeLabel((string) $d->type))
                ->unique()->values()->all(),
        ]);
    }

    /** Misma forma que la bitácora de ProductController::relatedAuditSnapshot() para documentos. */
    private function snapshot(Products $product): array
    {
        return ProductDocument::where('product_id', $product->id)->orderBy('type')->get(['type', 'original_name'])
            ->mapWithKeys(fn ($d) => [$d->type => $d->original_name])->all();
    }

    /** Borra el archivo solo si existe y está dentro de la carpeta de subidas (o la ubicación vieja en public/). */
    private function deleteFile(string $path): void
    {
        $full = realpath(UploadPath::full($path));
        if (! $full || ! is_file($full)) {
            return;
        }
        $inside = false;
        foreach (array_unique([UploadPath::base(), public_path()]) as $root) {
            $root = realpath($root);
            if ($root && str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
                $inside = true;
                break;
            }
        }
        if ($inside) {
            @unlink($full);
        }
    }
}
