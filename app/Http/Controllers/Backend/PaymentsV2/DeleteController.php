<?php

namespace App\Http\Controllers\Backend\PaymentsV2;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\FinanceService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Diálogo Eliminar de Pagos v2 (diseño M.eliminar: modo «cancelar» con la alternativa «Eliminar definitivamente:
 * solo un pago pendiente o ya cancelado, sin aplicaciones»). Lo usan el listado y la ficha (payments-delete.js →
 * SAP.deleteDialog). Por pago:
 *  - sin aplicaciones y pendiente o cancelado → se elimina definitivamente (FinanceService::deletePayment);
 *  - con aplicaciones (aplicado / conciliado) → se cancela: los conciliados primero se desconcilian y luego se
 *    desaplican de sus documentos, que recuperan su saldo (FinanceService::cancelPayment). Avisos del diseño:
 *    documentos que se desaplican, conciliación que se quita, el comprobante queda en el historial, no se revierte.
 * Todo queda en Auditoría por LogsActivity del modelo.
 */
class DeleteController extends Controller
{
    /** {ids[]} → {items:[{id,label,meta,status,mode:eliminar|cancelar,warnings,blockers}]} */
    public function dependencies(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $pays = ListController::filtered([])->whereIn('payments.id', $ids)->with('applications')->get()->keyBy('id');

        $items = [];
        foreach ($ids as $id) {
            $p = $pays->get($id);
            if (! $p) {
                continue;
            }
            $row = ListController::row($p);
            $mode = $row['deletable'] ? 'eliminar' : 'cancelar';
            $warnings = [];
            $n = $p->applications->count();
            if ($n) {
                $docs = $p->applications->map(fn ($a) => $a->document()?->number)->filter()->take(4)->implode(', ');
                $warnings[] = ['key' => 'apps', 'label' => 'Aplicado a ' . $n . ' ' . ($n === 1 ? 'documento' : 'documentos') . ($docs ? ' (' . $docs . ($n > 4 ? '…' : '') . ')' : '') . ': se desaplica y ' . ($n === 1 ? 'recupera' : 'recuperan') . ' su saldo'];
            }
            if ($p->status === 'conciliado') {
                $warnings[] = ['key' => 'rec', 'label' => 'Está conciliado: primero se quita la conciliación'];
            }
            if ($mode === 'cancelar' && $p->proof_path) {
                $warnings[] = ['key' => 'proof', 'label' => 'El comprobante se conserva en el historial del pago'];
            }
            if ($mode === 'cancelar') {
                $warnings[] = ['key' => 'final', 'label' => 'La cancelación no se puede revertir: para volver a aplicarlo registra un pago nuevo'];
            }

            $items[] = [
                'id' => $p->id,
                'label' => $p->number,
                'meta' => implode(' · ', array_filter([
                    $row['direction_label'], $row['party'], ListController::money($row['amount']) . ' ' . $row['currency'], $row['payment_date'],
                ])),
                'status' => [$row['status_label'], $row['status_tone']],
                'status_key' => $p->status,
                'mode' => $mode,
                'blockers' => [],
                'warnings' => $warnings,
                'url' => ListController::fichaUrl($p->id),
            ];
        }

        return response()->json(['items' => $items]);
    }

    /** {ids[]}: elimina los que se pueden eliminar y cancela los demás (modo «cancelar» del diseño). */
    public function destroy(Request $request, FinanceService $finance): JsonResponse
    {
        $ids = $this->ids($request);
        $pays = Payment::whereIn('id', $ids)->orderBy('id')->get();
        if ($pays->isEmpty()) {
            return response()->json(['message' => 'Los pagos ya no existen.', 'deleted' => [], 'cancelled' => []], 404);
        }

        $deleted = [];
        $cancelled = [];
        $blocked = [];
        foreach ($pays as $p) {
            try {
                $deletable = ! $p->applications()->exists() && in_array($p->status, ['pendiente', 'cancelado'], true);
                if ($deletable) {
                    $finance->deletePayment($p);
                    $deleted[] = $p->id;
                } else {
                    DB::transaction(fn () => ListController::cancel($finance, $p));
                    $cancelled[] = $p->id;
                }
            } catch (DomainException $e) {
                $blocked[] = ['id' => $p->id, 'number' => $p->number, 'reason' => $e->getMessage()];
            }
        }

        if (! $deleted && ! $cancelled) {
            return response()->json([
                'message' => 'No se pudo: ' . $blocked[0]['number'] . ' · ' . $blocked[0]['reason'],
                'deleted' => [], 'cancelled' => [], 'blocked' => $blocked,
            ], 422);
        }

        $parts = [];
        if ($deleted) {
            $parts[] = count($deleted) === 1 ? 'se eliminó 1 pago' : 'se eliminaron ' . count($deleted) . ' pagos';
        }
        if ($cancelled) {
            $parts[] = count($cancelled) === 1 ? 'se canceló 1 pago (sus documentos recuperaron su saldo)' : 'se cancelaron ' . count($cancelled) . ' pagos (sus documentos recuperaron su saldo)';
        }
        $msg = ucfirst(implode(' y ', $parts));
        if ($blocked) {
            $msg .= ' · ' . count($blocked) . ' sin cambio';
        }

        return response()->json(['deleted' => $deleted, 'cancelled' => $cancelled, 'blocked' => $blocked, 'message' => $msg]);
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
