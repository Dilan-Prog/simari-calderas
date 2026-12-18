<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Services\Products\ProductDependencies;
use App\Services\Products\ProductTrash;
use App\Support\ActivityContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Eliminar de la vista SAP de Productos (v2): «Dónde se usa», «Desactivar en su lugar» (con
 * Deshacer) y mandar a la papelera los que no tienen bloqueos (fase 6: 30 días, se restauran desde
 * la Papelera, que es donde vive el borrado definitivo). Ver ProductTrash.
 */
class DeleteController extends Controller
{
    /** Máximo de productos por petición (la selección del listado es acotada). */
    private const MAX_IDS = 200;

    /** Minutos que dura el «Deshacer» de una desactivación. */
    private const UNDO_MINUTES = 10;

    public function __construct(private ProductDependencies $dependencies, private ProductTrash $trash)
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

    /**
     * POST ids[] → manda a la papelera los que no tienen bloqueos (30 días, se pueden restaurar);
     * los demás se reportan como omitidos. El borrado definitivo vive en la Papelera (TrashController).
     */
    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $report = $this->dependencies->forIds($ids);

        $movable = [];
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
            $movable[$entry['id']] = ['id' => $entry['id'], 'sku' => $entry['sku'], 'name' => $entry['name']];
        }

        $trashedIds = $movable ? $this->trash->trash(Products::whereIn('id', array_keys($movable))->get()) : [];
        $deleted = array_values(array_intersect_key($movable, array_flip($trashedIds)));

        $nd = count($deleted);
        $ns = count($skipped);
        $message = $nd === 1
            ? '«' . $deleted[0]['name'] . '» se movió a la papelera.'
            : "{$nd} productos se movieron a la papelera.";
        if ($nd === 0) {
            $message = 'No se eliminó ningún producto.';
        }
        if ($ns) {
            $message .= ' ' . ($ns === 1 ? '1 no se pudo eliminar' : "{$ns} no se pudieron eliminar") . ' porque se usan en otros documentos.';
        }
        if ($nd) {
            $message .= ' Están en la papelera ' . ProductTrash::DAYS . ' días.';
        }

        return response()->json([
            'ok'       => $nd > 0,
            'deleted'  => $deleted,
            'skipped'  => $skipped,
            'in_trash' => true,
            'message'  => $message,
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
}
