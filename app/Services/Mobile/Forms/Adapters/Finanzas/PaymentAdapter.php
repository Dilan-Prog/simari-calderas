<?php

namespace App\Services\Mobile\Forms\Adapters\Finanzas;

use App\Models\Payable;
use App\Models\Payment;
use App\Models\PaymentApplication;
use App\Models\Receivable;
use App\Services\FinanceService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\FieldRules;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Pagos (PaymentController del panel): registrar, aplicar, desaplicar,
 * conciliar, quitar conciliación, cancelar y borrar. Todo pasa por FinanceService.
 *
 * Sin internet (`validate`): antes de aplicar se bloquean el pago y los
 * documentos y se comprueba que la aplicación siga cabiendo en los saldos
 * actuales. Si ya no cabe (la factura se pagó desde el panel, se canceló, el
 * pago ya no tiene disponible…) no se aplica nada y se responde 409 con los
 * saldos actuales para que el usuario decida.
 *
 * Diferencia deliberada con el panel (hallazgo D-03 de la bóveda): desde la app
 * solo se concilia un pago **totalmente** aplicado.
 *
 * Un pago no se edita: se cancela y se registra otro.
 */
class PaymentAdapter extends BaseAdapter
{
    private const PROOF_RULES = 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120';

    protected function finance(): FinanceService
    {
        return app(FinanceService::class);
    }

    /** Reglas de PaymentController::store, con las asignaciones como renglones. */
    public function rules(?Model $record = null): array
    {
        return [
            'direction'         => 'required|in:in,out',
            'customer_id'       => 'required_if:direction,in|nullable|integer|exists:customers,id',
            'supplier_id'       => 'required_if:direction,out|nullable|integer|exists:suppliers,id',
            'payment_date'      => 'required|date',
            'amount'            => 'required|numeric|min:0.01|max:999999999',
            'currency'          => 'required|in:MXN,USD',
            'exchange_rate'     => 'nullable|numeric|min:0.0001|max:99999',
            'payment_method_id' => 'nullable|integer|exists:payment_methods,id',
            'reference'         => 'nullable|string|max:120',
            'notes'             => 'nullable|string|max:5000',
        ] + $this->allocationRules();
    }

    protected function allocationRules(): array
    {
        return [
            'fifo'                        => 'nullable|boolean',
            'allocations'                 => 'nullable|array|max:100',
            'allocations.*.document_type' => 'required|in:receivable,payable',
            'allocations.*.document_id'   => 'required|integer|min:1',
            'allocations.*.amount'        => 'required|numeric|min:0|max:99999999',
        ];
    }

    protected function attributes(): array
    {
        return FieldRules::attributes($this->fields());
    }

    /**
     * Catálogo de `allocations.document_id` (catálogo dependiente, § 1 del contrato):
     * documentos de la contraparte del pago. Depende de `document_type` (hermano del
     * renglón), `direction` y `customer_id`/`supplier_id` (del formulario o, en la
     * acción «Aplicar», del pago). Sin `ids[]`: solo abiertos con saldo, vencimiento
     * más antiguo primero (FinanceService::openDocumentsFor). Con `ids[]` se respeta
     * la contraparte y el tipo pero no el estado (un documento que se pagó mientras
     * tanto lo resuelve el adaptador con 409).
     */
    public static function openDocumentOptions(array $args): array
    {
        $depends = (array) ($args['depends'] ?? []);
        $record = $args['record'] ?? null;
        $direction = $depends['direction'] ?? ($record?->direction ?? null);
        if (! in_array($direction, ['in', 'out'], true)) {
            return ['data' => [], 'current_page' => 1, 'last_page' => 1];
        }
        $expected = $direction === 'in' ? Receivable::APPLICABLE_TYPE : Payable::APPLICABLE_TYPE;
        if (filled($depends['document_type'] ?? null) && $depends['document_type'] !== $expected) {
            return ['data' => [], 'current_page' => 1, 'last_page' => 1];
        }
        $partyCol = $direction === 'in' ? 'customer_id' : 'supplier_id';
        $partyId = $depends[$partyCol] ?? ($record?->{$partyCol} ?? null);
        if (! is_numeric($partyId)) {
            return ['data' => [], 'current_page' => 1, 'last_page' => 1];
        }

        $class = $direction === 'in' ? Receivable::class : Payable::class;
        $query = $class::query()->where($partyCol, (int) $partyId);
        $ids = (array) ($args['ids'] ?? []);
        if ($ids) {
            $query->whereIn('id', $ids);
        } else {
            $query->whereIn('status', $class::openStatuses())->where('balance', '>', 0);
            $q = trim((string) ($args['q'] ?? ''));
            if ($q !== '') {
                $query->where('number', 'like', '%' . addcslashes($q, '%_\\') . '%');
            }
        }
        $page = max(1, (int) ($args['page'] ?? 1));
        $paginator = $query->orderBy('due_date')->orderBy('id')->paginate((int) ($args['per_page'] ?? 50), ['*'], 'page', $page);

        return [
            'data' => $paginator->getCollection()->map(fn (Model $doc) => [
                'value'    => (int) $doc->id,
                'label'    => (string) $doc->number,
                'subtitle' => 'Saldo ' . number_format((float) $doc->balance, 2) . " {$doc->currency}"
                    . ($doc->due_date ? ' · vence ' . $doc->due_date->format('Y-m-d') : ''),
                'balance'  => (float) $doc->balance,
                'currency' => $doc->currency,
            ])->values()->all(),
            'current_page' => $paginator->currentPage(),
            'last_page'    => $paginator->lastPage(),
        ];
    }

    /**
     * Convierte los renglones de la app al formato de FinanceService
     * ([['id' => docId, 'amount' => monto]]) y comprueba que el tipo de documento
     * corresponda a la dirección del pago.
     */
    protected function allocations(array $validated, string $direction): array
    {
        $expected = $direction === 'in' ? Receivable::APPLICABLE_TYPE : Payable::APPLICABLE_TYPE;
        $out = [];
        foreach ((array) ($validated['allocations'] ?? []) as $i => $line) {
            if ($line['document_type'] !== $expected) {
                throw ValidationException::withMessages([
                    "allocations.$i.document_type" => $direction === 'in'
                        ? 'Un cobro de cliente solo se aplica a cuentas por cobrar.'
                        : 'Un pago a proveedor solo se aplica a cuentas por pagar.',
                ]);
            }
            if (round((float) $line['amount'], 2) > 0) {
                $out[] = ['id' => (int) $line['document_id'], 'amount' => round((float) $line['amount'], 2)];
            }
        }

        return $out;
    }

    // ── Valores ────────────────────────────────────────────────────────────

    public function values(Model $record): array
    {
        /** @var Payment $record */
        $out = parent::values($record);
        $out['fifo'] = false;
        $out['amount'] = (float) $record->amount;
        $out['exchange_rate'] = (float) $record->exchange_rate;

        return $out + $this->state($record);
    }

    /** Estado, montos y aplicaciones actuales (para visible_when, desaplicar y conflictos). */
    protected function state(Payment $payment): array
    {
        return [
            'number'         => $payment->number,
            'status'         => $payment->status,
            'amount'         => (float) $payment->amount,
            'applied_amount' => (float) $payment->applied_amount,
            'unapplied'      => $payment->unappliedAmount(),
            'currency'       => $payment->currency,
            'applications'   => $payment->applications()->orderBy('id')->get()->map(function (PaymentApplication $a) {
                $doc = $a->document();

                return [
                    'application_id' => $a->id,
                    'document_type'  => $a->applicable_type,
                    'document_id'    => (int) $a->applicable_id,
                    'number'         => $doc?->number,
                    'amount_applied' => (float) $a->amount_applied,
                    'amount_payment' => (float) $a->amount_payment,
                ];
            })->all(),
        ];
    }

    protected function conflict(Payment $payment, string $message, array $extra = []): ConflictException
    {
        $payment = $payment->fresh() ?? $payment;

        return new ConflictException($message, $payment->updated_at?->toIso8601String(), $this->values($payment) + $extra);
    }

    // ── Registrar ──────────────────────────────────────────────────────────

    public function create(array $data, WriteContext $ctx): Model
    {
        // Fecha del pago = cuándo se capturó en el teléfono si no se indicó.
        if (blank($data['payment_date'] ?? null)) {
            $data['payment_date'] = $ctx->occurredAt->toDateString();
        }
        $validated = Validator::make($data, $this->rules(), [], $this->attributes())->validate();
        $proof = $ctx->file('proof');
        Validator::make(['proof' => $proof], ['proof' => self::PROOF_RULES], [], ['proof' => 'comprobante'])->validate();

        if ($validated['direction'] === 'in') {
            $validated['supplier_id'] = null;
        } else {
            $validated['customer_id'] = null;
        }
        $fifo = (bool) ($validated['fifo'] ?? false);
        $allocations = $fifo ? [] : $this->allocations($validated, $validated['direction']);
        $paymentData = array_diff_key($validated, array_flip(['fifo', 'allocations']));

        try {
            return DB::transaction(function () use ($paymentData, $fifo, $allocations, $proof, $ctx) {
                $payment = $this->finance()->registerPayment($paymentData, null, [], $ctx->user->id);

                if ($fifo || $allocations) {
                    $payment = $this->applyChecked($payment, $allocations, $fifo, true);
                }
                // El comprobante se guarda al final: si la aplicación choca no queda
                // un archivo huérfano (hallazgo 4 de la bóveda).
                if ($proof) {
                    $payment->proof_path = $this->finance()->storeProof($proof);
                    $payment->save();
                }

                return $payment->fresh();
            });
        } catch (ConflictException $e) {
            throw new ConflictException('No se registró el pago. ' . $e->getMessage(), null, $e->serverValues);
        }
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Un pago no se edita: cancélalo y registra otro.');
    }

    // ── Aplicar con revalidación de saldos ─────────────────────────────────

    /**
     * Bloquea el pago y los documentos (mismo orden que FinanceService::applyPayment),
     * comprueba que todo siga cabiendo y aplica. Si no cabe → ConflictException con
     * los saldos actuales; nada se aplica.
     *
     * Con `$fifo` el reparto se calcula ya con el pago bloqueado (en el panel se
     * calcula antes del bloqueo; hallazgo 6).
     */
    protected function applyChecked(Payment $payment, array $allocations, bool $fifo, bool $creating = false): Payment
    {
        return DB::transaction(function () use ($payment, $allocations, $fifo, $creating) {
            $locked = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['cancelado', 'conciliado'], true)) {
                throw $this->conflict($locked, "El pago {$locked->number} está " . Payment::statusLabel($locked->status) . '; no se puede aplicar.');
            }

            if ($fifo) {
                $allocations = $this->finance()->fifoAllocations($locked);
                if (! $allocations) {
                    throw new DomainException('No hay documentos abiertos de esta contraparte o el pago ya no tiene monto disponible.');
                }
            }
            if (! $allocations) {
                throw new DomainException('Captura al menos un monto a aplicar.');
            }

            $docClass = $locked->isIncoming() ? Receivable::class : Payable::class;
            $partyCol = $locked->isIncoming() ? 'customer_id' : 'supplier_id';
            $payRate = (float) ($locked->exchange_rate ?: 1);
            $remaining = $locked->unappliedAmount();
            $requested = 0.0;

            $merged = [];
            foreach ($allocations as $a) {
                $merged[(int) $a['id']] = round(($merged[(int) $a['id']] ?? 0) + (float) $a['amount'], 2);
            }

            $problems = [];
            $documents = [];
            foreach ($merged as $docId => $amount) {
                $doc = $docClass::whereKey($docId)->lockForUpdate()->first();
                if (! $doc) {
                    $problems[] = "el documento #{$docId} ya no existe";
                    $documents[] = ['document_id' => $docId, 'exists' => false, 'requested' => $amount];
                    continue;
                }
                if ((int) $doc->{$partyCol} !== (int) $locked->{$partyCol}) {
                    // Error de captura, no un cambio en el servidor.
                    throw new DomainException("El documento {$doc->number} pertenece a otra contraparte.");
                }
                $balance = round((float) $doc->balance, 2);
                $documents[] = [
                    'document_type' => $doc::APPLICABLE_TYPE, 'document_id' => $doc->id, 'exists' => true,
                    'number' => $doc->number, 'status' => $doc->status, 'currency' => $doc->currency,
                    'total' => (float) $doc->total, 'paid_amount' => (float) $doc->paid_amount,
                    'balance' => $balance, 'requested' => $amount,
                ];
                if (! $doc->isOpen()) {
                    $problems[] = "{$doc->number} ya está " . mb_strtolower($doc::statusLabel($doc->status));
                    continue;
                }
                if ($amount > $balance + FinanceService::TOLERANCE) {
                    $problems[] = "{$doc->number} ahora tiene saldo de " . number_format($balance, 2) . " {$doc->currency} y querías aplicar " . number_format($amount, 2);
                    continue;
                }
                $requested += round(min($amount, $balance) * (float) ($doc->exchange_rate ?: 1) / $payRate, 2);
            }
            if (! $problems && $requested > $remaining + FinanceService::TOLERANCE) {
                $problems[] = "el pago {$locked->number} solo tiene " . number_format($remaining, 2) . " {$locked->currency} disponibles y querías aplicar " . number_format($requested, 2);
            }

            if ($problems) {
                $message = 'Los saldos cambiaron: ' . implode('; ', $problems) . '. No se aplicó nada.';
                if ($creating) {
                    throw new ConflictException($message, null, ['documents' => $documents]);
                }
                throw $this->conflict($locked, $message, ['documents' => $documents]);
            }

            return $this->finance()->applyPayment($locked, array_map(
                fn ($id, $amount) => ['id' => $id, 'amount' => $amount],
                array_keys($merged),
                array_values($merged),
            ));
        });
    }

    // ── Borrar (PaymentController::destroy) ────────────────────────────────

    public function delete(Model $record, WriteContext $ctx): void
    {
        $this->finance()->deletePayment($record);
    }

    // ── Acciones ───────────────────────────────────────────────────────────

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Payment $record */
        return match ($action) {
            'apply'       => $this->apply($record, $data),
            'unapply'     => $this->unapply($record, $data),
            'reconcile'   => $this->reconcile($record),
            'unreconcile' => $this->finance()->unreconcile($record)->fresh(),
            'cancel'      => $this->finance()->cancelPayment($record),
            default       => throw new NotFoundHttpException("Acción «{$action}» no disponible."),
        };
    }

    protected function apply(Payment $payment, array $data): Payment
    {
        $validated = Validator::make($data, $this->allocationRules(), [], $this->attributes())->validate();
        $fifo = (bool) ($validated['fifo'] ?? false);
        $allocations = $fifo ? [] : $this->allocations($validated, $payment->direction);

        return $this->applyChecked($payment, $allocations, $fifo);
    }

    protected function unapply(Payment $payment, array $data): Payment
    {
        $validated = Validator::make($data, [
            'application_id' => 'nullable|integer|min:1|required_without:document_id',
            'document_id'    => 'nullable|integer|min:1',
        ], [], ['application_id' => 'aplicación', 'document_id' => 'documento'])->validate();

        $query = PaymentApplication::where('payment_id', $payment->id);
        if (! empty($validated['application_id'])) {
            $query->whereKey($validated['application_id']);
        } else {
            $query->where('applicable_type', $payment->isIncoming() ? Receivable::APPLICABLE_TYPE : Payable::APPLICABLE_TYPE)
                ->where('applicable_id', $validated['document_id']);
        }
        $application = $query->first();
        if (! $application) {
            throw $this->conflict($payment, 'Esa aplicación ya no existe en el pago (quizá ya se desaplicó o el pago se canceló).');
        }

        return $this->finance()->unapply($application);
    }

    protected function reconcile(Payment $payment): Payment
    {
        $payment = $payment->fresh();
        if ($payment->status !== 'aplicado') {
            throw $this->conflict($payment, "El pago {$payment->number} está " . mb_strtolower(Payment::statusLabel($payment->status)) . '; solo se concilia un pago aplicado.');
        }
        if ($payment->unappliedAmount() > FinanceService::TOLERANCE) {
            throw new DomainException('El pago tiene ' . number_format($payment->unappliedAmount(), 2) . " {$payment->currency} sin aplicar; aplícalo completo antes de conciliarlo.");
        }

        return $this->finance()->reconcile($payment)->fresh();
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var Payment $record */
        return match ($action) {
            'apply'       => in_array($record->status, ['pendiente', 'aplicado'], true) && $record->unappliedAmount() > FinanceService::TOLERANCE,
            'unapply'     => $record->status === 'aplicado',
            'reconcile'   => $record->status === 'aplicado' && $record->unappliedAmount() <= FinanceService::TOLERANCE,
            'unreconcile' => $record->status === 'conciliado',
            'cancel'      => in_array($record->status, ['pendiente', 'aplicado'], true),
            default       => false,
        };
    }
}
