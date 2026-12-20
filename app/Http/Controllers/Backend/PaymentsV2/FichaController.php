<?php

namespace App\Http\Controllers\Backend\PaymentsV2;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentApplication;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Services\FinanceService;
use App\Support\PaymentsV2\FichaData;
use App\Support\SapCatalog;
use App\Support\SapDate;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Pagos v2 · Ficha (Crear / Ver). Diseño Finanzas-payments.dc.html: acciones ver / crear / eliminar / exportar
 * (editar: false — un pago no se edita: se aplica, se concilia o se cancela). Todas las operaciones pasan por
 * FinanceService (registerPayment, applyPayment, fifoAllocations, unapply, reconcile, unreconcile, cancelPayment),
 * las mismas que usan «Registrar cobro» de CxC y «Registrar pago» de CxP: el pago queda consistente en las tres.
 */
class FichaController extends Controller
{
    private const PROOF_EXT = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    private const PROOF_MAX = 5 * 1024 * 1024;

    public function __construct(private FinanceService $finance)
    {
    }

    public function create(Request $request)
    {
        $dir = $request->input('direction') === 'out' ? 'out' : 'in';
        $p = new Payment([
            'direction' => $dir,
            'payment_date' => now()->toDateString(),
            'currency' => 'MXN',
            'exchange_rate' => 1,
            'amount' => 0,
            'applied_amount' => 0,
            'status' => 'pendiente',
        ]);
        $cust = $request->input('customer_id');
        $sup = $request->input('supplier_id');
        if ($dir === 'in' && ctype_digit((string) $cust) && Customer::whereKey((int) $cust)->exists()) {
            $p->customer_id = (int) $cust;
        }
        if ($dir === 'out' && ctype_digit((string) $sup) && Supplier::whereKey((int) $sup)->exists()) {
            $p->supplier_id = (int) $sup;
        }
        $doc = ctype_digit((string) $request->input('doc')) ? (int) $request->input('doc') : null;

        return $this->page($p, 'crear', ['doc' => $doc]);
    }

    public function show(Payment $payment)
    {
        $payment->load(['customer', 'supplier', 'paymentMethod', 'createdBy']);

        return $this->page($payment, 'ver');
    }

    private function page(Payment $p, string $mode, array $extra = [])
    {
        return view('admin.payments-v2.ficha.show', array_merge(FichaData::build($p, $mode), [
            'payment' => $p,
            'mode' => $mode,
            'customers' => FichaData::customers(),
            'suppliers' => FichaData::suppliers(),
            'methods' => FichaData::methods(),
            'prefillDoc' => $extra['doc'] ?? null,
        ]));
    }

    /** JSON: documentos abiertos de la contraparte (formulario de Crear). */
    public function openDocuments(Request $request): JsonResponse
    {
        $dir = $request->input('direction') === 'out' ? 'out' : 'in';

        return response()->json(['docs' => FichaData::openDocs($dir, (int) $request->input('party') ?: null)]);
    }

    /** Registrar pago (Crear): validación del diseño (M.validate) y aplicación FIFO o con los montos de «Aplicación». */
    public function store(Request $request): JsonResponse
    {
        $e = [];
        // «Tipo» manda la clave del tipo de pago (in, out o uno creado en la lupa); su base decide la dirección.
        $type = (string) $request->input('direction');
        $types = SapCatalog::paymentTypes();
        $dir = $types[$type][1] ?? null;
        $paymentType = $dir && SapCatalog::hasBase() ? $type : null;
        if (! $dir) {
            $e['direction'] = 'Elige el tipo: un cobro de cliente o un pago a proveedor.';
            $dir = 'in';
        }
        $partyKey = $dir === 'in' ? 'customer_id' : 'supplier_id';
        $partyId = (int) $request->input($partyKey);
        $partyOk = $partyId > 0 && ($dir === 'in' ? Customer::whereKey($partyId)->exists() : Supplier::whereKey($partyId)->exists());
        if (! $partyOk) {
            $e[$partyKey] = $dir === 'in' ? 'Selecciona un cliente.' : 'Selecciona un proveedor.';
        }

        $dateRaw = trim((string) $request->input('payment_date', ''));
        $date = $dateRaw !== '' ? SapDate::parse($dateRaw) : null;
        if ($dateRaw === '') {
            $e['payment_date'] = 'La fecha de pago es obligatoria.';
        } elseif (! $date) {
            $e['payment_date'] = 'La fecha de pago: «' . $dateRaw . '» no tiene el formato DD/MM/AAAA.';
        }

        $amountRaw = trim(str_replace([',', '$', ' '], '', (string) $request->input('amount', '')));
        $amount = is_numeric($amountRaw) ? round((float) $amountRaw, 2) : null;
        if ($amount === null || $amount <= 0) {
            $e['amount'] = 'El monto del pago debe ser mayor a cero.';
        } elseif ($amount > 999999999) {
            $e['amount'] = 'El monto es demasiado grande.';
        }

        $cur = $request->input('currency') === 'USD' ? 'USD' : 'MXN';
        $rateRaw = trim((string) $request->input('exchange_rate', ''));
        $rate = null;
        if ($cur === 'USD') {
            if (! is_numeric($rateRaw) || (float) $rateRaw <= 0) {
                $e['exchange_rate'] = 'Captura el tipo de cambio para operar en USD.';
            } else {
                $rate = (float) $rateRaw;
            }
        }

        $method = trim((string) $request->input('payment_method_id', ''));
        if ($method !== '' && ! PaymentMethod::whereKey((int) $method)->exists()) {
            $e['payment_method_id'] = 'Elige un método de pago del catálogo (F4).';
        }
        $reference = trim((string) $request->input('reference', ''));
        if (mb_strlen($reference) > 120) {
            $e['reference'] = 'La referencia admite hasta 120 caracteres.';
        }
        $notes = trim((string) $request->input('notes', ''));
        if (mb_strlen($notes) > 5000) {
            $e['notes'] = 'Las notas admiten hasta 5000 caracteres.';
        }

        $file = $request->file('proof');
        if ($file instanceof UploadedFile) {
            $ext = strtolower($file->getClientOriginalExtension());
            if (! in_array($ext, self::PROOF_EXT, true)) {
                $e['proof'] = 'Comprobante: «' . $file->getClientOriginalName() . '» no es JPG, PNG, WEBP ni PDF.';
            } elseif ($file->getSize() > self::PROOF_MAX) {
                $e['proof'] = 'Comprobante: pesa ' . number_format($file->getSize() / 1048576, 1) . ' MB; el máximo es 5 MB.';
            }
        }

        $fifo = $request->boolean('fifo');
        $alloc = [];
        if (! $fifo) {
            foreach ((array) $request->input('alloc', []) as $docId => $v) {
                $v = trim(str_replace([',', '$', ' '], '', (string) $v));
                if ($v === '') {
                    continue;
                }
                if (! is_numeric($v) || (float) $v < 0) {
                    $e['alloc'] = 'Aplicación: los montos deben ser números positivos.';
                    break;
                }
                if ((float) $v > 0) {
                    $alloc[] = ['id' => (int) $docId, 'amount' => round((float) $v, 2)];
                }
            }
        }

        if ($e) {
            return response()->json([
                'message' => 'Revisa el pago: ' . count($e) . ' ' . (count($e) === 1 ? 'campo con error' : 'campos con error'),
                'errors' => array_map(fn ($m) => [$m], $e),
            ], 422);
        }

        try {
            $payment = DB::transaction(function () use ($dir, $paymentType, $partyKey, $partyId, $date, $amount, $cur, $rate, $method, $reference, $notes, $file, $fifo, $alloc) {
                $payment = $this->finance->registerPayment([
                    'direction' => $dir,
                    'payment_type' => $paymentType,
                    $partyKey => $partyId,
                    'payment_date' => $date,
                    'amount' => $amount,
                    'currency' => $cur,
                    'exchange_rate' => $rate,
                    'payment_method_id' => $method !== '' ? (int) $method : null,
                    'reference' => $reference !== '' ? $reference : null,
                    'notes' => $notes !== '' ? $notes : null,
                ], $file instanceof UploadedFile ? $file : null, [], auth()->id());

                $allocations = $fifo ? $this->finance->fifoAllocations($payment) : $alloc;
                if ($allocations) {
                    $this->finance->applyPayment($payment, $allocations);
                }

                return $payment->fresh();
            });
        } catch (DomainException $ex) {
            return response()->json(['message' => $ex->getMessage(), 'errors' => ['alloc' => [$ex->getMessage()]]], 422);
        }

        $n = $payment->applications()->count();
        $msg = 'Pago ' . $payment->number . ' registrado por ' . FichaData::money($payment->amount) . ' ' . $payment->currency
            . ($n ? ' · aplicado a ' . $n . ' ' . ($n === 1 ? 'documento' : 'documentos') : ' · sin aplicar')
            . ($payment->unappliedAmount() > 0 && $n ? ' · quedan ' . FichaData::money($payment->unappliedAmount()) . ' sin aplicar' : '');
        session()->flash('success', $msg);

        return response()->json([
            'message' => $msg,
            'payment' => ['id' => $payment->id, 'number' => $payment->number],
            'redirect' => route('admin.payments-v2.show', $payment),
        ], 201);
    }

    /** Aplicar a documentos (pestaña Aplicación): {fifo:1} o {alloc:{docId: monto en moneda del documento}}. */
    public function apply(Request $request, Payment $payment): JsonResponse
    {
        try {
            if ($request->boolean('fifo')) {
                $allocations = $this->finance->fifoAllocations($payment);
                if (! $allocations) {
                    throw new DomainException($payment->unappliedAmount() > 0 ? 'La contraparte no tiene documentos abiertos en los que se pueda aplicar.' : 'El pago ya está aplicado por completo.');
                }
            } else {
                $allocations = [];
                foreach ((array) $request->input('alloc', []) as $docId => $v) {
                    $v = trim(str_replace([',', '$', ' '], '', (string) $v));
                    if ($v === '') {
                        continue;
                    }
                    if (! is_numeric($v) || (float) $v < 0) {
                        throw new DomainException('Los montos a aplicar deben ser números positivos.');
                    }
                    $allocations[] = ['id' => (int) $docId, 'amount' => round((float) $v, 2)];
                }
            }
            $this->finance->applyPayment($payment, $allocations);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $payment->refresh();

        return $this->ok('Aplicación registrada · sin aplicar ' . FichaData::money($payment->unappliedAmount()) . ' ' . $payment->currency, $payment, 'aplicacion');
    }

    public function unapply(Payment $payment, int $application): JsonResponse
    {
        $app = PaymentApplication::where('payment_id', $payment->id)->findOrFail($application);
        $doc = $app->document();
        try {
            $this->finance->unapply($app);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->ok('Se desaplicó ' . ($doc?->number ?: 'el documento') . '; recuperó su saldo.', $payment->refresh(), 'aplicacion');
    }

    public function reconcile(Payment $payment): JsonResponse
    {
        return $this->action($payment, fn ($p) => $this->finance->reconcile($p), 'Pago ' . $payment->number . ' conciliado.', 'conciliacion');
    }

    public function unreconcile(Payment $payment): JsonResponse
    {
        return $this->action($payment, fn ($p) => $this->finance->unreconcile($p), 'Se quitó la conciliación de ' . $payment->number . '.', 'conciliacion');
    }

    private function action(Payment $payment, \Closure $fn, string $ok, string $tab): JsonResponse
    {
        try {
            $fn($payment);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->ok($ok, $payment->refresh(), $tab);
    }

    private function ok(string $msg, Payment $p, string $tab): JsonResponse
    {
        session()->flash('success', $msg);

        return response()->json([
            'message' => $msg,
            'payment' => ['id' => $p->id, 'status' => $p->status, 'applied' => (float) $p->applied_amount, 'unapplied' => $p->unappliedAmount()],
            'redirect' => route('admin.payments-v2.show', $p) . '?tab=' . $tab,
        ]);
    }
}
