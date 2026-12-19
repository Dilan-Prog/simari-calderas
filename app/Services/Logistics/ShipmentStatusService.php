<?php

namespace App\Services\Logistics;

use App\Actions\AdvanceStoreOrderStatus;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Support\ShipmentStatus;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Cambio de estatus de un envío (tienda o B2B): transiciones de ShipmentStatus::allowedTransitions, motivo y nota
 * obligatorios en «incidencia», bitácora (shipment_status_logs) y, al entregar, avance automático de la orden de
 * tienda (AdvanceStoreOrderStatus, no-op si ya no aplica). Lo usan el listado clásico (ShipmentController) y la
 * vista SAP (ShipmentsV2).
 */
class ShipmentStatusService
{
    /** @throws InvalidArgumentException con el campo del error en getCode(): 1 status, 2 motivo, 3 note. */
    public function change(Shipment $shipment, string $to, ?string $motivo, ?string $note, ?int $userId): Shipment
    {
        if (! in_array($to, ShipmentStatus::allowedTransitions($shipment->status), true)) {
            throw new InvalidArgumentException('No se puede pasar de «' . (ShipmentStatus::meta($shipment->status)['label'] ?? $shipment->status)
                . '» a «' . (ShipmentStatus::meta($to)['label'] ?? $to) . '».', 1);
        }
        if ($motivo !== null && $motivo !== '' && ! isset(ShipmentStatus::MOTIVOS[$motivo])) {
            throw new InvalidArgumentException('El motivo no es válido.', 2);
        }
        if ($to === 'incidencia') {
            if (blank($motivo)) {
                throw new InvalidArgumentException('Selecciona un motivo de incidencia.', 2);
            }
            if (blank($note)) {
                throw new InvalidArgumentException('Describe la incidencia en la nota interna.', 3);
            }
        }

        DB::transaction(function () use ($shipment, $to, $motivo, $note, $userId) {
            ShipmentStatusLog::create([
                'shipment_id' => $shipment->id,
                'from_status' => $shipment->status,
                'to_status' => $to,
                'note' => $note ?: null,
                'motivo' => $motivo ?: null,
                'changed_by_user_id' => $userId,
            ]);

            $shipment->update([
                'status' => $to,
                'motivo' => $to === 'incidencia' ? $motivo : $shipment->motivo,
                'incidencia_note' => $to === 'incidencia' ? $note : $shipment->incidencia_note,
            ]);
        });

        if ($to === 'entregado' && $shipment->storeOrder) {
            (new AdvanceStoreOrderStatus)($shipment->storeOrder, 'entregado', 'Avance automático: envío entregado');
        }

        return $shipment;
    }
}
