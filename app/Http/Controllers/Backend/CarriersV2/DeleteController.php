<?php

namespace App\Http\Controllers\Backend\CarriersV2;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Pickup;
use App\Models\Shipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Paqueterías v2 — Eliminar (M.eliminar de Logistica-carriers.dc.html, modo «definitivo»): bloquea si hay envíos
 * (shipments.carrier_id tiene FK restrict; el clásico tronaba con error de base de datos), avisa de las recolecciones
 * (pickups.carrier_id no tiene FK: se dejan sin paquetería), pide escribir el código para confirmar (una sola fila) y
 * ofrece «Desactivar en su lugar».
 */
class DeleteController extends Controller
{
    public function dependencies(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $carriers = Delivery::whereIn('id', $ids)->orderBy('name')->get();
        $ships = Shipment::whereIn('carrier_id', $ids)->selectRaw('carrier_id, count(*) as c')->groupBy('carrier_id')->pluck('c', 'carrier_id');
        $picks = Pickup::whereIn('carrier_id', $ids)->selectRaw('carrier_id, count(*) as c')->groupBy('carrier_id')->pluck('c', 'carrier_id');

        $items = $carriers->map(function (Delivery $c) use ($ships, $picks) {
            $s = (int) ($ships[$c->id] ?? 0);
            $p = (int) ($picks[$c->id] ?? 0);

            return [
                'id' => $c->id,
                'label' => $c->name . ' · ' . $c->code,
                'meta' => $c->is_active ? 'Activa' : 'Inactiva',
                'blockers' => $s ? [$s . ' ' . ($s === 1 ? 'envío usa' : 'envíos usan') . ' esta paquetería'] : [],
                'warnings' => [$p ? $p . ' ' . ($p === 1 ? 'recolección queda' : 'recolecciones quedan') . ' sin paquetería' : '0 recolecciones'],
            ];
        })->values();

        $one = $carriers->count() === 1 ? $carriers->first() : null;

        return response()->json([
            'items' => $items,
            'note' => 'No se puede eliminar si tiene envíos registrados; si ya no se usa, mejor desactívala. Queda registrado en Auditoría.',
            'confirm' => $one?->code,
            'alternative' => $one && $one->is_active ? [
                'label' => 'Desactivar en su lugar', 'url' => route('admin.carriers-v2.bulk'), 'method' => 'POST',
                'body' => ['action' => 'deactivate', 'ids' => [$one->id]],
                'message' => 'Paquetería desactivada: ya no aparece al crear envíos ni recolecciones.',
            ] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $carriers = Delivery::whereIn('id', $ids)->get();
        if ($carriers->count() === 1 && mb_strtoupper(trim((string) $request->input('confirm'))) !== mb_strtoupper($carriers->first()->code)) {
            return response()->json(['message' => 'Escribe el código «' . $carriers->first()->code . '» para confirmar.', 'errors' => ['confirm' => ['Escribe el código para confirmar.']]], 422);
        }
        $deleted = [];
        $skipped = [];
        foreach ($carriers as $c) {
            $s = Shipment::where('carrier_id', $c->id)->count();
            if ($s) {
                $skipped[] = ['id' => $c->id, 'label' => $c->name, 'reason' => $s . ' ' . ($s === 1 ? 'envío usa' : 'envíos usan') . ' esta paquetería'];
                continue;
            }
            DB::transaction(function () use ($c) {
                Pickup::where('carrier_id', $c->id)->update(['carrier_id' => null]);
                $c->delete();
            });
            $deleted[] = $c->id;
        }
        if (! $deleted && $skipped) {
            return response()->json(['message' => $skipped[0]['reason'] . ': desactívala en su lugar.', 'deleted' => [], 'skipped' => $skipped], 422);
        }
        $n = count($deleted);

        return response()->json([
            'ok' => true, 'deleted' => $deleted, 'skipped' => $skipped,
            'message' => $n === 1 ? 'Paquetería eliminada.' : $n . ' paqueterías eliminadas.',
        ]);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
