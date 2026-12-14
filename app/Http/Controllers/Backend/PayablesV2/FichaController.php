<?php

namespace App\Http\Controllers\Backend\PayablesV2;

use App\Http\Controllers\Controller;
use App\Models\DocumentLink;
use App\Models\FinanceCfdi;
use App\Models\Payable;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Erp\DocumentFlow;
use App\Services\FinanceService;
use App\Support\PayablesV2\FichaData;
use App\Support\PayablesV2\FichaValidator;
use DomainException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas por pagar v2 · Ficha (Crear / Ver / Editar). Porte de la ficha de Finanzas-payables.dc.html (M.head,
 * M.tabs, M.validate, M.copy) con la lógica del clásico (PayableController / FinanceDocumentController):
 * alta con FinanceService::createPayable + DocumentFlow::link con la OC, edición con updateDocument y cancelación
 * con cancelDocument. Los datos del CFDI del proveedor (pestaña «Factura del proveedor», campos pv_*) se guardan con
 * Crear / Editar en la tabla compartida finance_cfdis (FinanceCfdi::for('payable', id)).
 * Guardar responde JSON (payables-ficha.js); sin JSON redirige como un formulario normal.
 */
class FichaController extends Controller
{
    public function __construct(private FinanceService $finance)
    {
    }

    // ------------------------------------------------------------------ pantallas

    public function create(Request $request)
    {
        $p = new Payable([
            'issue_date' => now()->startOfDay(), 'credit_days' => 30, 'currency' => 'MXN', 'exchange_rate' => 1,
            'paid_amount' => 0, 'balance' => 0, 'status' => 'pendiente',
        ]);
        $extra = [];

        // Copiar (M.copy): todo menos emisión (hoy), vencimiento, factura, OC y CFDI.
        if ($request->filled('copy') && ($src = Payable::find((int) $request->input('copy')))) {
            $p->fill($src->only(['supplier_id', 'credit_days', 'currency', 'exchange_rate', 'subtotal', 'tax_total', 'total', 'notes']));
            $extra['copyOf'] = $src->number;
        }

        if ($request->filled('supplier_id') && ($s = Supplier::find((int) $request->input('supplier_id')))) {
            $p->supplier_id = $s->id;
            if (($days = $this->termsDays($s)) !== null) {
                $p->credit_days = $days;
            }
        }

        if ($request->filled('purchase_order_id') && ($po = PurchaseOrder::with('supplier')->find((int) $request->input('purchase_order_id')))) {
            $p->fill([
                'purchase_order_id' => $po->id,
                'supplier_id' => $po->supplier_id,
                'currency' => $po->currency ?: 'MXN',
                'exchange_rate' => $po->exchange_rate ?: 1,
                'subtotal' => round((float) $po->subtotal - (float) ($po->discount_total ?? 0), 2),
                'tax_total' => (float) $po->tax_total,
                'total' => (float) $po->total,
                'notes' => 'Generada desde la orden de compra ' . $po->po_number,
            ]);
            if ($po->supplier && ($days = $this->termsDays($po->supplier)) !== null) {
                $p->credit_days = $days;
            }
            $extra['prefillNote'] = 'Datos tomados de la orden de compra ' . $po->po_number . ': revisa y guarda';
        }
        $p->due_date = $p->issue_date?->copy()->addDays((int) $p->credit_days);
        $p->balance = $p->total;

        return view('admin.payables-v2.ficha.show', FichaData::build($p, 'crear', $extra));
    }

    public function show(Payable $payable)
    {
        return view('admin.payables-v2.ficha.show', FichaData::build($payable, 'ver'));
    }

    public function edit(Payable $payable)
    {
        if ($payable->status === 'cancelada') {
            return redirect()->route('admin.payables-v2.show', $payable)->with('error', 'Un documento cancelado no se puede editar.');
        }

        return view('admin.payables-v2.ficha.show', FichaData::build($payable, 'editar'));
    }

    // ------------------------------------------------------------------ guardar

    public function store(Request $request)
    {
        [$data, $cfdi] = $this->validated($request, null);

        try {
            $doc = DB::transaction(function () use ($data, $cfdi) {
                $doc = $this->finance->createPayable($data, auth()->id());
                if ($doc->purchase_order_id && $doc->purchaseOrder) {
                    DocumentFlow::link($doc->purchaseOrder, $doc);
                }
                $this->saveCfdi($doc, $cfdi);

                return $doc;
            });
        } catch (DomainException $e) {
            return $this->domainError($request, $e);
        }

        $message = 'Cuenta por pagar creada: «' . $doc->number . '»';
        if (! $request->expectsJson()) {
            return redirect()->route('admin.payables-v2.show', $doc)->with('success', $message);
        }

        return response()->json($this->payload($doc, $message), 201);
    }

    public function update(Request $request, Payable $payable)
    {
        if ($payable->status === 'cancelada') {
            return $this->domainError($request, new DomainException('Un documento cancelado no se puede editar.'));
        }
        if ($conflict = $this->staleConflict($payable, $request)) {
            return $conflict;
        }
        [$data, $cfdi] = $this->validated($request, $payable);
        $oldPo = $payable->purchase_order_id;

        try {
            $doc = DB::transaction(function () use ($payable, $data, $cfdi, $oldPo) {
                // Campos que updateDocument no limpia (descarta los null): proveedor, OC y factura.
                $payable->fill(array_intersect_key($data, array_flip([
                    'supplier_id', 'purchase_order_id', 'supplier_invoice',
                ])))->save();
                $this->saveCfdi($payable, $cfdi);

                $doc = $this->finance->updateDocument($payable, array_intersect_key($data, array_flip([
                    'issue_date', 'due_date', 'credit_days', 'currency', 'exchange_rate', 'subtotal', 'tax_total', 'total', 'notes',
                ])));

                if ((int) $oldPo !== (int) $doc->purchase_order_id) {
                    if ($oldPo && ($ft = DocumentFlow::typeOf(PurchaseOrder::class)) && ($tt = DocumentFlow::typeOf(Payable::class))) {
                        DocumentLink::where(['from_type' => $ft, 'from_id' => $oldPo, 'to_type' => $tt, 'to_id' => $doc->id])->delete();
                    }
                    if ($doc->purchase_order_id && ($po = PurchaseOrder::find($doc->purchase_order_id))) {
                        DocumentFlow::link($po, $doc);
                    }
                }

                return $doc;
            });
        } catch (DomainException $e) {
            return $this->domainError($request, $e);
        }

        $message = 'Cuenta por pagar actualizada: «' . $doc->number . '»';
        if (! $request->expectsJson()) {
            return redirect()->route('admin.payables-v2.show', $doc)->with('success', $message);
        }

        return response()->json($this->payload($doc, $message));
    }

    public function cancel(Request $request, Payable $payable)
    {
        if ($payable->status === 'cancelada') {
            $msg = $payable->number . ' ya está cancelada.';

            return $request->expectsJson() ? response()->json(['message' => $msg, 'changed' => false]) : back()->with('success', $msg);
        }
        try {
            $this->finance->cancelDocument($payable);
        } catch (DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }
        $msg = $payable->number . ' cancelada: su saldo sale de la antigüedad de saldos y del estado de cuenta del proveedor.';

        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'changed' => true, 'redirect' => route('admin.payables-v2.show', $payable)])
            : redirect()->route('admin.payables-v2.show', $payable)->with('success', $msg);
    }

    // ------------------------------------------------------------------ apoyo

    /** @return array{0: array, 1: array} datos para FinanceService y datos del CFDI (FinanceCfdi) */
    private function validated(Request $request, ?Payable $doc): array
    {
        $r = FichaValidator::validate($request->all(), $doc);
        if ($r['errors']) {
            $errors = array_map(fn ($m) => [$m], $r['errors']);
            if (! $request->expectsJson()) {
                throw ValidationException::withMessages($errors);
            }
            throw new HttpResponseException(response()->json([
                'message' => FichaValidator::summary($r['errors']),
                'errors' => $errors,
            ], 422));
        }

        return [$r['data'], $r['cfdi']];
    }

    /**
     * CFDI del proveedor en la tabla compartida (FinanceCfdi, cfdiable_type = payable): sin registro y sin datos no
     * crea nada; con registro, vaciar un campo lo limpia (los XML / PDF ligados no cambian).
     */
    private function saveCfdi(Payable $doc, array $cfdi): void
    {
        $existing = FinanceCfdi::for('payable', (int) $doc->id);
        if (! $existing && ! array_filter($cfdi, fn ($v) => $v !== null)) {
            return;
        }
        ($existing ?? FinanceCfdi::forOrNew('payable', (int) $doc->id))->fill($cfdi)->save();
    }

    /** Errores del servicio (FinanceService) como error de campo cuando se puede. */
    private function domainError(Request $request, DomainException $e)
    {
        $msg = $e->getMessage();
        $field = match (true) {
            str_contains($msg, 'total') => 'total',
            str_contains($msg, 'moneda') => 'currency',
            str_contains($msg, 'tipo de cambio') => 'exchange_rate',
            default => null,
        };
        if (! $request->expectsJson()) {
            return back()->withInput()->with('error', $msg);
        }
        $errors = $field ? [$field => [$msg]] : [];

        return response()->json(['message' => $field ? FichaValidator::summary([$field => $msg]) : $msg, 'errors' => $errors ?: null], 422);
    }

    private function payload(Payable $doc, string $message): array
    {
        $doc->refresh();

        return [
            'message' => $message,
            'payable' => ['id' => $doc->id, 'number' => $doc->number, 'status' => $doc->status, 'total' => (float) $doc->total, 'balance' => (float) $doc->balance],
            'redirect' => route('admin.payables-v2.show', $doc->id),
            'updated_at' => $doc->updated_at?->toIso8601String(),
        ];
    }

    /** Control optimista como en las demás fichas v2: si alguien guardó después de abrir el formulario → 409. */
    private function staleConflict(Payable $doc, Request $request): ?JsonResponse
    {
        if (! $request->filled('expected_updated_at') || ! $doc->updated_at) {
            return null;
        }
        try {
            $expected = \Illuminate\Support\Carbon::parse((string) $request->input('expected_updated_at'));
        } catch (\Throwable $e) {
            return null;
        }
        if ($doc->updated_at->getTimestamp() <= $expected->getTimestamp()) {
            return null;
        }

        return response()->json([
            'message' => 'Otro usuario guardó antes esta cuenta por pagar a las ' . $doc->updated_at->format('H:i')
                . ', después de que la abriste. Recarga la ficha para ver sus cambios antes de guardar.',
            'updated_at' => $doc->updated_at->toIso8601String(),
        ], 409);
    }

    /** Días de crédito de las condiciones de pago del proveedor («Crédito 30 días» → 30), como el clásico. */
    private function termsDays(Supplier $s): ?int
    {
        return preg_match('/(\d{1,3})/', (string) $s->payment_terms, $m) ? (int) $m[1] : null;
    }
}
