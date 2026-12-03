<?php

namespace App\Services\Mobile\Forms\Adapters\Operacion;

use App\Actions\AdvanceStoreOrderStatus;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\StoreOrder;
use App\Services\Erp\DocumentFlow;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\ShipmentStatus;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Envíos de tienda y B2B. El panel tiene esta lógica en los controladores
 * (ShipmentController::store/updateStatus/destroy y ShipmentB2bController::
 * store/update), sin servicio; aquí se replica igual, con las mismas reglas.
 *
 * - `kind = tienda`: un envío por orden de la tienda; con `avanzar` la orden
 *   pasa a «enviado» (AdvanceStoreOrderStatus).
 * - `kind = b2b`: desde un pedido (`sales_order_id`) o una cotización
 *   (`quote_id`), con enlace en el Document Flow. No mueve inventario.
 * - Cambio de estatus (`status`): solo hacia adelante (ShipmentStatus); al
 *   llegar a «entregado» la orden de tienda avanza y se manda el correo.
 */
class ShipmentAdapter extends OperacionAdapter
{
    public function rules(?Model $record = null): array
    {
        return [
            'kind'              => ['required', 'in:tienda,b2b'],
            'store_order_id'    => ['required_if:kind,tienda', 'nullable', 'integer', 'exists:store_orders,id'],
            'sales_order_id'    => ['nullable', 'integer', 'exists:sales_orders,id'],
            'quote_id'          => ['nullable', 'integer', 'exists:quotes,id'],
            'carrier_id'        => ['nullable', 'integer', 'exists:carriers,id'],
            'guia'              => ['required', 'string', 'max:80'],
            'fecha_envio'       => ['required', 'date'],
            'eta'               => ['nullable', 'date', 'after_or_equal:fecha_envio'],
            'bultos'            => ['required', 'integer', 'min:1'],
            'peso'              => ['nullable', 'numeric', 'min:0'],
            'costo'             => ['nullable', 'numeric', 'min:0'],
            'avanzar'           => ['nullable', 'boolean'],
            'customer_id'       => ['nullable', 'integer', 'exists:customers,id'],
            'order_number_ref'  => ['nullable', 'string', 'max:60'],
            'recipient_name'    => ['required_if:kind,b2b', 'nullable', 'string', 'max:160'],
            'recipient_company' => ['nullable', 'string', 'max:160'],
            'origin_address'    => ['nullable', 'string', 'max:1000'],
            'delivery_address'  => ['required_if:kind,b2b', 'nullable', 'string', 'max:1000'],
            'recipient_phone'   => ['nullable', 'string', 'max:40'],
            'recipient_email'   => ['nullable', 'email', 'max:160'],
        ];
    }

    public function values(Model $record): array
    {
        /** @var Shipment $record */
        $out = parent::values($record);
        $out['kind'] = $record->isB2b() ? 'b2b' : 'tienda';
        $out['status'] = $record->status;
        if ($record->isB2b()) {
            $out['sales_order_id'] = $record->shippable_type === 'sales_order' ? $record->shippable_id : null;
        }

        return $out;
    }

    private const B2B_KEYS = [
        'carrier_id', 'guia', 'customer_id', 'order_number_ref', 'recipient_name', 'recipient_company',
        'origin_address', 'delivery_address', 'recipient_phone', 'recipient_email', 'quote_id',
        'fecha_envio', 'eta', 'bultos', 'peso', 'costo',
    ];

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);

        return $v['kind'] === 'tienda' ? $this->createStore($v, $ctx) : $this->createB2b($v, $ctx);
    }

    /** ShipmentController::store. */
    private function createStore(array $v, WriteContext $ctx): Model
    {
        if (mb_strlen(str_replace(' ', '', $v['guia'])) < 8) {
            throw ValidationException::withMessages(['guia' => 'La guía debe tener al menos 8 caracteres (sin contar espacios).']);
        }

        return $this->asUser($ctx, function () use ($v, $ctx) {
            $shipment = DB::transaction(function () use ($v, $ctx) {
                $order = StoreOrder::lockForUpdate()->findOrFail($v['store_order_id']);
                if ($order->shipment()->exists()) {
                    throw new DomainException('Esta orden ya tiene un envío registrado.');
                }
                $shipment = Shipment::create([
                    'store_order_id'     => $order->id,
                    'carrier_id'         => $v['carrier_id'] ?? null,
                    'guia'               => $v['guia'],
                    'status'             => 'preparando',
                    'fecha_envio'        => $v['fecha_envio'],
                    'eta'                => $v['eta'] ?? null,
                    'bultos'             => $v['bultos'],
                    'peso'               => $v['peso'] ?? null,
                    'costo'              => $v['costo'] ?? null,
                    'created_by_user_id' => $ctx->user->id,
                ]);
                $this->log($shipment, null, 'preparando', 'Envío registrado', null, $ctx);

                return $shipment;
            });

            if (! empty($v['avanzar'])) {
                (new AdvanceStoreOrderStatus())(StoreOrder::findOrFail($v['store_order_id']), 'enviado', 'Avance automático por registro de envío');
            }

            return $shipment;
        });
    }

    /** ShipmentB2bController::store. */
    private function createB2b(array $v, WriteContext $ctx): Model
    {
        $order = ! empty($v['sales_order_id']) ? SalesOrder::find($v['sales_order_id']) : null;
        $quote = ! empty($v['quote_id']) ? Quote::find($v['quote_id']) : $order?->quote;
        if (! $order && ! $quote) {
            throw ValidationException::withMessages(['sales_order_id' => 'Elige el pedido o la cotización que se envía.']);
        }
        $shippable = $order ? ['sales_order', $order->id] : ['quote', $quote->id];

        return $this->asUser($ctx, function () use ($v, $ctx, $order, $quote, $shippable) {
            $data = array_intersect_key($v, array_flip(self::B2B_KEYS));
            $shipment = DB::transaction(function () use ($data, $ctx, $order, $quote, $shippable) {
                $shipment = Shipment::create(array_merge($data, [
                    'shippable_type'     => $shippable[0],
                    'shippable_id'       => $shippable[1],
                    'quote_id'           => $data['quote_id'] ?? $quote?->id,
                    'customer_id'        => $data['customer_id'] ?? $order?->customer_id ?? $quote?->customer_id,
                    'status'             => 'preparando',
                    'shipped_at'         => $data['fecha_envio'] ?? null,
                    'created_by_user_id' => $ctx->user->id,
                ]));
                $this->log($shipment, null, 'preparando', 'Envío registrado', null, $ctx);

                return $shipment;
            });

            DocumentFlow::link($order ?? $quote, $shipment);
            if ($order && $quote) {
                DocumentFlow::link($quote, $order);
            }

            return $shipment;
        });
    }

    /** Solo envíos B2B (ShipmentB2bController::update). */
    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Shipment $record */
        if (! $record->isB2b()) {
            throw new DomainException('Los envíos de la tienda no se editan; solo se cambia su estatus.');
        }
        $v = $this->validate(['kind' => 'b2b'] + $data, $record);
        $attrs = array_intersect_key($v, array_flip(self::B2B_KEYS));
        $attrs['shipped_at'] = $v['fecha_envio'] ?? $record->shipped_at;

        return $this->asUser($ctx, function () use ($record, $attrs) {
            $record->update($attrs);

            return $record;
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        if (! in_array($record->status, ['preparando', 'enviado'], true)) {
            throw new DomainException('Este envío ya no se puede eliminar en su estatus actual.');
        }
        $this->asUser($ctx, fn () => $record->delete());
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'status' && ShipmentStatus::allowedTransitions($record->status) !== [];
    }

    /** ShipmentController::updateStatus. `from_status` (opcional) = estatus que veía la app. */
    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'status') {
            throw $this->unknownAction($action);
        }
        $v = $this->validateWith($data, [
            'status'      => ['required', 'string', Rule::in(array_keys(ShipmentStatus::META))],
            'motivo'      => ['nullable', 'string', Rule::in(array_keys(ShipmentStatus::MOTIVOS))],
            'note'        => ['nullable', 'string', 'max:2000'],
            'from_status' => ['nullable', 'string'],
        ], [], ['status' => 'estatus', 'note' => 'nota']);

        if ($v['status'] === 'incidencia') {
            if (empty($v['motivo'])) {
                throw ValidationException::withMessages(['motivo' => 'Selecciona un motivo de incidencia.']);
            }
            if (empty($v['note'])) {
                throw ValidationException::withMessages(['note' => 'Describe la incidencia en la nota interna.']);
            }
        }

        return $this->asUser($ctx, function () use ($record, $v, $ctx) {
            $shipment = DB::transaction(function () use ($record, $v, $ctx) {
                /** @var Shipment $shipment */
                $shipment = Shipment::lockForUpdate()->findOrFail($record->getKey());
                if ($shipment->status === $v['status']) {
                    return $shipment; // reintento: ya aplicado
                }
                if (! in_array($v['status'], ShipmentStatus::allowedTransitions($shipment->status), true)) {
                    if (! empty($v['from_status']) && $v['from_status'] !== $shipment->status) {
                        throw $this->conflict($shipment, 'El estatus del envío cambió a «'.(ShipmentStatus::META[$shipment->status]['label'] ?? $shipment->status).'» mientras tanto.');
                    }
                    throw new DomainException('Transición no permitida para el estatus actual del envío.');
                }
                $this->log($shipment, $shipment->status, $v['status'], $v['note'] ?? null, $v['motivo'] ?? null, $ctx);
                $shipment->update([
                    'status'          => $v['status'],
                    'motivo'          => $v['status'] === 'incidencia' ? $v['motivo'] : $shipment->motivo,
                    'incidencia_note' => $v['status'] === 'incidencia' ? $v['note'] : $shipment->incidencia_note,
                ]);

                return $shipment;
            });

            if ($v['status'] === 'entregado' && $shipment->storeOrder) {
                (new AdvanceStoreOrderStatus())($shipment->storeOrder, 'entregado', 'Avance automático: envío entregado');
            }

            return $shipment;
        });
    }

    private function log(Shipment $shipment, ?string $from, string $to, ?string $note, ?string $motivo, WriteContext $ctx): void
    {
        ShipmentStatusLog::create([
            'shipment_id'        => $shipment->id,
            'from_status'        => $from,
            'to_status'          => $to,
            'note'               => $note,
            'motivo'             => $motivo,
            'changed_by_user_id' => $ctx->user->id,
        ]);
    }
}
