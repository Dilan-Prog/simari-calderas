<?php

namespace App\Http\Controllers\Backend\PayablesV2;

use App\Http\Controllers\Controller;
use App\Models\Payable;
use App\Models\PaymentApplication;
use App\Services\Erp\DocumentFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Diálogo Eliminar de Cuentas por pagar v2 (diseño M.eliminar: modo «cancelar» con la alternativa «Eliminar
 * definitivamente: solo si el documento no tiene pagos aplicados»). Lo usan el listado y la ficha
 * (payables-delete.js → SAP.deleteDialog). Mismas reglas que el clásico (FinanceDocumentController::destroy): con pagos
 * aplicados no se elimina ni se cancela; al eliminar se desliga del flujo de documentos (DocumentFlow::unlinkAll).
 * Queda en Auditoría por LogsActivity del modelo.
 */
class DeleteController extends Controller
{
    /** {ids[]} → {items:[{id,label,meta,status:[txt,tone],blockers,warnings,can_delete,can_cancel}]} */
    public function dependencies(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $docs = Payable::with(['supplier:id,company_name,contact_name', 'purchaseOrder:id,po_number'])->whereIn('id', $ids)->get()->keyBy('id');
        $apps = PaymentApplication::with('payment:id,number,status,payment_date')
            ->where('applicable_type', Payable::APPLICABLE_TYPE)->whereIn('applicable_id', $docs->keys())->get()->groupBy('applicable_id');

        $items = [];
        foreach ($ids as $id) {
            $p = $docs->get($id);
            if (! $p) {
                continue;
            }
            $row = ListController::row($p);
            $blockers = $this->blockers($p, $apps->get($p->id, collect()));
            $warnings = $this->warnings($p, $row);

            $items[] = [
                'id' => $p->id,
                'label' => $p->number,
                'meta' => implode(' · ', array_filter([
                    $row['supplier'],
                    'Total ' . ListController::money($row['total']) . ' ' . $row['currency'],
                    'Saldo ' . ListController::money($row['balance']),
                    'Vence ' . $row['due_date'],
                ])),
                'status' => [$row['status_label'], $row['status_tone']],
                'status_key' => $p->status,
                'blockers' => $blockers,
                'warnings' => $warnings,
                'can_delete' => $blockers === [],
                'can_cancel' => $blockers === [] && $p->status !== 'cancelada',
                'url' => ListController::fichaUrl($p->id),
            ];
        }

        return response()->json(['items' => $items]);
    }

    /** Eliminar definitivamente: {ids[]}. Solo los que no tienen pagos aplicados; 422 si ninguno se puede. */
    public function destroy(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $docs = Payable::whereIn('id', $ids)->orderBy('id')->get();
        if ($docs->isEmpty()) {
            return response()->json(['message' => 'Las cuentas por pagar ya no existen.', 'deleted' => []], 404);
        }

        $deleted = [];
        $blocked = [];
        foreach ($docs as $p) {
            if ($p->applications()->exists()) {
                $blocked[] = ['id' => $p->id, 'number' => $p->number, 'reason' => 'Tiene pagos aplicados; desaplícalos o cancela el documento.'];
                continue;
            }
            DB::transaction(function () use ($p) {
                DocumentFlow::unlinkAll($p);
                $p->delete();
            });
            $deleted[] = $p->id;
        }

        if (! $deleted) {
            $first = $blocked[0];

            return response()->json([
                'message' => 'No se puede eliminar «' . $first['number'] . '»: ' . $first['reason'],
                'deleted' => [],
                'blocked' => $blocked,
            ], 422);
        }

        $n = count($deleted);

        return response()->json([
            'deleted' => $deleted,
            'blocked' => $blocked,
            'message' => $n === 1 ? 'Se eliminó 1 cuenta por pagar' : 'Se eliminaron ' . $n . ' cuentas por pagar',
        ]);
    }

    /** Pagos aplicados (bloquean cancelar y eliminar) y, si alguno está conciliado, la conciliación. */
    private function blockers(Payable $p, $apps): array
    {
        if ($apps->isEmpty()) {
            return [];
        }
        $payUrl = fn ($id) => Route::has('admin.payments.show') ? route('admin.payments.show', $id) : null;
        $n = $apps->count();
        $first = $apps->first();
        $sum = round((float) $apps->sum('amount_applied'), 2);
        $label = $n === 1
            ? '1 pago aplicado: ' . ($first->payment?->number ?: 'pago') . ' por ' . ListController::money((float) $first->amount_applied) . ' (hay que desaplicarlo antes de cancelar)'
            : $n . ' pagos aplicados por ' . ListController::money($sum) . ': ' . $apps->map(fn ($a) => $a->payment?->number)->filter()->take(3)->implode(', ') . ($n > 3 ? '…' : '') . ' (hay que desaplicarlos antes de cancelar)';

        $out = [['key' => 'payments', 'label' => $label, 'url' => $first->payment ? $payUrl($first->payment_id) : null]];
        foreach ($apps as $a) {
            if ($a->payment && $a->payment->status === 'conciliado') {
                $out[] = ['key' => 'reconciled', 'label' => 'El pago ' . $a->payment->number . ' está conciliado: primero se quita la conciliación para poder desaplicarlo', 'url' => $payUrl($a->payment_id)];
            }
        }

        return $out;
    }

    /** Avisos (no impiden): orden de compra ligada y saldo que sale de la antigüedad y del estado de cuenta. */
    private function warnings(Payable $p, array $row): array
    {
        $out = [];
        if ($p->purchase_order_id && $p->purchaseOrder) {
            $out[] = [
                'key' => 'po',
                'label' => 'Ligada a la orden de compra ' . $p->purchaseOrder->po_number . ' en el flujo de documentos (la OC no cambia)',
                'url' => Route::has('admin.purchase-orders.show') ? route('admin.purchase-orders.show', $p->purchase_order_id) : null,
            ];
        }
        if ($row['open'] && $row['balance'] > 0) {
            $out[] = [
                'key' => 'balance',
                'label' => 'Saldo de ' . ListController::money($row['balance']) . ($row['currency'] !== 'MXN' ? ' ' . $row['currency'] : '') . ' sale de la antigüedad de saldos y del estado de cuenta del proveedor',
                'url' => Route::has('admin.payables.statement') && $p->supplier_id ? route('admin.payables.statement', $p->supplier_id) : null,
            ];
        }

        return $out;
    }

    private function ids(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }
}
