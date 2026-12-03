<?php

namespace App\Services\Mobile\Forms\Adapters\Finanzas;

use App\Models\Payable;
use App\Models\PurchaseOrder;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Cuentas por pagar (PayableController del panel).
 *
 * El alta manual de la app no acepta `purchase_order_id`: en el panel esa vía
 * se salta las reglas del botón «desde OC» (hallazgo 2 de la bóveda). Para ligar
 * una OC se usa `origin = purchase_order`, que valida estatus, monto y duplicados.
 */
class PayableAdapter extends FinanceDocumentAdapter
{
    protected function docClass(): string
    {
        return Payable::class;
    }

    protected function partyCol(): string
    {
        return 'supplier_id';
    }

    protected function originKey(): string
    {
        return 'purchase_order';
    }

    protected function originField(): string
    {
        return 'purchase_order_id';
    }

    protected function partyRules(): array
    {
        return [
            'supplier_id'      => 'required|integer|exists:suppliers,id',
            'supplier_invoice' => 'nullable|string|max:60',
        ];
    }

    protected function createManual(array $validated, WriteContext $ctx): Model
    {
        return $this->finance()->createPayable($validated, $ctx->user->id);
    }

    protected function existingForOrigin(int $originId): ?Model
    {
        return Payable::where('purchase_order_id', $originId)->where('status', '!=', 'cancelada')->first();
    }

    protected function originLabel(int $originId): string
    {
        return 'La orden de compra ' . (PurchaseOrder::whereKey($originId)->value('po_number') ?? "#{$originId}");
    }

    protected function createFromOrigin(int $originId, array $validated, WriteContext $ctx): Model
    {
        return DB::transaction(function () use ($originId, $validated, $ctx) {
            $po = PurchaseOrder::whereKey($originId)->lockForUpdate()->firstOrFail();
            $overrides = filled($validated['notes'] ?? null) ? ['notes' => $validated['notes']] : [];

            // Igual que el botón del panel: sin días de crédito = los del proveedor.
            return $this->finance()->createPayableFromPurchaseOrder(
                $po,
                isset($validated['credit_days']) ? (int) $validated['credit_days'] : null,
                $overrides,
                $ctx->user->id,
            );
        });
    }
}
