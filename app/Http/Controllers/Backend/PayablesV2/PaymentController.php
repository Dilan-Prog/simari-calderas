<?php

namespace App\Http\Controllers\Backend\PayablesV2;

use App\Http\Controllers\Controller;
use App\Models\Payable;
use App\Models\PaymentMethod;
use App\Services\Finance\FinanceAttachmentService;
use App\Services\FinanceService;
use App\Support\PayablesV2\FichaData;
use App\Support\PayablesV2\FichaValidator;
use App\Support\SapDate;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Cuentas por pagar v2 · «Registrar pago · CXP-…» (espejo de «Registrar cobro» de CxC en el diseño): registra un
 * pago saliente al proveedor con FinanceService::registerPayment (direction 'out') y lo aplica completo a esta
 * cuenta por pagar. Mensajes del diálogo del diseño (cxSave, kind 'cobro', adaptados a pago).
 *
 * «Cuenta / banco»: payments no tiene columna de cuenta y el formulario clásico no ofrece catálogo de cuentas;
 * se elige de los datos bancarios del catálogo de métodos de pago y se guarda en las notas del pago.
 *
 * Comprobante (SAP.files.picker en el diálogo): se guarda como archivo privado compartido de Finanzas
 * (FinanceAttachmentService::store, attachable payable = esta cuenta, kind comprobante, payment_id = el pago nuevo),
 * que es lo que lista la pestaña «Archivos». Además se le pasa una copia a FinanceService::registerPayment, que la
 * deja en payments.proof_path: así el módulo de Pagos (ficha del pago, «Ver comprobante») la sigue mostrando.
 */
class PaymentController extends Controller
{
    private const MAX = 10 * 1024 * 1024;

    private const TYPES = ['pdf' => 'PDF', 'jpg' => 'JPG', 'jpeg' => 'JPG', 'png' => 'PNG', 'xml' => 'XML'];

    public function __construct(private FinanceService $finance, private FinanceAttachmentService $files)
    {
    }

    public function store(Request $request, Payable $payable)
    {
        if (! $payable->isOpen() || ! ((float) $payable->balance > 0)) {
            $msg = $payable->number . ($payable->status === 'cancelada' ? ' está cancelada: no admite pagos' : ' no tiene saldo pendiente');

            return response()->json(['message' => $msg], 422);
        }

        $e = [];
        $balance = round((float) $payable->balance, 2);

        $dateRaw = trim((string) $request->input('payment_date', ''));
        $date = $dateRaw !== '' ? SapDate::parse($dateRaw) : null;
        if ($dateRaw === '') {
            $e['payment_date'] = 'La fecha del pago es obligatoria.';
        } elseif (! $date) {
            $e['payment_date'] = 'La fecha del pago: «' . $dateRaw . '» no tiene el formato DD/MM/AAAA.';
        } elseif ($date > now()->toDateString()) {
            $e['payment_date'] = 'La fecha del pago no puede ser posterior a hoy (' . SapDate::d(now()) . ').';
        }

        $amountRaw = trim((string) $request->input('amount', ''));
        $amount = FichaValidator::num($amountRaw);
        if (is_nan($amount)) {
            $e['amount'] = $amountRaw !== '' ? 'Monto: «' . $amountRaw . '» no es un número.' : 'El monto es obligatorio.';
        } elseif (! ($amount > 0)) {
            $e['amount'] = 'El monto debe ser mayor a 0.';
        } elseif ($amount > $balance + 0.001) {
            $e['amount'] = 'El monto no puede ser mayor al saldo (' . FichaValidator::money($balance) . ').';
        }

        $methods = FichaData::methods();
        $method = trim((string) $request->input('payment_method_id', ''));
        if ($method === '' && $methods) {
            $e['payment_method_id'] = 'Elige el método de pago (F4).';
        } elseif ($method !== '' && ! PaymentMethod::whereKey((int) $method)->exists()) {
            $e['payment_method_id'] = 'Elige el método de pago (F4).';
        }

        $accounts = FichaData::accounts();
        $account = trim((string) $request->input('account', ''));
        if ($accounts && ($account === '' || ! isset($accounts[$account]))) {
            $e['account'] = 'Elige la cuenta o banco (F4).';
        }

        $reference = trim((string) $request->input('reference', ''));
        if (mb_strlen($reference) > 120) {
            $e['reference'] = 'La referencia admite hasta 120 caracteres.';
        }

        $file = $request->file('proof');
        if ($file instanceof UploadedFile && ($m = $this->fileError($file))) {
            $e['proof'] = $m;
        }

        if ($e) {
            return response()->json([
                'message' => 'Revisa el pago: ' . count($e) . ' campo(s) con error',
                'errors' => array_map(fn ($m) => [$m], $e),
            ], 422);
        }

        $amount = round($amount, 2);
        // Copia para el módulo de Pagos (registerPayment mueve el archivo que recibe); el original va a FinanceAttachment.
        $paymentsCopy = $file instanceof UploadedFile ? $this->copyOf($file) : null;
        try {
            $payment = $this->finance->registerPayment([
                'direction' => 'out',
                'supplier_id' => $payable->supplier_id,
                'payment_date' => $date,
                'amount' => $amount,
                'currency' => $payable->currency,
                'exchange_rate' => $payable->exchange_rate,
                'payment_method_id' => $method !== '' ? (int) $method : null,
                'reference' => $reference !== '' ? $reference : null,
                'notes' => $account !== '' ? 'Cuenta / banco: ' . $account : null,
            ], $paymentsCopy, [['id' => $payable->id, 'amount' => $amount]], auth()->id());
        } catch (DomainException $ex) {
            return response()->json(['message' => $ex->getMessage()], 422);
        } finally {
            if ($paymentsCopy && is_file($paymentsCopy->getPathname())) {
                @unlink($paymentsCopy->getPathname()); // registerPayment no la usó (error) o ya la movió
            }
        }

        $proofNote = '';
        if ($file instanceof UploadedFile) {
            try {
                $this->files->store($file, 'payable', (int) $payable->id, 'comprobante', (int) $payment->id, auth()->id());
            } catch (DomainException $ex) {
                $proofNote = ' · el comprobante no se adjuntó: ' . $ex->getMessage();
            }
        }

        $payable->refresh();
        $left = round((float) $payable->balance, 2);
        $message = 'Pago ' . $payment->number . ' por ' . FichaValidator::money($amount) . ' aplicado a ' . $payable->number
            . ' · saldo ' . FichaValidator::money($left) . ($left <= 0 ? ' · Pagada' : ' · Parcial') . $proofNote;

        return response()->json([
            'message' => $message,
            'payment' => ['id' => $payment->id, 'number' => $payment->number, 'amount' => $amount],
            'payable' => ['id' => $payable->id, 'balance' => $left, 'paid' => (float) $payable->paid_amount, 'status' => $payable->status],
            'redirect' => route('admin.payables-v2.show', $payable) . '?tab=pagos',
        ], 201);
    }

    /** Copia temporal del archivo subido (UploadedFile en modo prueba: move() la renombra sin is_uploaded_file). */
    private function copyOf(UploadedFile $file): ?UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cxp');
        if (! $tmp || ! @copy($file->getRealPath(), $tmp)) {
            return null;
        }

        return new UploadedFile($tmp, $file->getClientOriginalName(), $file->getClientMimeType(), null, true);
    }

    /** cxChk del diseño. */
    private function fileError(UploadedFile $file): string
    {
        $name = $file->getClientOriginalName();
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! isset(self::TYPES[$ext])) {
            return '«' . $name . '»: tipo no permitido. Usa PDF, JPG, PNG, XML.';
        }
        if (! ($file->getSize() > 0)) {
            return '«' . $name . '» está vacío.';
        }
        if ($file->getSize() > self::MAX) {
            return '«' . $name . '» pesa ' . number_format($file->getSize() / 1048576, 1) . ' MB: el máximo es 10 MB.';
        }

        return '';
    }
}
