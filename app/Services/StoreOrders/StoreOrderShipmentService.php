<?php

namespace App\Services\StoreOrders;

use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\StoreOrder;
use Illuminate\Support\Facades\DB;

/**
 * Registro del envío de una orden de la tienda (uno por orden, nace «Preparando»). Lo usan el detalle clásico
 * (ShipmentController::store) y Editar de la vista SAP (StoreOrdersV2). No avanza el estatus de la orden.
 */
class StoreOrderShipmentService
{
    public const MIN_GUIA = 8;

    public static function guiaOk(string $guia): bool
    {
        return mb_strlen(str_replace(' ', '', $guia)) >= self::MIN_GUIA;
    }

    /** $data: carrier_id, guia, fecha_envio, eta, bultos, peso, costo, authorized_by_user_id. */
    public function register(StoreOrder $order, array $data, ?int $userId): Shipment
    {
        return DB::transaction(function () use ($order, $data, $userId) {
            $shipment = Shipment::create([
                'store_order_id'        => $order->id,
                'carrier_id'            => $data['carrier_id'] ?? null,
                'guia'                  => $data['guia'],
                'status'                => 'preparando',
                'fecha_envio'           => $data['fecha_envio'],
                'eta'                   => $data['eta'] ?? null,
                'bultos'                => $data['bultos'],
                'peso'                  => $data['peso'] ?? null,
                'costo'                 => $data['costo'] ?? null,
                'authorized_by_user_id' => $data['authorized_by_user_id'] ?? null,
                'created_by_user_id'    => $userId,
            ]);
            ShipmentStatusLog::create([
                'shipment_id'        => $shipment->id,
                'from_status'        => null,
                'to_status'          => 'preparando',
                'note'               => 'Envío registrado',
                'changed_by_user_id' => $userId,
            ]);

            return $shipment;
        });
    }
}
