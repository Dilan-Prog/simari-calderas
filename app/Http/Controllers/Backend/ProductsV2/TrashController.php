<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Services\Products\ProductDependencies;
use App\Services\Products\ProductTrash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Papelera de Productos (vista SAP, fase 6): lista, Restaurar (uno, varios o todos) y
 * «Eliminar definitivamente» (uno o varios; pide escribir el SKU en el navegador y revisa los
 * bloqueos otra vez). Lo que lleva más de 30 días lo purga `products:purge-trash`.
 */
class TrashController extends Controller
{
    private const MAX_IDS = 200;

    public function __construct(private ProductTrash $trash, private ProductDependencies $dependencies)
    {
    }

    public function index()
    {
        $user = auth()->user();

        return view('admin.products-v2.trash', [
            'canRestore' => $user && $user->hasPermission('products', 'edit'),
            'canPurge'   => $user && $user->hasPermission('products', 'delete'),
            'days'       => ProductTrash::DAYS,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $products = Products::onlyTrashed()
            ->withCount(['images', 'documents'])
            ->with('category:id,name')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
                $query->where(fn ($w) => $w->where('sku', 'like', $like)->orWhere('name', 'like', $like));
            })
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->limit(1000)
            ->get(['id', 'sku', 'name', 'price', 'is_active', 'category_id', 'deleted_at', 'deleted_by']);

        $users = DB::table('users')
            ->whereIn('id', $products->pluck('deleted_by')->filter()->unique()->values())
            ->get(['id', 'first_name', 'last_name'])
            ->keyBy('id');

        $rows = $products->map(function (Products $p) use ($users) {
            $u = $p->deleted_by ? ($users[$p->deleted_by] ?? null) : null;
            $left = ProductTrash::daysLeft($p);

            return [
                'id'         => $p->id,
                'sku'        => $p->sku,
                'name'       => $p->name,
                'price'      => (float) $p->price,
                'deleted_at' => optional($p->deleted_at)->toIso8601String(),
                'deleted_by' => $u ? trim($u->first_name . ' ' . $u->last_name) : null,
                'days_left'  => $left,
                'purge_label'=> $left <= 0 ? 'Hoy' : ($left === 1 ? 'En 1 día' : "En {$left} días"),
                'files'      => ['images' => (int) $p->images_count, 'documents' => (int) $p->documents_count],
                'category'   => optional($p->category)->name,
                'status'     => $p->is_active ? 'Activo' : 'Inactivo',
                'purge_at'   => $p->deleted_at ? $p->deleted_at->copy()->addDays(ProductTrash::DAYS)->toIso8601String() : null,
            ];
        })->values();

        return response()->json([
            'rows'  => $rows,
            'total' => Products::onlyTrashed()->count(),
            'days'  => ProductTrash::DAYS,
        ]);
    }

    /** POST ids[] (o all=1) → los regresa al catálogo con el estatus que tenían. */
    public function restore(Request $request): JsonResponse
    {
        $ids = $request->boolean('all')
            ? Products::onlyTrashed()->pluck('id')->all()
            : $this->ids($request);

        $done = $ids ? $this->trash->restore($ids) : [];
        $n = count($done);

        return response()->json([
            'ok'      => $n > 0,
            'ids'     => $done,
            'count'   => $n,
            'message' => $n === 0
                ? 'No había nada que restaurar.'
                : ($n === 1 ? 'Se restauró 1 producto al catálogo.' : "Se restauraron {$n} productos al catálogo."),
        ], $n === 0 ? 422 : 200);
    }

    /** POST ids[] → borrado definitivo de los que siguen sin bloqueos; los demás se reportan. */
    public function purge(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $trashedIds = Products::onlyTrashed()->whereIn('id', $ids)->pluck('id')->all();
        $report = $this->dependencies->forIds($trashedIds, true);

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
            $product = Products::onlyTrashed()->find($entry['id']);
            if (! $product) {
                continue;
            }
            try {
                $this->trash->purge($product);
                $deleted[] = ['id' => $entry['id'], 'sku' => $entry['sku'], 'name' => $entry['name']];
            } catch (\Illuminate\Database\QueryException $e) {
                report($e);
                $skipped[] = ['id' => $entry['id'], 'sku' => $entry['sku'], 'name' => $entry['name'], 'reason' => 'otros registros lo usan'];
            }
        }

        $nd = count($deleted);
        $ns = count($skipped);
        $message = $nd === 1 ? 'Se eliminó definitivamente «' . $deleted[0]['name'] . '».' : "Se eliminaron definitivamente {$nd} productos.";
        if ($nd === 0) {
            $message = 'No se eliminó ningún producto.';
        }
        if ($ns) {
            $message .= ' ' . ($ns === 1 ? '1 sigue en la papelera' : "{$ns} siguen en la papelera") . ' porque ahora se usan en otros documentos.';
        }

        return response()->json([
            'ok'      => $nd > 0,
            'deleted' => $deleted,
            'skipped' => $skipped,
            'message' => $message,
        ], $nd === 0 && $ns > 0 ? 422 : 200);
    }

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
}
