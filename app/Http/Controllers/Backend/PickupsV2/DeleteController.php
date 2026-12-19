<?php

namespace App\Http\Controllers\Backend\PickupsV2;

use App\Http\Controllers\Controller;
use App\Models\Pickup;
use App\Services\Erp\DocumentFlow;
use App\Support\PickupStatus;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Recolecciones v2 — Eliminar (M.eliminar de Logistica-pickups.dc.html): misma regla que el clásico, solo
 * «Programada» o «Cancelada». Avisa lo que se borra en cascada (partidas, fotos, bitácora) y quita los enlaces del
 * flujo de documentos. Con una sola recolección abierta ofrece «Cancelar en su lugar» (transición a Cancelada).
 */
class DeleteController extends Controller
{
    public const DELETABLE = ['programada', 'cancelada'];

    public function dependencies(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $pickups = Pickup::with(['customer', 'supplier'])->withCount(['items', 'evidences', 'statusLogs'])->whereIn('id', $ids)->get();
        $alt = null;
        if ($pickups->count() === 1 && ($p = $pickups->first()) && in_array('cancelada', PickupStatus::allowedTransitions($p->status), true)) {
            $alt = [
                'label' => 'Cambiar estatus a Cancelada', 'url' => route('admin.pickups-v2.status'), 'method' => 'POST',
                'body' => ['ids' => [$p->id], 'status' => 'cancelada', 'note' => 'Cancelada desde el diálogo Eliminar'],
                'message' => 'Recolección cancelada: se conserva con su historial.',
            ];
        }

        return response()->json([
            'items' => $pickups->map(fn (Pickup $p) => $this->item($p))->values(),
            'note' => 'Se borra la recolección con sus partidas, fotos y bitácora; las requisiciones ligadas no cambian. Queda registrado en Auditoría.',
            'alternative' => $alt,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $deleted = [];
        $skipped = [];
        foreach (Pickup::whereIn('id', $ids)->get() as $p) {
            if (! in_array($p->status, self::DELETABLE, true)) {
                $skipped[] = ['id' => $p->id, 'label' => $p->number, 'reason' => $this->blockText($p)];
                continue;
            }
            DB::transaction(function () use ($p) {
                DocumentFlow::unlinkAll($p);
                $p->delete();
            });
            $deleted[] = $p->id;
        }
        if (! $deleted && $skipped) {
            return response()->json(['message' => $skipped[0]['reason'], 'deleted' => [], 'skipped' => $skipped], 422);
        }
        $n = count($deleted);

        return response()->json([
            'ok' => true, 'deleted' => $deleted, 'skipped' => $skipped,
            'message' => $n === 1 ? 'Recolección eliminada.' : $n . ' recolecciones eliminadas.',
        ]);
    }

    private function item(Pickup $p): array
    {
        $w = [];
        if ($p->items_count) {
            $w[] = $p->items_count . ' ' . ($p->items_count === 1 ? 'partida' : 'partidas') . ' — se borran en cascada';
        }
        if ($p->evidences_count) {
            $w[] = $p->evidences_count . ' ' . ($p->evidences_count === 1 ? 'foto' : 'fotos') . ' de evidencia — se quitan de la recolección (el archivo queda en el servidor)';
        }
        if ($p->signed_at) {
            $w[] = 'Firma de ' . ($p->signed_by_name ?: 'quien entrega') . ' — se borra';
        }
        if ($p->status_logs_count) {
            $w[] = 'Bitácora de estatus (' . $p->status_logs_count . ' ' . ($p->status_logs_count === 1 ? 'movimiento' : 'movimientos') . ') — se borra en cascada';
        }

        return [
            'id' => $p->id,
            'label' => $p->number . ' · ' . $p->counterpartLabel(),
            'meta' => PickupStatus::label($p->status) . ($p->scheduled_date ? ' · ' . SapDate::d($p->scheduled_date) : ''),
            'blockers' => in_array($p->status, self::DELETABLE, true) ? [] : [$this->blockText($p)],
            'warnings' => $w,
        ];
    }

    private function blockText(Pickup $p): string
    {
        return 'Estatus «' . PickupStatus::label($p->status) . '»: solo se pueden eliminar recolecciones programadas o canceladas';
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
