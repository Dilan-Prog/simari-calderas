<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Models\Cart;
use App\Models\GoogleConversion;
use App\Models\StoreOrder;
use App\Models\StoreOrderStatusLog;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\StoreOrderStatus;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Órdenes de la tienda. Nacen en el checkout: desde la app solo se cambia el
 * estatus (acción `status`), con las mismas reglas que
 * StoreOrderController::updateStatus (transiciones de StoreOrderStatus, motivo
 * al cancelar, nota al retroceder, conversión «Compra» de Google Ads la primera
 * vez que entra a pagada). Los correos al cliente los dispara el observer.
 *
 * Como el cambio puede llegar tarde desde la Bandeja (y Mercado Pago cambia el
 * estatus solo), si `from_status` no coincide con el actual se rechaza con 409
 * en vez de forzar el cambio.
 */
class StoreOrderAdapter extends OperacionAdapter
{
    /** Mismo conjunto que StoreOrderController::PAGADAS_STATUSES (privado allá). */
    private const PAGADAS_STATUSES = ['pagado', 'en_preparacion', 'enviado', 'entregado'];

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Las órdenes de la tienda nacen en el checkout; no se crean a mano.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new DomainException('Las órdenes de la tienda no se editan; solo se cambia su estatus.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('Las órdenes de la tienda no se eliminan.');
    }

    public function values(Model $record): array
    {
        return ['status' => $record->status, 'from_status' => $record->status];
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'status' && StoreOrderStatus::allowedTransitions($record->status) !== [];
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'status') {
            throw $this->unknownAction($action);
        }
        $v = $this->validateWith($data, [
            'status'      => ['required', 'string', Rule::in(array_keys(StoreOrderStatus::META))],
            'motivo'      => ['nullable', 'string', Rule::in(array_keys(StoreOrderStatus::MOTIVOS))],
            'note'        => ['nullable', 'string', 'max:2000'],
            'from_status' => ['nullable', 'string'],
        ], [], ['status' => 'estatus', 'note' => 'nota', 'motivo' => 'motivo']);

        return $this->asUser($ctx, fn () => DB::transaction(function () use ($record, $v, $ctx) {
            /** @var StoreOrder $order */
            $order = StoreOrder::lockForUpdate()->findOrFail($record->getKey());

            if (! empty($v['from_status']) && $v['from_status'] !== $order->status) {
                if ($order->status === $v['status']) {
                    return $order; // reintento de la Bandeja ya aplicado
                }
                throw $this->conflict($order, 'El estatus de la orden cambió a «'.(StoreOrderStatus::META[$order->status]['label'] ?? $order->status).'» mientras tanto; no se aplicó el cambio.');
            }
            if (! in_array($v['status'], StoreOrderStatus::allowedTransitions($order->status), true)) {
                throw ValidationException::withMessages(['status' => 'Transición no permitida desde el estatus actual.']);
            }
            if ($v['status'] === 'cancelado' && empty($v['motivo'])) {
                throw ValidationException::withMessages(['motivo' => 'Selecciona un motivo de cancelación.']);
            }
            if (StoreOrderStatus::isBackward($order->status, $v['status']) && empty($v['note'])) {
                throw ValidationException::withMessages(['note' => 'Explica en una nota interna por qué se retrocede el estatus.']);
            }

            $enteringPagadas = ! in_array($order->status, self::PAGADAS_STATUSES, true)
                && in_array($v['status'], self::PAGADAS_STATUSES, true);

            StoreOrderStatusLog::create([
                'store_order_id'     => $order->id,
                'from_status'        => $order->status,
                'to_status'          => $v['status'],
                'note'               => $v['note'] ?? null,
                'motivo'             => $v['motivo'] ?? null,
                'changed_by_user_id' => $ctx->user->id,
            ]);
            $order->update(['status' => $v['status']]);

            if ($enteringPagadas) {
                $adVisit = Cart::where('converted_to_store_order_id', $order->id)->first()?->adVisit;
                if ($adVisit && ($adVisit->gclid || $adVisit->wbraid)) {
                    try {
                        GoogleConversion::create([
                            'gclid'            => $adVisit->gclid,
                            'wbraid'           => $adVisit->wbraid,
                            'conversion_name'  => 'Compra',
                            'conversion_value' => $order->total,
                            'currency_code'    => $order->currency ?? 'MXN',
                            'conversion_time'  => $ctx->occurredAt,
                            'order_id'         => $order->order_number,
                            'status'           => 'stored',
                        ]);
                    } catch (\Throwable $e) {
                        // igual que el panel: no debe tronar el cambio de estatus
                    }
                }
            }

            return $order;
        }));
    }
}
