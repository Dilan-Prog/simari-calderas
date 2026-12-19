<?php

namespace App\Http\Controllers\Backend\ShipmentsV2;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\Erp\DocumentFlow;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Envíos v2 — Eliminar (M.eliminar, modo «definitivo»): solo envíos en «Preparando» o «Enviado» (misma regla que el
 * listado clásico); la orden o requisición no cambia de estatus; la bitácora de estatus se borra en cascada. A
 * diferencia del clásico, también quita los enlaces del flujo de documentos (hallazgo del diseño: el envío B2B
 * dejaba su enlace huérfano). Queda registrado en Auditoría (LogsActivity del modelo).
 */
class DeleteController extends Controller
{
    public const DELETABLE = ['preparando', 'enviado'];

    public function dependencies(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $items = Shipment::with(['storeOrder', 'carrier'])->withCount('statusLogs')->whereIn('id', $ids)->get()
            ->map(fn (Shipment $s) => $this->item($s))->values();

        return response()->json([
            'items' => $items,
            'note' => 'Se borra el envío y su bitácora de estatus; la orden o requisición no cambia de estatus. Queda registrado en Auditoría.',
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $deleted = [];
        $skipped = [];
        foreach (Shipment::with('storeOrder')->whereIn('id', $ids)->get() as $s) {
            $label = $s->documentNumber() ?: ('ENV-' . $s->id);
            if (! in_array($s->status, self::DELETABLE, true)) {
                $skipped[] = ['id' => $s->id, 'label' => $label, 'reason' => $this->blockText($s)];
                continue;
            }
            DB::transaction(function () use ($s) {
                DocumentFlow::unlinkAll($s);
                $s->delete();
            });
            $deleted[] = $s->id;
        }
        if (! $deleted && $skipped) {
            return response()->json(['message' => $skipped[0]['reason'], 'deleted' => [], 'skipped' => $skipped], 422);
        }
        $n = count($deleted);

        return response()->json([
            'ok' => true, 'deleted' => $deleted, 'skipped' => $skipped,
            'message' => $n === 1 ? 'Envío eliminado.' : $n . ' envíos eliminados.',
        ]);
    }

    private function item(Shipment $s): array
    {
        $label = $s->documentNumber() ?: ('ENV-' . $s->id);
        $warnings = [];
        if ($s->store_order_id) {
            $warnings[] = 'Orden de tienda ' . $label . ' (no cambia de estatus al borrar)';
        } elseif ($s->order_number_ref || $s->shippable_id) {
            $warnings[] = 'Requisición ' . $label . ' (no cambia de estatus al borrar; se quita el enlace del flujo de documentos)';
        }
        $warnings[] = 'Bitácora de estatus' . ($s->status_logs_count ? ' (' . $s->status_logs_count . ' ' . ($s->status_logs_count === 1 ? 'movimiento' : 'movimientos') . ')' : '') . ' — se borra en cascada';

        return [
            'id' => $s->id,
            'label' => $label . ($s->guia ? ' · ' . $s->guia : ''),
            'meta' => ShipmentCatalog::label($s->status) . ($s->fecha_envio ? ' · ' . SapDate::d($s->fecha_envio) : ''),
            'blockers' => in_array($s->status, self::DELETABLE, true) ? [] : [$this->blockText($s)],
            'warnings' => $warnings,
        ];
    }

    private function blockText(Shipment $s): string
    {
        return 'Estatus «' . ShipmentCatalog::label($s->status) . '»: solo se pueden eliminar envíos en preparando o enviado';
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
