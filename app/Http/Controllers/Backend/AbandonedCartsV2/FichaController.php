<?php

namespace App\Http\Controllers\Backend\AbandonedCartsV2;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\SystemLog;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;

/**
 * Carritos abandonados v2 — Ficha (solo Ver) de Ecommerce-abandoned-carts.dc.html: General, Artículos e Historial.
 * La pestaña «Recuperación» y los campos marcados como propuesta en el diseño no existen en el sistema: no se pintan.
 */
class FichaController extends Controller
{
    public function show(int $cart)
    {
        $c = Cart::select(CartCatalog::COLUMNS)
            ->with(['customer', 'convertedToStoreOrder', 'items.product' => fn ($q) => $q->withTrashed()])
            ->withExists('adVisit')->findOrFail($cart);
        abort_if($c->is_still_pending && $c->items->isEmpty(), 404);

        $who = CartCatalog::contact($c);
        $age = CartCatalog::age($c->last_activity_at);
        $log = SystemLog::with('performedBy')->where('entity_type', 'cart')->where('entity_id', $c->id)->where('action', 'updated')->latest('id')->first();
        // Una marca de descarte con actividad y sin registro la puso la tienda: el cliente retomó sus artículos.
        $resumed = $c->dismissed_at && ! $log && $c->last_activity_at;
        $status = match (true) {
            $c->converted_to_store_order_id !== null => ['Convertido en orden', 'ok'],
            (bool) $resumed => ['Retomado por el cliente', 'info'],
            $c->dismissed_at !== null => ['Descartado', 'neu'],
            $age === '' => ['En uso', 'info'],
            $c->checkout_started_at !== null => ['Checkout abandonado', 'warn'],
            default => ['Carrito abandonado', 'neu'],
        };

        $index = route('admin.abandoned-carts-v2.index');
        $client = $c->customer ? route('admin.clients.information', $c->customer_id) : null;
        $order = $c->convertedToStoreOrder;
        $why = DismissController::blocker($c);
        $dt = fn ($v, $e = '—') => SapDate::dt($v, $e);
        $value = Grid::money($c->subtotal());
        $pieces = (int) $c->items->sum('quantity');
        $title = 'Carrito #' . $c->id;
        $tabLabels = ['general' => 'General', 'articulos' => 'Artículos', 'historial' => 'Historial'];

        $f = [
            'mode' => 'ver',
            'section' => 'Ecommerce',
            'title' => $title,
            'crumb' => 'Carritos abandonados',
            'indexUrl' => $index,
            'classic' => route('admin.abandoned-carts.index'),
            'actions' => [
                ['id' => 'client', 'label' => 'Ver ficha de cliente', 'icon' => 'user', 'group' => 1] + ($client ? ['href' => $client, 'tooltip' => 'Abrir la ficha del cliente'] : ['enabled' => false, 'tooltip' => 'Es invitado: no tiene ficha']),
                ['id' => 'cart-dismiss', 'label' => 'Descartar', 'icon' => 'delete', 'danger' => true, 'group' => 2, 'shortcut' => 'Supr', 'enabled' => $why === null, 'permission' => ['abandoned-carts', 'edit'],
                    'tooltip' => $why === null ? 'Quitar de la lista (pide confirmación)' : 'No se puede descartar: ' . $why],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 3, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 3, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir el carrito'],
            ],
            'pageKey' => 'abandoned-carts-v2-ficha',
            'tabs' => [['key' => 'general', 'label' => 'General'], ['key' => 'articulos', 'label' => 'Artículos', 'count' => $pieces], ['key' => 'historial', 'label' => 'Historial']],
            'head' => [
                'tint' => $c->checkout_started_at ? '#fef3c7' : '#f0f1f3', 'tileColor' => $c->checkout_started_at ? '#a16207' : '#4b5563',
                'svg' => 'M9 22a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM20 22a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6',
                'eyebrow' => ($c->checkout_started_at ? 'CHECKOUT' : 'CARRITO') . ' · ' . ($c->customer ? 'CON CUENTA' : 'INVITADO'),
                'name' => $who['name'],
                'status' => $status,
                'idLabel' => 'Carrito', 'id' => '#' . $c->id,
                'keys' => [['Última actividad', $dt($c->last_activity_at)], ['Checkout iniciado', $dt($c->checkout_started_at)], ['Antigüedad', CartCatalog::AGES[$age][1] ?? '—']],
                'chips' => [['VALOR', $value], ['ARTÍCULOS', (string) $pieces], ['CONTACTO', $who['email'] || $who['phone'] ? 'Sí' : 'No']],
            ],
            'band' => $why !== null ? [$status[0] . '.', 'Ya no aparece en la lista de carritos abandonados.'] : null,
            'panels' => 'admin.abandoned-carts-v2.panels',
            'data' => [
                'c' => $c, 'ro' => true, 'who' => $who, 'client' => $client, 'value' => $value, 'pieces' => $pieces,
                'activity' => [
                    ['Última actividad', $dt($c->last_activity_at)],
                    ['Checkout iniciado', $dt($c->checkout_started_at, 'No')],
                    ['Convertido en orden', $order?->order_number ?? 'No', null, $order && Grid::can('orders', 'view') ? route('admin.store-orders-v2.show', $order->id) : null],
                    [$resumed ? 'Retomado por el cliente' : 'Descartado', $dt($c->dismissed_at, 'No')],
                ],
                'history' => $this->history($c, $log, (bool) $resumed),
            ],
            'config' => [
                'mode' => 'ver', 'id' => $c->id, 'label' => $title,
                'noun' => ['one' => 'carrito', 'many' => 'carritos'],
                'indexUrl' => $index,
                'tabLabels' => $tabLabels,
                'cartDismiss' => CartCatalog::dialogConfig(),
                'row' => ['id' => $c->id, 'name' => $who['name'], 'value' => $c->subtotal(), 'notes' => CartCatalog::dismissNotes($c, (bool) $c->ad_visit_exists)],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    /** Movimientos que el sistema sí guarda, del más nuevo al más viejo: [cuándo, quién, qué, color]. */
    private function history(Cart $c, ?SystemLog $log, bool $resumed): array
    {
        $order = $c->convertedToStoreOrder;

        return collect([
            [$c->created_at, 'Tienda', 'Se creó el carrito', '#15803d'],
            [$c->items->max('created_at'), 'Tienda', 'Agregó el último artículo al carrito', '#2563eb'],
            [$c->checkout_started_at, 'Tienda', 'Inició el checkout', '#a16207'],
            [$c->last_activity_at, 'Tienda', 'Última actividad en el carrito', '#9ca3af'],
            [$order?->created_at, 'Tienda', 'Se convirtió en la orden ' . $order?->order_number, '#15803d'],
            [$c->dismissed_at, $resumed ? 'Tienda' : (Grid::userName($log?->performedBy) ?: 'Sin registro de quién'), $resumed ? 'El cliente retomó sus artículos' : 'Descartó el carrito', '#b91c1c'],
        ])->filter(fn ($i) => $i[0] !== null)->sortByDesc(fn ($i) => $i[0]->getTimestamp())
            ->map(fn ($i) => [SapDate::dt($i[0]), $i[1], $i[2], $i[3]])->values()->all();
    }
}
