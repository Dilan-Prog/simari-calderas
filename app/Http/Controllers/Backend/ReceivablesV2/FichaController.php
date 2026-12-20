<?php

namespace App\Http\Controllers\Backend\ReceivablesV2;

use App\Http\Controllers\Controller;
use App\Models\CollectionActivity;
use App\Models\FinanceAttachment;
use App\Models\FinanceCfdi;
use App\Models\PaymentMethod;
use App\Models\Quote;
use App\Models\Receivable;
use App\Services\Erp\DocumentFlow;
use App\Services\Finance\FinanceAttachmentService;
use App\Services\Finance\ReceivableV2Data;
use App\Services\FinanceService;
use App\Support\Cfdi\CfdiXml;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas por Cobrar v2 — ficha (Ver / Crear / Editar) y sus acciones: guardar, Registrar cobro, gestiones de
 * cobranza, Factura (CFDI) y Eliminar. Todo responde JSON (la ficha muestra los errores en línea).
 */
class FichaController extends Controller
{
    public function __construct(private ReceivableV2Data $data, private FinanceService $finance, private FinanceAttachmentService $files)
    {
    }

    public function create(Request $request)
    {
        return $this->page($request, null, 'crear');
    }

    public function show(Request $request, int $receivable)
    {
        $r = Receivable::with('customer', 'createdBy')->findOrFail($receivable);
        $mode = $request->query('modo') === 'editar' && $request->user()->hasPermission('receivables', 'edit') && $r->status !== 'cancelada' ? 'editar' : 'ver';

        return $this->page($request, $r, $mode);
    }

    private function page(Request $request, ?Receivable $r, string $mode)
    {
        $u = $request->user();
        $f = $this->data->ficha($r);

        return view('admin.receivables-v2.ficha', [
            'f' => $f,
            'mode' => $mode,
            'cfg' => [
                'id' => $r?->id,
                'mode' => $mode,
                'isNew' => $f['isNew'],
                'canEdit' => $u->hasPermission('receivables', 'edit'),
                'canCreate' => $u->hasPermission('receivables', 'create'),
                'canDelete' => $u->hasPermission('receivables', 'delete'),
                'canPay' => $f['canPay'] && $u->hasPermission('receivables', 'edit'),
                'number' => $f['number'],
                'amounts' => $f['amounts'],
                'currency' => $f['form']['currency'],
                'customers' => ReceivableV2Data::customers(),
                'quotes' => ReceivableV2Data::acceptedQuotes(),
                'accounts' => ReceivableV2Data::accounts(),
                'methods' => \App\Support\SapCatalog::map('collection-methods', true),
                'catalogUrls' => [
                    'methods' => route('admin.sap-catalogs.index', 'collection-methods'),
                    'accounts' => route('admin.sap-catalogs.payment-methods.index'),
                ],
                'gestionTypes' => CollectionActivity::TYPES,
                'cfdiUse' => \App\Support\SapCatalog::map('cfdi-uses', true),
                'cfdiMethod' => \App\Support\SapCatalog::map('sat-payment-methods', true),
                'cfdiForm' => \App\Support\SapCatalog::map('sat-payment-forms', true),
                'payments' => $f['payments'],
                'attachments' => $f['attachments'],
                'activities' => $f['activities'],
                'cfdi' => $f['cfdi'],
                'urls' => [
                    'index' => route('admin.receivables-v2.index'),
                    'create' => route('admin.receivables-v2.create'),
                    'store' => route('admin.receivables-v2.store'),
                    'show' => $r ? ReceivableV2Data::fichaUrl($r->id) : null,
                    'edit' => $r ? ReceivableV2Data::fichaUrl($r->id, ['modo' => 'editar']) : null,
                    'update' => $r ? route('admin.receivables-v2.update', $r->id) : null,
                    'cobro' => $r ? route('admin.receivables-v2.cobro', $r->id) : null,
                    'gestiones' => $r ? route('admin.receivables-v2.gestiones.store', $r->id) : null,
                    'gestion' => $r ? route('admin.receivables-v2.gestiones.update', [$r->id, '__G__']) : null,
                    'cfdi' => $r ? route('admin.receivables-v2.cfdi', $r->id) : null,
                    'cfdiFile' => $r ? route('admin.receivables-v2.cfdi.file', $r->id) : null,
                    'deps' => route('admin.receivables-v2.delete.dependencies'),
                    'destroy' => $r ? route('admin.receivables-v2.destroy', $r->id) : null,
                    'attach' => route('admin.finance-attachments.store'),
                    'statement' => $r ? route('admin.receivables.statement', $r->customer_id) : null,
                ],
            ],
        ]);
    }

    // ── Guardar ──────────────────────────────────────────────────────────

    public function store(Request $request): JsonResponse
    {
        $d = $this->validated($request, null);
        try {
            $r = $this->finance->createReceivable($d, $request->user()->id);
        } catch (DomainException $e) {
            return $this->fail('total', $e->getMessage());
        }
        if (($d['source_type'] ?? null) === 'quote' && ($q = Quote::find($d['source_id']))) {
            DocumentFlow::link($q, $r);
        }

        return response()->json(['ok' => true, 'message' => "Cuenta por cobrar {$r->number} creada.", 'redirect' => ReceivableV2Data::fichaUrl($r->id)]);
    }

    public function update(Request $request, int $receivable): JsonResponse
    {
        $r = Receivable::findOrFail($receivable);
        $d = $this->validated($request, $r);
        if ((int) $d['customer_id'] !== (int) $r->customer_id && $r->applications()->exists()) {
            return $this->fail('customer_id', 'No se puede cambiar el cliente con pagos aplicados.');
        }
        try {
            $this->finance->updateDocument($r, $d);
        } catch (DomainException $e) {
            $field = str_contains($e->getMessage(), 'moneda') ? 'currency' : 'total';

            return $this->fail($field, $e->getMessage());
        }
        if (array_key_exists('source_type', $d) && $d['source_type'] === null) {
            $r->forceFill(['source_type' => null, 'source_id' => null])->save();
        } elseif (($d['source_type'] ?? null) === 'quote' && ($q = Quote::find($d['source_id']))) {
            DocumentFlow::link($q, $r);
        }

        return response()->json(['ok' => true, 'message' => "Cuenta por cobrar {$r->number} actualizada.", 'redirect' => ReceivableV2Data::fichaUrl($r->id)]);
    }

    private function validated(Request $request, ?Receivable $r): array
    {
        foreach (['issue_date', 'due_date'] as $k) {
            if ($request->filled($k)) {
                $iso = ReceivableV2Data::parseDate($request->input($k));
                $request->merge([$k => $iso ?? 'invalida']);
            }
        }
        $d = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'quote_id' => ['nullable', 'integer'],
            'issue_date' => ['required', 'date'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'currency' => ['required', 'in:MXN,USD'],
            'exchange_rate' => ['nullable', 'required_if:currency,USD', 'numeric', 'min:0.0001', 'max:99999'],
            'subtotal' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'tax_total' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'total' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'customer_id.required' => 'Selecciona un cliente.',
            'issue_date.required' => 'La fecha de emisión es obligatoria (DD/MM/AAAA).',
            'issue_date.date' => 'Fecha de emisión: no es una fecha válida DD/MM/AAAA.',
            'due_date.date' => 'Vencimiento: no es una fecha válida DD/MM/AAAA.',
            'due_date.after_or_equal' => 'El vencimiento debe ser una fecha igual o posterior a la emisión.',
            'credit_days.*' => 'Los días de crédito deben ser un entero entre 0 y 3650.',
            'exchange_rate.required_if' => 'Captura el tipo de cambio para operar en USD.',
            'subtotal.required' => 'El subtotal es obligatorio y no puede ser negativo.',
            'subtotal.min' => 'El subtotal es obligatorio y no puede ser negativo.',
        ]);
        if (! empty($d['quote_id'])) {
            $q = Quote::find($d['quote_id']);
            if (! $q || $q->status !== 'accepted') {
                throw ValidationException::withMessages(['quote_id' => 'La cotización de origen debe estar Aceptada.']);
            }
            if ((int) $q->customer_id !== (int) $d['customer_id']) {
                throw ValidationException::withMessages(['quote_id' => 'La cotización de origen es de otro cliente.']);
            }
            $d['source_type'] = 'quote';
            $d['source_id'] = $q->id;
        } elseif ($r && $r->source_type === 'quote') {
            $d['source_type'] = null;
            $d['source_id'] = null;
        }
        unset($d['quote_id']);
        $d['notes'] = $d['notes'] ?? '';

        return $d;
    }

    // ── Registrar cobro ──────────────────────────────────────────────────

    public function cobro(Request $request, int $receivable): JsonResponse
    {
        $r = Receivable::findOrFail($receivable);
        if ($request->filled('payment_date')) {
            $request->merge(['payment_date' => ReceivableV2Data::parseDate($request->input('payment_date')) ?? 'invalida']);
        }
        $bal = round((float) $r->balance, 2);
        $d = $request->validate([
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:' . ($bal + FinanceService::TOLERANCE)],
            'method' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Support\SapCatalog::map('collection-methods')))],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'proof' => FinanceAttachmentService::fileRules(false),
        ], [
            'payment_date.required' => 'La fecha del cobro es obligatoria (DD/MM/AAAA).',
            'payment_date.date' => 'Fecha del cobro: no es una fecha válida DD/MM/AAAA.',
            'payment_date.before_or_equal' => 'La fecha del cobro no puede ser futura.',
            'amount.required' => 'Captura el monto cobrado.',
            'amount.gt' => 'El monto debe ser mayor a 0.',
            'amount.max' => 'El monto no puede ser mayor al saldo ($' . number_format($bal, 2) . ' ' . $r->currency . ').',
            'method.required' => 'Elige el método de pago.',
            'method.in' => 'Elige el método de pago.',
        ] + FinanceAttachmentService::fileMessages('proof'));
        if (! in_array(ReceivableV2Data::status($r), ['pendiente', 'parcial', 'vencida'], true) || $bal <= 0) {
            return $this->fail('amount', 'Esta cuenta por cobrar no tiene saldo abierto.');
        }
        try {
            $p = DB::transaction(fn () => $this->data->registerCobro($r, $d, $request->file('proof'), $request->user()->id));
        } catch (DomainException $e) {
            return $this->fail('amount', $e->getMessage());
        }
        $r->refresh();

        return response()->json(['ok' => true, 'message' => "Cobro {$p->number} por $" . number_format((float) $d['amount'], 2) . " aplicado: saldo $" . number_format((float) $r->balance, 2) . ' · ' . ReceivableV2Data::STATUS[ReceivableV2Data::status($r)][0]]);
    }

    // ── Gestiones de cobranza ────────────────────────────────────────────

    public function storeGestion(Request $request, int $receivable): JsonResponse
    {
        $r = Receivable::findOrFail($receivable);
        $g = new CollectionActivity(['receivable_id' => $r->id, 'created_by_user_id' => $request->user()->id]);
        $g->fill($this->gestionData($request, $r))->save();

        return response()->json(['ok' => true, 'message' => 'Gestión de cobranza registrada.']);
    }

    public function updateGestion(Request $request, int $receivable, int $gestion): JsonResponse
    {
        $r = Receivable::findOrFail($receivable);
        $g = CollectionActivity::where('receivable_id', $r->id)->findOrFail($gestion);
        $g->fill($this->gestionData($request, $r))->save();

        return response()->json(['ok' => true, 'message' => 'Gestión actualizada.']);
    }

    public function destroyGestion(int $receivable, int $gestion): JsonResponse
    {
        CollectionActivity::where('receivable_id', $receivable)->findOrFail($gestion)->delete();

        return response()->json(['ok' => true, 'message' => 'Gestión eliminada.']);
    }

    private function gestionData(Request $request, Receivable $r): array
    {
        foreach (['activity_date', 'promise_date'] as $k) {
            if ($request->filled($k)) {
                $request->merge([$k => ReceivableV2Data::parseDate($request->input($k)) ?? 'invalida']);
            }
        }
        $bal = round((float) $r->balance, 2);

        return $request->validate([
            'activity_date' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', 'in:' . implode(',', array_keys(CollectionActivity::TYPES))],
            'contact' => ['nullable', 'string', 'max:150'],
            'result' => ['required', 'string', 'max:2000'],
            'promise_date' => ['nullable', 'date', 'after_or_equal:activity_date'],
            'promise_amount' => ['nullable', 'required_with:promise_date', 'numeric', 'gt:0', 'max:' . ($bal + FinanceService::TOLERANCE)],
        ], [
            'activity_date.required' => 'La fecha de la gestión es obligatoria (DD/MM/AAAA).',
            'activity_date.date' => 'Fecha: no es una fecha válida DD/MM/AAAA.',
            'activity_date.before_or_equal' => 'La fecha de la gestión no puede ser futura.',
            'type.*' => 'Elige el tipo de gestión.',
            'result.required' => 'Anota el resultado de la gestión.',
            'promise_date.date' => 'Promesa de pago: no es una fecha válida DD/MM/AAAA.',
            'promise_date.after_or_equal' => 'La promesa de pago no puede ser anterior a la gestión.',
            'promise_amount.required_with' => 'Captura el monto prometido.',
            'promise_amount.gt' => 'El monto prometido debe ser mayor a 0.',
            'promise_amount.max' => 'El monto prometido no puede ser mayor al saldo ($' . number_format($bal, 2) . ').',
        ]) + ['contact' => null, 'promise_date' => null, 'promise_amount' => null];
    }

    // ── Factura (CFDI) ───────────────────────────────────────────────────

    public function saveCfdi(Request $request, int $receivable): JsonResponse
    {
        $r = Receivable::findOrFail($receivable);
        if ($request->filled('issue_date')) {
            $request->merge(['issue_date' => ReceivableV2Data::parseDate($request->input('issue_date')) ?? 'invalida']);
        }
        foreach (['uuid', 'receiver_rfc'] as $k) {
            if ($request->filled($k)) {
                $request->merge([$k => mb_strtoupper(trim((string) $request->input($k)))]);
            }
        }
        $d = $request->validate(FinanceCfdi::rules(), FinanceCfdi::messages());
        $c = FinanceCfdi::forOrNew('receivable', $r->id);
        [$series, $folio] = $this->splitSeriesFolio($d['series_folio'] ?? '');
        $c->fill([
            'uuid' => $d['uuid'] ?? null, 'series' => $series, 'folio' => $folio, 'issue_date' => $d['issue_date'] ?? null,
            'receiver_rfc' => $d['receiver_rfc'] ?? null, 'cfdi_use' => $d['cfdi_use'] ?? null, 'payment_method' => $d['payment_method'] ?? null,
            'payment_form' => $d['payment_form'] ?? null, 'total' => $d['total'] ?? null, 'currency' => $r->currency,
        ])->save();
        $warn = $c->total !== null ? CfdiXml::totalWarning(['total' => (float) $c->total], (float) $r->total, 'la cuenta por cobrar') : null;

        return response()->json(['ok' => true, 'message' => 'Datos del CFDI guardados.' . ($warn ? ' ⚠ ' . $warn : ''), 'warn' => $warn]);
    }

    /** Adjunta el XML (lee el CFDI y llena los campos) o el PDF de la factura. */
    public function cfdiFile(Request $request, int $receivable): JsonResponse
    {
        $r = Receivable::findOrFail($receivable);
        $request->validate(['file' => FinanceAttachmentService::fileRules()], FinanceAttachmentService::fileMessages());
        $ext = strtolower($request->file('file')->getClientOriginalExtension());
        if (! in_array($ext, ['xml', 'pdf'], true)) {
            return $this->fail('file', 'Para la factura adjunta el XML timbrado o su PDF.');
        }
        try {
            $att = $this->files->store($request->file('file'), 'receivable', $r->id, $ext === 'xml' ? 'cfdi_xml' : 'cfdi_pdf', null, $request->user()->id);
        } catch (DomainException $e) {
            return $this->fail('file', $e->getMessage());
        }
        $c = FinanceCfdi::forOrNew('receivable', $r->id);
        $warn = null;
        $msg = 'PDF de la factura adjunto.';
        if ($ext === 'xml') {
            $x = $att->meta['cfdi'];
            $f = CfdiXml::toFields($x);
            $c->fill([
                'uuid' => $f['uuid'] ?: $c->uuid, 'series' => $f['series'] ?: null, 'folio' => $f['folio'] ?: null, 'issue_date' => $f['issue_date'] ?: null,
                'issuer_rfc' => $f['issuer_rfc'] ?: null, 'issuer_name' => $f['issuer_name'] ?: null, 'receiver_rfc' => $f['receiver_rfc'] ?: null,
                'receiver_name' => $f['receiver_name'] ?: null, 'cfdi_use' => $f['cfdi_use'] ?: null, 'payment_method' => $f['payment_method'] ?: null,
                'payment_form' => $f['payment_form'] ?: null, 'currency' => $f['currency'], 'total' => $f['total'], 'xml_attachment_id' => $att->id,
            ]);
            $warn = CfdiXml::totalWarning($x, (float) $r->total, 'la cuenta por cobrar');
            $msg = 'XML leído: se llenaron UUID, serie y folio, fecha, RFC, uso, método, forma de pago y total.';
            if ($x['uuid'] === '') {
                $msg .= ' Aviso: el XML no trae timbre (UUID).';
            }
            if ($f['receiver_rfc'] && $r->customer && $r->customer->rfc && strcasecmp($f['receiver_rfc'], $r->customer->rfc) !== 0) {
                $msg .= ' Aviso: el RFC receptor (' . $f['receiver_rfc'] . ') no es el del cliente (' . $r->customer->rfc . ').';
            }
        } else {
            $c->pdf_attachment_id = $att->id;
        }
        $c->save();

        return response()->json(['ok' => true, 'message' => $msg . ($warn ? ' ⚠ ' . $warn : ''), 'warn' => $warn]);
    }

    private function splitSeriesFolio(string $v): array
    {
        $v = trim($v);
        if ($v === '') {
            return [null, null];
        }
        if (preg_match('/^([A-Za-z]+)[\s-]*(\S+)$/', $v, $m)) {
            return [$m[1], $m[2]];
        }

        return [null, $v];
    }

    // ── Eliminar ─────────────────────────────────────────────────────────

    public function dependencies(Request $request): JsonResponse
    {
        $ids = array_map('intval', (array) $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500']])['ids']);
        $out = [];
        foreach (Receivable::with('customer')->whereIn('id', $ids)->get() as $r) {
            $deps = [];
            $apps = $r->applications()->with('payment')->get();
            foreach ($apps as $a) {
                $deps[] = ['t' => 'Pago aplicado ' . ($a->payment?->number ?? '') . ' por $' . number_format((float) $a->amount_applied, 2) . ': desaplícalo (Pagos › Aplicación) o cancela el documento', 'block' => true];
                if ($a->payment?->status === 'conciliado') {
                    $deps[] = ['t' => 'El pago ' . $a->payment->number . ' está conciliado: primero se quita la conciliación', 'block' => true];
                }
            }
            if ($r->source_type) {
                $deps[] = ['t' => 'Se desliga de ' . mb_strtolower(Receivable::sourceLabel($r->source_type)) . ' de origen en el flujo de documentos (el origen no cambia)', 'block' => false];
            }
            $n = FinanceAttachment::for('receivable', $r->id)->count();
            if ($n) {
                $deps[] = ['t' => $n . ' ' . ($n === 1 ? 'archivo adjunto (comprobante o CFDI) se borra' : 'archivos adjuntos (comprobantes o CFDI) se borran'), 'block' => false];
            }
            $g = CollectionActivity::where('receivable_id', $r->id)->count();
            if ($g) {
                $deps[] = ['t' => $g . ' ' . ($g === 1 ? 'gestión de cobranza se borra' : 'gestiones de cobranza se borran'), 'block' => false];
            }
            if ((float) $r->balance > 0 && $r->isOpen()) {
                $deps[] = ['t' => 'Saldo de $' . number_format((float) $r->balance, 2) . ' sale de la antigüedad de saldos y del estado de cuenta del cliente', 'block' => false];
            }
            $out[] = ['id' => $r->id, 'number' => $r->number, 'customer' => ReceivableV2Data::customerName($r->customer), 'total' => (float) $r->total, 'deps' => $deps];
        }

        return response()->json(['ok' => true, 'items' => $out]);
    }

    public function destroy(int $receivable): JsonResponse
    {
        $r = Receivable::findOrFail($receivable);
        if ($r->applications()->exists()) {
            return response()->json(['message' => "{$r->number} tiene pagos aplicados; desaplícalos o cancela el documento."], 422);
        }
        $number = $r->number;
        DB::transaction(function () use ($r) {
            foreach (FinanceAttachment::for('receivable', $r->id)->get() as $a) {
                $this->files->delete($a);
            }
            FinanceCfdi::where('cfdiable_type', 'receivable')->where('cfdiable_id', $r->id)->delete();
            DocumentFlow::unlinkAll($r);
            $r->delete();
        });

        return response()->json(['ok' => true, 'message' => "Cuenta por cobrar {$number} eliminada."]);
    }

    private function fail(string $field, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);
    }
}
