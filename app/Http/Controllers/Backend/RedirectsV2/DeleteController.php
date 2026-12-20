<?php

namespace App\Http\Controllers\Backend\RedirectsV2;

use App\Http\Controllers\Controller;
use App\Models\Redirect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Redirecciones v2 — Eliminar: avisa que la URL anterior vuelve a dar 404 (si nada más la atiende). */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $items = Redirect::whereIn('id', $this->ids($request))->orderBy('old_path')->get()->map(fn (Redirect $r) => [
            'id' => $r->id,
            'label' => $r->old_path,
            'meta' => '→ ' . $r->new_path,
            'blockers' => [],
            'warnings' => ['Quien abra ' . $r->old_path . ' verá «no encontrada» (404)'],
        ])->values();

        return response()->json([
            'items' => $items,
            'note' => 'Si la URL anterior está en Google o en enlaces externos, conviene dejar la redirección.',
            'confirm' => null,
            'alternative' => null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $n = Redirect::whereIn('id', $ids)->delete();

        return response()->json([
            'ok' => true, 'deleted' => $ids, 'skipped' => [],
            'message' => $n === 1 ? 'Redirección eliminada.' : $n . ' redirecciones eliminadas.',
        ]);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
