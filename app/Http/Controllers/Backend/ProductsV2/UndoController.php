<?php

namespace App\Http\Controllers\Backend\ProductsV2;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Models\SystemLog;
use App\Support\ActivityContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Deshacer» el último lote (vista SAP, fase 6). Lee de system_logs las filas de ese batch_id y
 * regresa cada campo a su valor anterior, solo si nadie lo cambió después (si el valor actual ya no
 * es el que dejó el lote, ese campo se omite y se reporta). Disponible 15 minutos, para quien hizo
 * el lote o un administrador. Solo columnas del producto: categorías adicionales, proveedores,
 * imágenes y demás relaciones no se deshacen aquí.
 */
class UndoController extends Controller
{
    public const MINUTES = 15;

    public const SOURCE = 'lote-deshacer';

    /** Columnas que no se tocan al deshacer aunque aparezcan en la bitácora. */
    private const NEVER = ['id', 'created_at', 'updated_at', 'deleted_at', 'deleted_by', 'slug', 'sku'];

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate(['batch_id' => ['required', 'string', 'max:64']]);
        $batch = $data['batch_id'];

        if (! Schema::hasColumn('system_logs', 'batch_id')) {
            return response()->json(['ok' => false, 'message' => 'Este lote no se puede deshacer.'], 410);
        }

        $logs = SystemLog::query()
            ->where('batch_id', $batch)
            ->where('entity_type', 'product')
            ->where('action', 'updated')
            ->orderByDesc('id')
            ->get();

        if ($logs->isEmpty()) {
            return response()->json(['ok' => false, 'message' => 'No se encontró ese lote.'], 404);
        }

        $user = auth()->user();
        $owner = (int) $logs->first()->performed_by_user_id;
        if ($owner !== (int) $user->id && ! $user->isAdmin()) {
            return response()->json(['ok' => false, 'message' => 'Solo quien hizo el lote o un administrador puede deshacerlo.'], 403);
        }

        $startedAt = $logs->min('performed_at');
        if (! $startedAt || $startedAt->lt(now()->subMinutes(self::MINUTES))) {
            return response()->json(['ok' => false, 'message' => 'Ya no se puede deshacer: pasaron más de ' . self::MINUTES . ' minutos.'], 410);
        }

        if (! Cache::add('sap-products:bulk-undone:' . $batch, 1, now()->addMinutes(self::MINUTES * 2))) {
            return response()->json(['ok' => false, 'message' => 'Ese lote ya se deshizo.'], 409);
        }

        $columns = array_flip(Schema::getColumnListing('products'));
        $byProduct = $logs->groupBy('entity_id');
        $products = Products::whereIn('id', $byProduct->keys())->get()->keyBy('id');

        $restored = 0;
        $skipped = [];
        $touched = [];

        ActivityContext::run(self::SOURCE, function () use ($byProduct, $products, $columns, &$restored, &$skipped, &$touched) {
            DB::transaction(function () use ($byProduct, $products, $columns, &$restored, &$skipped, &$touched) {
                foreach ($byProduct as $productId => $productLogs) {
                    $p = $products->get($productId);
                    if (! $p) {
                        $skipped[] = ['id' => (int) $productId, 'sku' => null, 'field' => null, 'reason' => 'El producto ya no está en el catálogo.'];
                        continue;
                    }
                    // Del más reciente al más viejo: si el lote tocó un campo dos veces, queda el valor de antes del lote.
                    $handled = [];
                    foreach ($productLogs as $log) {
                        $old = is_array($log->old_value) ? $log->old_value : [];
                        $new = is_array($log->new_value) ? $log->new_value : [];
                        foreach ($new as $field => $value) {
                            if (in_array($field, self::NEVER, true)) {
                                continue;
                            }
                            if (! isset($columns[$field]) || ! array_key_exists($field, $old)) {
                                $skipped[] = ['id' => $p->id, 'sku' => $p->sku, 'field' => $field, 'reason' => 'No se deshace desde aquí.'];
                                continue;
                            }
                            if (isset($handled[$field])) {
                                if ($handled[$field] === 'ok') {
                                    $p->setAttribute($field, $old[$field]);
                                }
                                continue;
                            }
                            if (! HistoryController::sameValue($p->getAttribute($field), $value)) {
                                $handled[$field] = 'skip';
                                $skipped[] = ['id' => $p->id, 'sku' => $p->sku, 'field' => $field, 'reason' => 'Cambió después del lote.'];
                                continue;
                            }
                            $handled[$field] = 'ok';
                            $p->setAttribute($field, $old[$field]);
                            $restored++;
                        }
                    }
                    if ($p->isDirty()) {
                        $p->save();
                        $touched[] = $p->id;
                    }
                }
            });
        });

        $nt = count($touched);
        $ns = count($skipped);
        $message = $nt
            ? 'Se deshizo el lote: ' . $nt . ' ' . ($nt === 1 ? 'producto quedó' : 'productos quedaron') . ' como estaban.'
            : 'No se deshizo nada.';
        if ($ns) {
            $message .= ' ' . $ns . ' ' . ($ns === 1 ? 'cambio se omitió' : 'cambios se omitieron') . ' porque cambiaron después o no se deshacen desde aquí.';
        }
        if (! $nt) {
            Cache::forget('sap-products:bulk-undone:' . $batch);
        }

        return response()->json([
            'ok'       => $nt > 0,
            'ids'      => $touched,
            'restored' => $restored,
            'skipped'  => $skipped,
            'message'  => $message,
        ], $nt ? 200 : 422);
    }

}
