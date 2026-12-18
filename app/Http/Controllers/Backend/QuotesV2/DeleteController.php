<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Support\QuoteCatalogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cotizaciones v2 — «Eliminar» (VentasCRM-quotes, screen=eliminar). Una cotización nunca se borra
 * (decisión D6): «Marcar como vencida» (recomendada) o «Cancelar cotización» = estatus Rechazada con
 * rejected_at; el folio, el PDF y el historial se conservan. Una aceptada con pedido no se cancela (D6b).
 * Deshacer (6 s) regresa cada cotización a su estatus anterior.
 *
 * POST check {ids[]} → {items:[{id,quote_number,…,blocks:[],warnings:[]}], can:[ids], blocked:[ids]}
 * POST apply {ids[], mode: expired|rejected} → {ok, updated:[{id,previous_status}], undo_token}
 * POST undo  {undo:[{id,previous_status}]} → {ok, restored}
 */
class DeleteController extends Controller
{
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer']);
        $quotes = Quote::with(['salesOrders:id,quote_id,order_number,status', 'deals:id,folio,name,status', 'customer:id,first_name,last_name,company'])
            ->whereIn('id', $data['ids'])->get();

        $items = $quotes->map(fn ($q) => $this->dependencies($q))->values();

        return response()->json([
            'items' => $items,
            'can' => $items->where('blocked', false)->pluck('id')->values(),
            'blocked' => $items->where('blocked', true)->pluck('id')->values(),
        ]);
    }

    /** «Dónde se usa»: bloqueos y avisos (textos del diseño). */
    public function dependencies(Quote $q): array
    {
        [$label, $tone] = QuoteCatalogs::statusChip($q->status);
        $blocks = [];
        $warnings = [[
            'title' => "La cotización no se borra: pasa a «Rechazada» o «Vencida» y el folio {$q->quote_number} y su PDF se conservan",
            'detail' => 'No impide; se conserva como está.',
            'url' => route('admin.quotes-v2.show', $q),
        ]];

        foreach ($q->deals as $deal) {
            $warnings[] = [
                'title' => "Seguimiento en la Bandeja de leads: el negocio {$deal->folio} y su tarea no se cierran solos",
                'detail' => 'No impide; se conserva como está.',
                'url' => \Illuminate\Support\Facades\Route::has('admin.deals.show') ? route('admin.deals.show', $deal->id) : null,
            ];
        }

        if ($q->status === 'accepted' && $q->salesOrders->isNotEmpty()) {
            foreach ($q->salesOrders as $o) {
                $blocks[] = [
                    'title' => "Está aceptada y ya generó la requisición {$o->order_number}: la requisición no se cancela sola",
                    'detail' => 'Cancela o ajusta primero la requisición en Ventas › Requisiciones.',
                    'url' => \Illuminate\Support\Facades\Route::has('admin.sales-orders.show') ? route('admin.sales-orders.show', $o->id) : null,
                ];
            }
        }
        if (Schema::hasColumn('services', 'from_quote_id') && DB::table('services')->where('from_quote_id', $q->id)->exists()) {
            $warnings[] = ['title' => 'Tiene un servicio técnico generado: el servicio no se cancela solo', 'detail' => 'No impide; se conserva como está.', 'url' => null];
        }

        $customerName = $q->customer ? ($q->customer->company ?: trim($q->customer->first_name . ' ' . $q->customer->last_name)) : null;

        return [
            'id' => $q->id,
            'quote_number' => $q->quote_number,
            'status' => $q->status,
            'status_label' => $label,
            'status_tone' => $tone,
            'guest_name' => $q->guest_name,
            'company' => $q->guest_company ?: $customerName,
            'total' => (float) $q->total,
            'currency' => $q->currency ?: 'MXN',
            'blocked' => ! empty($blocks),
            'blocks' => $blocks,
            'warnings' => $warnings,
        ];
    }

    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer',
            'mode' => 'required|in:expired,rejected',
        ]);
        $updated = [];
        $skipped = [];

        DB::transaction(function () use ($data, &$updated, &$skipped) {
            foreach (Quote::with('salesOrders:id,quote_id')->whereIn('id', $data['ids'])->lockForUpdate()->get() as $q) {
                if ($q->status === 'accepted' && $q->salesOrders->isNotEmpty()) {
                    $skipped[] = ['id' => $q->id, 'quote_number' => $q->quote_number, 'reason' => 'Aceptada con requisición'];
                    continue;
                }
                if ($q->status === $data['mode']) {
                    $skipped[] = ['id' => $q->id, 'quote_number' => $q->quote_number, 'reason' => 'Ya tenía ese estatus'];
                    continue;
                }
                $prev = ['id' => $q->id, 'quote_number' => $q->quote_number, 'previous_status' => $q->status, 'previous_rejected_at' => $q->rejected_at?->toIso8601String()];
                $attrs = ['status' => $data['mode']];
                if ($data['mode'] === 'rejected' && ! $q->rejected_at) {
                    $attrs['rejected_at'] = now();
                }
                $q->update($attrs);
                $updated[] = $prev;
            }
        });

        $label = $data['mode'] === 'expired' ? 'vencida' : 'cancelada (Rechazada)';
        $n = count($updated);

        return response()->json([
            'ok' => true,
            'updated' => $updated,
            'skipped' => $skipped,
            'message' => $n === 1 ? "Cotización {$updated[0]['quote_number']} marcada como {$label}." : "{$n} cotizaciones marcadas como {$label}.",
        ]);
    }

    public function undo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'undo' => 'required|array|min:1|max:500',
            'undo.*.id' => 'required|integer',
            'undo.*.previous_status' => 'required|in:draft,sent,accepted,rejected,expired',
            'undo.*.previous_rejected_at' => 'nullable|string',
        ]);
        $restored = 0;
        foreach ($data['undo'] as $u) {
            $q = Quote::find($u['id']);
            if (! $q) {
                continue;
            }
            $q->update([
                'status' => $u['previous_status'],
                'rejected_at' => $u['previous_rejected_at'] ?? null ? \Carbon\Carbon::parse($u['previous_rejected_at']) : ($u['previous_status'] === 'rejected' ? $q->rejected_at : null),
            ]);
            $restored++;
        }

        return response()->json(['ok' => true, 'restored' => $restored, 'message' => "Se deshizo: {$restored} cotización(es) regresaron a su estatus anterior."]);
    }
}
