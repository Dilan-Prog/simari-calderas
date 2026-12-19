<?php

namespace App\Http\Controllers\Backend\WarehouseTransfersV2;

use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\WarehouseTransfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Diálogo Eliminar de Traspasos v2 (diseño M.eliminar, modo «definitivo»): solo se eliminan traspasos en borrador;
 * las partidas se borran en cascada. Bloquean: estado distinto de borrador y movimientos de inventario ligados.
 * Alternativa del diseño: «Cancelar traspaso» (en tránsito regresa el stock al origen). Queda en Auditoría (LogsActivity).
 */
class DeleteController extends Controller
{
    /** {ids[]} → {items:[{id,label,meta,status,deletable,blockers[],warnings[]}]} */
    public function dependencies(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $list = ListController::filtered([])->whereIn('warehouse_transfers.id', $ids)->get()->keyBy('id');
        $moves = InventoryMovement::where('reference_type', WarehouseTransfer::class)->whereIn('reference_id', $ids)
            ->selectRaw('reference_id, COUNT(*) AS n')->groupBy('reference_id')->pluck('n', 'reference_id');

        $items = [];
        foreach ($ids as $id) {
            $t = $list->get($id);
            if (! $t) {
                continue;
            }
            $row = ListController::row($t);
            $blockers = [];
            $warnings = [];
            if ($t->status !== 'borrador') {
                $blockers[] = 'Estatus «' . $row['status_label'] . '»: solo se pueden eliminar traspasos en borrador';
            }
            $nm = (int) ($moves[$id] ?? 0);
            if ($nm) {
                $blockers[] = $nm . ' ' . ($nm === 1 ? 'movimiento de inventario ligado' : 'movimientos de inventario ligados') . ' al traspaso';
            }
            if ($row['lines']) {
                $warnings[] = $row['lines'] . ' ' . ($row['lines'] === 1 ? 'partida del traspaso (se borra en cascada)' : 'partidas del traspaso (se borran en cascada)');
            }
            $items[] = [
                'id' => $t->id,
                'label' => $t->number,
                'meta' => $row['route'] . ' · ' . $row['status_label'] . ' · ' . $row['date'],
                'deletable' => ! $blockers,
                'blockers' => $blockers,
                'warnings' => $warnings,
                'alternative' => $row['can_cancel'] && $t->status === 'en_transito'
                    ? 'Alternativa: «Cancelar traspaso» regresa las ' . $row['lines'] . ' partidas a ' . ($t->fromWarehouse?->name ?? 'el origen') . ' con una entrada de reversa.'
                    : ($t->status === 'recibido' ? 'Un traspaso recibido ya no se puede cancelar ni eliminar.' : null),
            ];
        }

        return response()->json([
            'items' => $items,
            'note' => 'Solo se pueden eliminar traspasos en borrador; los enviados se cancelan y el stock regresa al origen. Queda registrado en Auditoría.',
        ]);
    }

    /** {ids[]}: elimina definitivamente los borradores; los demás quedan sin cambio. */
    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $list = WarehouseTransfer::whereIn('id', $ids)->orderBy('id')->get();
        if ($list->isEmpty()) {
            return response()->json(['message' => 'Los traspasos ya no existen.', 'deleted' => []], 404);
        }
        $deleted = [];
        $blocked = [];
        foreach ($list as $t) {
            $hasMoves = InventoryMovement::where('reference_type', WarehouseTransfer::class)->where('reference_id', $t->id)->exists();
            if ($t->status !== 'borrador' || $hasMoves) {
                $blocked[] = ['id' => $t->id, 'number' => $t->number, 'reason' => 'Solo se eliminan traspasos en borrador.'];
                continue;
            }
            DB::transaction(function () use ($t) {
                $t->lines()->delete();
                $t->delete();
            });
            $deleted[] = $t->id;
        }
        if (! $deleted) {
            return response()->json(['message' => 'No se eliminó: ' . $blocked[0]['number'] . ' · ' . $blocked[0]['reason'], 'deleted' => [], 'blocked' => $blocked], 422);
        }
        $msg = count($deleted) === 1 ? 'Se eliminó 1 traspaso' : 'Se eliminaron ' . count($deleted) . ' traspasos';
        if ($blocked) {
            $msg .= ' · ' . count($blocked) . ' sin cambio (no estaban en borrador)';
        }

        return response()->json(['deleted' => $deleted, 'blocked' => $blocked, 'message' => $msg, 'redirect' => route('admin.warehouse-transfers-v2.index')]);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
