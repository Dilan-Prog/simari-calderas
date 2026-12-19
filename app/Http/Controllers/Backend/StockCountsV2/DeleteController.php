<?php

namespace App\Http\Controllers\Backend\StockCountsV2;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\StockCount;
use App\Services\StockCountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Diálogo Eliminar de Conteos v2 (diseño M.eliminar, modo «definitivo»): solo se eliminan conteos abiertos o en conteo;
 * las líneas se borran en cascada. Bloquea el estado cerrado / ajustado (y los movimientos de ajuste ligados).
 * Avisos: diferencias capturadas por ajustar y líneas capturadas. Queda en Auditoría (LogsActivity).
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request, StockCountService $service): JsonResponse
    {
        $ids = $this->ids($request);
        $list = ListController::filtered([])->whereIn('stock_counts.id', $ids)->get()->keyBy('id');
        $moves = InventoryMovement::where('reference_type', StockCount::class)->whereIn('reference_id', $ids)
            ->selectRaw('reference_id, COUNT(*) AS n')->groupBy('reference_id')->pluck('n', 'reference_id');

        $items = [];
        foreach ($ids as $id) {
            $c = $list->get($id);
            if (! $c) {
                continue;
            }
            $row = ListController::row($c);
            $blockers = [];
            $warnings = [];
            if (! $row['deletable']) {
                $blockers[] = 'Estatus «' . ($c->status === 'cerrado' ? 'Cerrado · por ajustar' : $row['status_label']) . '»: solo se pueden eliminar conteos abiertos o en conteo';
            }
            $nm = (int) ($moves[$id] ?? 0);
            if ($nm) {
                $blockers[] = $nm . ' ' . ($nm === 1 ? 'movimiento de ajuste ligado' : 'movimientos de ajuste ligados') . ' al conteo';
            }
            if ($row['diffs']) {
                $r = $service->report($c);
                $warnings[] = $row['diffs'] . ' ' . ($row['diffs'] === 1 ? 'diferencia' : 'diferencias') . ' capturadas sin ajustar (' . self::money($r['total_net']) . ')';
            }
            if ($row['done']) {
                $warnings[] = $row['done'] . ' ' . ($row['done'] === 1 ? 'línea capturada (se borra en cascada)' : 'líneas capturadas (se borran en cascada)');
            } elseif ($row['total']) {
                $warnings[] = $row['total'] . ' ' . ($row['total'] === 1 ? 'línea por contar (se borra en cascada)' : 'líneas por contar (se borran en cascada)');
            }
            $items[] = [
                'id' => $c->id,
                'label' => $c->number,
                'meta' => $row['warehouse'] . ' · ' . $row['status_label'] . ' · ' . $row['progress'],
                'deletable' => ! $blockers,
                'blockers' => $blockers,
                'warnings' => $warnings,
                'alternative' => $c->status === 'cerrado' ? 'Un conteo cerrado se termina con «Generar ajustes».' : null,
            ];
        }

        return response()->json(['items' => $items, 'note' => 'Solo se eliminan conteos que aún no generan ajustes (abiertos o en conteo). Queda registrado en Auditoría.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $list = StockCount::whereIn('id', $ids)->orderBy('id')->get();
        if ($list->isEmpty()) {
            return response()->json(['message' => 'Los conteos ya no existen.', 'deleted' => []], 404);
        }
        $deleted = [];
        $blocked = [];
        foreach ($list as $c) {
            if (! in_array($c->status, ['abierto', 'en_conteo'], true)) {
                $blocked[] = ['id' => $c->id, 'number' => $c->number, 'reason' => 'Solo se eliminan conteos abiertos o en conteo.'];
                continue;
            }
            DB::transaction(function () use ($c) {
                $c->lines()->delete();
                $c->delete();
            });
            $deleted[] = $c->id;
        }
        if (! $deleted) {
            return response()->json(['message' => 'No se eliminó: ' . $blocked[0]['number'] . ' · ' . $blocked[0]['reason'], 'deleted' => [], 'blocked' => $blocked], 422);
        }
        $msg = count($deleted) === 1 ? 'Se eliminó 1 conteo' : 'Se eliminaron ' . count($deleted) . ' conteos';
        if ($blocked) {
            $msg .= ' · ' . count($blocked) . ' sin cambio (ya cerrados)';
        }

        return response()->json(['deleted' => $deleted, 'blocked' => $blocked, 'message' => $msg]);
    }

    public static function money(float $v): string
    {
        return ($v < 0 ? '−$' : '$') . number_format(abs($v), 2, '.', ',');
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
