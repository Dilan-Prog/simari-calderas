<?php

namespace App\Http\Controllers\Backend\AbandonedCartsV2;

use App\Http\Controllers\Controller;
use App\Models\AdEvent;
use App\Models\AdVisit;
use App\Models\Cart;
use App\Models\SystemLog;
use App\Support\ActivityContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Carritos abandonados v2 — Descartar (una fila, lote o ficha): lo mismo que AbandonedCartController::dismiss y además
 * queda en Auditoría. Salta los que ya no están abandonados (comprados, descartados o con el cliente de vuelta).
 */
class DismissController extends Controller
{
    public function dismiss(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Selecciona al menos un carrito.', 'ids.max' => 'Descarta máximo 500 carritos a la vez.']);

        $done = $skipped = [];
        foreach (array_unique(array_map('intval', $data['ids'])) as $id) {
            $why = DB::transaction(fn () => $this->one($id));
            if ($why === null) {
                $done[] = $id;
            } else {
                $skipped[] = ['id' => $id, 'label' => 'Carrito #' . $id, 'reason' => $why];
            }
        }
        if (! $done) {
            $msg = (count($skipped) > 1 ? 'No se descartó ninguno. ' : '') . $skipped[0]['label'] . ': ' . $skipped[0]['reason'] . '.';

            return response()->json(['message' => $msg, 'skipped' => $skipped], 422);
        }
        $n = count($done);
        $msg = $n === 1 ? 'Carrito descartado' : $n . ' carritos descartados';

        return response()->json([
            'ok' => true, 'done' => $done, 'skipped' => $skipped,
            'message' => $msg . ($skipped ? '; ' . count($skipped) . ' sin cambio (' . $skipped[0]['label'] . ': ' . $skipped[0]['reason'] . ').' : '.'),
        ]);
    }

    /** Por qué no se puede descartar, o null si sí. */
    public static function blocker(?Cart $c): ?string
    {
        return match (true) {
            $c === null => 'ya no existe',
            $c->converted_to_store_order_id !== null => 'ya se convirtió en orden',
            $c->dismissed_at !== null => 'ya no está pendiente',
            CartCatalog::age($c->last_activity_at) === '' => 'el cliente lo está usando',
            default => null,
        };
    }

    private function one(int $id): ?string
    {
        $cart = Cart::whereKey($id)->lockForUpdate()->first();
        if ($why = self::blocker($cart)) {
            return $why;
        }
        $last = $cart->last_activity_at;
        $cart->update(['dismissed_at' => now(), 'last_activity_at' => null]);

        // Evento publicitario, igual que la pantalla clásica: solo al descartar a mano.
        if ($cart->visitor_uuid !== null && ($visit = AdVisit::where('visitor_uuid', $cart->visitor_uuid)->first())) {
            AdEvent::create(['ad_visit_id' => $visit->id, 'event_type' => 'cart_abandoned', 'url' => route('checkout.index'), 'occurred_at' => now()]);
        }

        SystemLog::create([
            'entity_type' => 'cart', 'entity_id' => $cart->id, 'action' => 'updated',
            'source' => ActivityContext::source(), 'batch_id' => ActivityContext::batchId(),
            'old_value' => ['dismissed_at' => null, 'last_activity_at' => $last?->toDateTimeString()],
            'new_value' => ['dismissed_at' => $cart->dismissed_at->toDateTimeString(), 'last_activity_at' => null],
            'performed_by_user_id' => auth()->id(), 'performed_at' => now(),
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
        ]);

        return null;
    }
}
