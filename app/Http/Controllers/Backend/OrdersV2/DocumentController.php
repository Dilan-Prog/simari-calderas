<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Services\Orders\OrderObjectPage;
use App\Services\Orders\OrderPresenter;
use App\Services\SalesOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Requisiciones v2 (antes Pedidos) — ficha Ver (PedidoVer.dc.html). Crear y Editar se quitaron (14 dic 2026): las
 * requisiciones se generan solas al aceptar la cotización (QuoteService → SalesOrderService::createFromQuote).
 *
 * GET  create / edit → redirigen (vista general / ficha) con el aviso ONLY_FROM_QUOTE.
 * POST store / PUT update → 409 con el mismo aviso.
 * GET  fromQuote/{quote} → {ok, order} prellenado (lectura), o 409 si la cotización ya tiene requisición.
 * GET  show → admin.orders-v2.ver.show con $page = OrderObjectPage::build().
 */
class DocumentController extends Controller
{
    public function __construct(private SalesOrderService $orders)
    {
    }

    /** Aviso que se muestra en vez de Crear / Editar (las requisiciones solo nacen de una cotización aceptada). */
    public const ONLY_FROM_QUOTE = 'Las requisiciones se generan desde una cotización aceptada; no se crean ni se editan a mano.';

    /** Crear ya no existe en v2: regresa a la vista general con el aviso. */
    public function create(Request $request)
    {
        return redirect()->route('admin.orders-v2.index')->with('status', self::ONLY_FROM_QUOTE);
    }

    /** Editar ya no existe en v2: abre la ficha (modo ver) con el aviso. */
    public function edit(Request $request, SalesOrder $order)
    {
        return redirect()->route('admin.orders-v2.show', $order)->with('status', self::ONLY_FROM_QUOTE);
    }

    public function show(Request $request, SalesOrder $order)
    {
        $page = OrderObjectPage::build($order, ['user' => $request->user()]);

        return view('admin.orders-v2.ver.show', ['page' => $page, 'order' => $order]);
    }

    public function fromQuote(Quote $quote): JsonResponse
    {
        if ($existing = $quote->salesOrders()->orderBy('id')->first()) {
            return response()->json([
                'message' => "La cotización {$quote->quote_number} ya tiene la requisición {$existing->order_number}.",
                'order' => ['id' => $existing->id, 'order_number' => $existing->order_number, 'url' => route('admin.orders-v2.show', $existing)],
            ], 409);
        }
        if ($quote->status !== 'accepted') {
            return response()->json(['message' => "La cotización {$quote->quote_number} no está aceptada.", 'errors' => ['quote_id' => ['La cotización no está aceptada.']]], 422);
        }

        return response()->json(['ok' => true, 'order' => OrderPresenter::fromQuoteState($quote)]);
    }

    /** Crear / Editar por JSON: ya no se permiten en v2 (409 con el aviso). */
    public function store(Request $request): JsonResponse
    {
        return response()->json(['message' => self::ONLY_FROM_QUOTE], 409);
    }

    public function update(Request $request, SalesOrder $order): JsonResponse
    {
        return response()->json(['message' => self::ONLY_FROM_QUOTE], 409);
    }
}
