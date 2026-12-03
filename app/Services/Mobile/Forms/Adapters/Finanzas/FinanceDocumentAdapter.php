<?php

namespace App\Services\Mobile\Forms\Adapters\Finanzas;

use App\Services\Erp\DocumentFlow;
use App\Services\FinanceService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\ConflictException;
use App\Services\Mobile\Forms\FieldRules;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Base de Cuentas por cobrar y por pagar en la app (misma mecánica que
 * FinanceDocumentController del panel). Todo pasa por FinanceService.
 *
 * Alta en dos modos (campo `origin`):
 *  - `manual`: createReceivable / createPayable con las reglas del panel.
 *  - desde pedido u OC: createReceivableFromSalesOrder / createPayableFromPurchaseOrder
 *    (el botón «Generar» del panel). Si el origen ya tiene un documento no
 *    cancelado → 409 con ese documento; si el origen está cancelado o no aplica →
 *    422 con el mensaje del servicio.
 *
 * Todo es `validate`: el servidor revalida estado y saldos al sincronizar; si el
 * documento ya no admite la operación por algo que cambió en el servidor (pagos
 * aplicados, cancelado) se responde 409 con los valores actuales.
 */
abstract class FinanceDocumentAdapter extends BaseAdapter
{
    /** La edición reemplaza importes y fechas: siempre se compara la versión. */
    public bool $alwaysCheckVersion = true;

    /** @return class-string<Model> Receivable|Payable */
    abstract protected function docClass(): string;

    /** customer_id | supplier_id */
    abstract protected function partyCol(): string;

    /** sales_order | purchase_order */
    abstract protected function originKey(): string;

    /** Campo del documento origen en el formulario: sales_order_id | purchase_order_id */
    abstract protected function originField(): string;

    /** Reglas propias del módulo (además de documentRules del panel). */
    abstract protected function partyRules(): array;

    /** Alta desde el documento origen (servicio del panel). */
    abstract protected function createFromOrigin(int $originId, array $validated, WriteContext $ctx): Model;

    /** Documento no cancelado que ya existe para el origen, si hay. */
    abstract protected function existingForOrigin(int $originId): ?Model;

    /** Folio del documento origen, para mensajes. */
    abstract protected function originLabel(int $originId): string;

    protected function finance(): FinanceService
    {
        return app(FinanceService::class);
    }

    // ── Validación ─────────────────────────────────────────────────────────

    public function rules(?Model $record = null): array
    {
        return PanelRules::documentRules() + $this->partyRules();
    }

    protected function originRules(): array
    {
        $table = $this->originKey() === 'sales_order' ? 'sales_orders' : 'purchase_orders';

        return [
            'origin'            => 'required|in:manual,' . $this->originKey(),
            $this->originField() => "required|integer|exists:{$table},id",
            'credit_days'       => 'nullable|integer|min:0|max:3650',
            'notes'             => 'nullable|string|max:5000',
        ];
    }

    protected function attributes(): array
    {
        return FieldRules::attributes($this->fields());
    }

    // ── Valores para editar ────────────────────────────────────────────────

    public function values(Model $record): array
    {
        $out = parent::values($record);
        // En edición siempre se capturan los importes (aunque haya nacido de un pedido/OC).
        $out['origin'] = 'manual';
        foreach (['credit_days'] as $k) {
            $out[$k] = $record->{$k} !== null ? (int) $record->{$k} : null;
        }
        foreach (['exchange_rate', 'subtotal', 'tax_total', 'total'] as $k) {
            $out[$k] = $record->{$k} !== null ? (float) $record->{$k} : null;
        }

        return $out + $this->state($record);
    }

    /** Estado y saldos actuales (para visible_when y para los conflictos). */
    protected function state(Model $doc): array
    {
        return [
            'number'      => $doc->number,
            'status'      => $doc->status,
            'currency'    => $doc->currency,
            'total'       => (float) $doc->total,
            'paid_amount' => (float) $doc->paid_amount,
            'balance'     => (float) $doc->balance,
            'has_payments' => $doc->applications()->exists(),
        ];
    }

    protected function conflict(Model $doc, string $message): ConflictException
    {
        $doc = $doc->fresh() ?? $doc;

        return new ConflictException($message, $doc->updated_at?->toIso8601String(), $this->values($doc));
    }

    // ── Alta ───────────────────────────────────────────────────────────────

    public function create(array $data, WriteContext $ctx): Model
    {
        $origin = $data['origin'] ?? 'manual';

        if ($origin === $this->originKey()) {
            $validated = Validator::make($data, $this->originRules(), [], $this->attributes())->validate();
            $originId = (int) $validated[$this->originField()];

            if ($existing = $this->existingForOrigin($originId)) {
                throw new ConflictException(
                    "{$this->originLabel($originId)} ya tiene el documento {$existing->number}; no se generó otro.",
                    $existing->updated_at?->toIso8601String(),
                    ['id' => $existing->getKey()] + $this->state($existing),
                );
            }

            return $this->createFromOrigin($originId, $validated, $ctx);
        }

        // Sin internet la app puede no mandar la fecha: se usa cuándo se capturó.
        if (blank($data['issue_date'] ?? null)) {
            $data['issue_date'] = $ctx->occurredAt->toDateString();
        }
        $validated = Validator::make($data, ['origin' => 'nullable|in:manual,' . $this->originKey()] + $this->rules(), [], $this->attributes())->validate();
        unset($validated['origin']);
        $validated['due_date'] = $validated['due_date'] ?? null;

        return $this->createManual($validated, $ctx);
    }

    abstract protected function createManual(array $validated, WriteContext $ctx): Model;

    // ── Edición ────────────────────────────────────────────────────────────

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        unset($data['origin'], $data[$this->originField()]);
        $validated = Validator::make($data, $this->rules($record), [], $this->attributes())->validate();

        $doc = $record->fresh();
        if ($doc->status === 'cancelada') {
            throw $this->conflict($doc, "{$doc->number} ya está cancelada; no se puede editar.");
        }
        $hasPayments = $doc->applications()->exists();
        $party = $this->partyCol();
        if ($hasPayments && (int) $validated[$party] !== (int) $doc->{$party}) {
            throw $this->conflict($doc, $party === 'customer_id'
                ? 'No se puede cambiar el cliente con pagos aplicados.'
                : 'No se puede cambiar el proveedor con pagos aplicados.');
        }
        if ($hasPayments && strtoupper((string) $validated['currency']) !== $doc->currency) {
            throw $this->conflict($doc, 'No se puede cambiar la moneda de un documento con pagos aplicados.');
        }

        try {
            return $this->finance()->updateDocument($doc, $validated);
        } catch (DomainException $e) {
            // «El total no puede ser menor a lo ya pagado»: lo pagado cambió en el servidor.
            if ($hasPayments && str_contains($e->getMessage(), 'pagado')) {
                throw $this->conflict($doc, $e->getMessage() . ' Ya hay ' . number_format((float) $doc->paid_amount, 2) . " {$doc->currency} pagados.");
            }
            throw $e;
        }
    }

    // ── Borrado (FinanceDocumentController::destroy) ───────────────────────

    public function delete(Model $record, WriteContext $ctx): void
    {
        DB::transaction(function () use ($record) {
            $doc = $this->docClass()::whereKey($record->getKey())->lockForUpdate()->first();
            if (! $doc) {
                return; // ya no existe: borrado idempotente
            }
            if ($doc->applications()->exists()) {
                throw $this->conflict($doc, "{$doc->number} tiene pagos aplicados; desaplícalos o cancela el documento.");
            }
            DocumentFlow::unlinkAll($doc);
            $doc->delete();
        });
    }

    // ── Acciones ───────────────────────────────────────────────────────────

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'cancel') {
            throw new NotFoundHttpException("Acción «{$action}» no disponible.");
        }

        return DB::transaction(function () use ($record) {
            $doc = $this->docClass()::whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            if ($doc->status === 'cancelada') {
                return $doc; // ya estaba cancelada: mismo resultado
            }
            if ($doc->applications()->exists()) {
                throw $this->conflict($doc, "{$doc->number} tiene pagos aplicados; primero desaplica los pagos.");
            }

            return $this->finance()->cancelDocument($doc)->fresh();
        });
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'cancel'
            && in_array($record->status, ['pendiente', 'parcial', 'vencida'], true)
            && ! $record->applications()->exists();
    }
}
