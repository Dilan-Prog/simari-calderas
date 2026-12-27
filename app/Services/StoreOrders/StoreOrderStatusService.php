<?php

namespace App\Services\StoreOrders;

use App\Models\Cart;
use App\Models\GoogleConversion;
use App\Models\StoreOrder;
use App\Models\StoreOrderStatusLog;
use App\Support\StoreOrderStatus;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Cambio manual del estatus de una orden de la tienda: transiciones de StoreOrderStatus, motivo al cancelar, nota al
 * retroceder, bitácora (store_order_status_logs) y conversión «Compra» de Google Ads la primera vez que entra a pagada.
 * Lo usan el listado clásico (StoreOrderController) y la vista SAP (StoreOrdersV2). El correo al cliente lo dispara
 * StoreOrderEmailObserver. No cobra ni devuelve dinero en Mercado Pago.
 */
class StoreOrderStatusService
{
    /** Estatus que cuentan como «pagada» (indicadores y conversión de Google Ads). */
    public const PAGADAS = ['pagado', 'en_preparacion', 'enviado', 'entregado'];

    /**
     * $from = estatus que veía el usuario: si Mercado Pago (u otra persona) ya lo cambió, no se aplica nada.
     *
     * @throws InvalidArgumentException con el campo del error en getCode(): 1 status, 2 motivo, 3 note.
     */
    public function change(StoreOrder $order, string $to, ?string $motivo, ?string $note, ?int $userId, ?string $from = null): StoreOrder
    {
        DB::transaction(function () use ($order, $to, $motivo, $note, $userId, $from) {
            $current = (string) StoreOrder::whereKey($order->getKey())->lockForUpdate()->value('status');
            if ($current !== $order->status) {
                $order->status = $current;
                $order->syncOriginalAttribute('status');
            }
            if ($from !== null && $from !== '' && $from !== $current) {
                throw new InvalidArgumentException('El estatus cambió a «' . self::label($current) . '» mientras tanto; revisa la orden y vuelve a intentarlo.', 1);
            }
            self::check($current, $to, $motivo, $note);

            StoreOrderStatusLog::create([
                'store_order_id'     => $order->id,
                'from_status'        => $current,
                'to_status'          => $to,
                'note'               => $note ?: null,
                'motivo'             => $to === 'cancelado' ? $motivo : null,
                'changed_by_user_id' => $userId,
            ]);
            $order->update(['status' => $to]);

            // La conversión solo se crea la PRIMERA vez que la orden entra al conjunto «pagada».
            if (! in_array($current, self::PAGADAS, true) && in_array($to, self::PAGADAS, true)) {
                $this->googleConversion($order);
            }
        });

        return $order;
    }

    /** @throws InvalidArgumentException */
    public static function check(string $current, string $to, ?string $motivo, ?string $note): void
    {
        if (! in_array($to, StoreOrderStatus::allowedTransitions($current), true)) {
            throw new InvalidArgumentException('No se puede pasar de «' . self::label($current) . '» a «' . self::label($to) . '».', 1);
        }
        if ($to === 'cancelado' && ! isset(StoreOrderStatus::MOTIVOS[(string) $motivo])) {
            throw new InvalidArgumentException('Selecciona un motivo de cancelación.', 2);
        }
        if (StoreOrderStatus::isBackward($current, $to) && blank($note)) {
            throw new InvalidArgumentException('Explica en una nota interna por qué se retrocede el estatus.', 3);
        }
    }

    public static function label(string $status): string
    {
        return StoreOrderStatus::meta($status)['label'] ?? $status;
    }

    /** Solo si la compra vino de un anuncio (gclid o wbraid); sin eso no hay nada que reportar a Google Ads. */
    private function googleConversion(StoreOrder $order): void
    {
        try {
            $adVisit = Cart::where('converted_to_store_order_id', $order->id)->first()?->adVisit;
            if (! $adVisit || (! $adVisit->gclid && ! $adVisit->wbraid)) {
                return;
            }
            GoogleConversion::create([
                'gclid'            => $adVisit->gclid,
                'wbraid'           => $adVisit->wbraid,
                'conversion_name'  => 'Compra',
                'conversion_value' => $order->total,
                'currency_code'    => $order->currency ?? 'MXN',
                'conversion_time'  => now(),
                'order_id'         => $order->order_number,
                'status'           => 'stored',
            ]);
        } catch (\Throwable $e) {
            report($e); // no debe tronar el cambio de estatus
        }
    }
}
