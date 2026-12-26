<?php

namespace App\Http\Controllers\Backend\GalleryV2;

use App\Http\Controllers\Backend\GalleryController;
use App\Http\Controllers\Controller;
use App\Models\GalleryImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Galería v2 — Eliminar (definitivo): borra el registro de la biblioteca y su archivo (GalleryController::destroy).
 * No deja si algún registro del sistema usa la imagen, con cualquiera de las formas en que se guarda su dirección.
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $rows = $this->rows($request);
        $one = count($rows) === 1 ? reset($rows) : null;

        return response()->json([
            'items' => array_map(fn ($r) => [
                'id' => $r['id'],
                'label' => $r['name'],
                'meta' => ListController::status($r)[0],
                'blockers' => $this->blockers($r),
                'warnings' => $this->warnings($r),
            ], array_values($rows)),
            'note' => ($one && $one['dup'] ? 'Para quedarte con una sola de las repetidas usa Duplicados: cambia la imagen donde se usa y luego borra la copia. ' : '') . 'Queda registrado en Auditoría.',
            'confirm' => $one['name'] ?? null,
            'alternative' => null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $rows = $this->rows($request);
        if (count($rows) === 1 && mb_strtolower(trim((string) $request->input('confirm'))) !== mb_strtolower(trim(reset($rows)['name']))) {
            return response()->json(['message' => 'Escribe el nombre «' . reset($rows)['name'] . '» para confirmar.', 'errors' => ['confirm' => ['Escribe el nombre para confirmar.']]], 422);
        }
        $deleted = [];
        $skipped = [];
        foreach ($rows as $r) {
            $why = $this->blockers($r);
            if ($why) {
                $skipped[] = ['id' => $r['id'], 'label' => $r['name'], 'reason' => $why[0]];

                continue;
            }
            foreach ($r['gallery_ids'] as $i => $gid) {
                // El primero borra también el archivo; los demás son registros del mismo archivo.
                $i === 0 ? app(GalleryController::class)->destroy((string) $gid) : GalleryImage::find($gid)?->delete();
            }
            $deleted[] = $r['id'];
        }
        if (! $deleted) {
            return response()->json(['message' => $skipped ? $skipped[0]['label'] . ': ' . $skipped[0]['reason'] . '.' : 'La imagen ya no existe.', 'deleted' => [], 'skipped' => $skipped], 422);
        }
        $n = count($deleted);

        return response()->json(['ok' => true, 'deleted' => $deleted, 'skipped' => $skipped, 'message' => $n === 1 ? 'Imagen eliminada.' : $n . ' imágenes eliminadas.']);
    }

    private function blockers(array $r): array
    {
        $uses = array_merge($r['uses'], ImageIndex::textUsages($r['path']));
        $names = array_values(array_unique(array_map(fn ($u) => $u['kind'] . ' «' . $u['name'] . '»', $uses)));
        $n = count(array_unique(array_column($uses, 'key')));
        $out = $n ? ['Se usa en ' . $n . ' ' . ($n === 1 ? 'lugar' : 'lugares') . ' (' . implode(', ', array_slice($names, 0, 3)) . ($n > 3 ? '…' : '') . '): cámbiala ahí primero'] : [];
        if (! $r['gallery_ids'] && ! $out) {
            $out[] = 'No está en la biblioteca: se quita desde el registro que la usa';
        }

        return $out;
    }

    private function warnings(array $r): array
    {
        $out = ['El archivo se borra del servidor: quien tenga su dirección verá la imagen rota'];
        if (count($r['gallery_ids']) > 1) {
            $out[] = 'Se subió ' . count($r['gallery_ids']) . ' veces: se borran todos sus registros';
        }
        if ($r['dup']) {
            $out[] = 'Tiene ' . (count($r['dup']['paths']) - 1) . ' imagen(es) casi igual(es); esas no se tocan';
        }

        return $out;
    }

    private function rows(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']]);

        return array_intersect_key(ImageIndex::all(), array_flip(array_map('intval', $data['ids'])));
    }
}
