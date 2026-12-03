<?php

namespace App\Services\Mobile\Forms\Adapters\Ventas;

use App\Models\AdEvent;
use App\Models\AdVisit;
use App\Models\Cart;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Carritos abandonados: solo «Descartar» (AbandonedCartController::dismiss). Va sin internet
 * (`full`): si al sincronizar el carrito ya no está pendiente (se convirtió en pedido o ya se
 * descartó) se ignora en silencio y se devuelve tal cual.
 */
class AbandonedCartAdapter extends BaseAdapter
{
    public function values(Model $record): array
    {
        return [];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Los carritos los crea la tienda en línea.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Los carritos no se editan desde la app.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new NotFoundHttpException('Los carritos no se eliminan desde la app.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if ($action !== 'dismiss') {
            return parent::action($action, $record, $data, $ctx);
        }

        /** @var Cart $record */
        return DB::transaction(function () use ($record, $ctx) {
            $cart = Cart::whereKey($record->id)->lockForUpdate()->firstOrFail();
            if (! $cart->is_still_pending) {
                return $cart;
            }

            $cart->update(['dismissed_at' => $ctx->occurredAt, 'last_activity_at' => null]);

            // Evento de tracking publicitario, igual que el panel (solo descarte manual).
            if ($cart->visitor_uuid !== null && ($adVisit = AdVisit::where('visitor_uuid', $cart->visitor_uuid)->first())) {
                AdEvent::create([
                    'ad_visit_id' => $adVisit->id,
                    'event_type'  => 'cart_abandoned',
                    'url'         => route('checkout.index'),
                    'occurred_at' => $ctx->occurredAt,
                ]);
            }

            return $cart->fresh();
        });
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var Cart $record */
        return $action !== 'dismiss' || $record->is_still_pending;
    }
}
