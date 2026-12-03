<?php

namespace App\Services\Mobile\Forms\Adapters\Finanzas;

use App\Models\Receivable;
use App\Models\SalesOrder;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Cuentas por cobrar (ReceivableController del panel).
 *
 * El alta manual de la app no captura el origen de referencia (source_type,
 * source_id, project_id): el panel no valida su coherencia con el cliente
 * (hallazgo 3 de la bóveda). Para ligar un pedido se usa `origin = sales_order`,
 * que sí pasa por las reglas del botón «Generar cuenta por cobrar».
 */
class ReceivableAdapter extends FinanceDocumentAdapter
{
    protected function docClass(): string
    {
        return Receivable::class;
    }

    protected function partyCol(): string
    {
        return 'customer_id';
    }

    protected function originKey(): string
    {
        return 'sales_order';
    }

    protected function originField(): string
    {
        return 'sales_order_id';
    }

    protected function partyRules(): array
    {
        return ['customer_id' => 'required|integer|exists:customers,id'];
    }

    protected function createManual(array $validated, WriteContext $ctx): Model
    {
        return $this->finance()->createReceivable($validated, $ctx->user->id);
    }

    protected function existingForOrigin(int $originId): ?Model
    {
        return Receivable::where('source_type', 'sales_order')->where('source_id', $originId)
            ->where('status', '!=', 'cancelada')->first();
    }

    protected function originLabel(int $originId): string
    {
        return 'El pedido ' . (SalesOrder::whereKey($originId)->value('order_number') ?? "#{$originId}");
    }

    protected function createFromOrigin(int $originId, array $validated, WriteContext $ctx): Model
    {
        return DB::transaction(function () use ($originId, $validated, $ctx) {
            $order = SalesOrder::whereKey($originId)->lockForUpdate()->firstOrFail();
            $overrides = filled($validated['notes'] ?? null) ? ['notes' => $validated['notes']] : [];

            // Igual que el botón del panel: sin días de crédito = 0.
            return $this->finance()->createReceivableFromSalesOrder(
                $order,
                isset($validated['credit_days']) ? (int) $validated['credit_days'] : 0,
                $overrides,
                $ctx->user->id,
            );
        });
    }
}
