<?php

namespace App\Http\Middleware;

use App\Support\SapOrdersUi;
use Closure;
use Illuminate\Http\Request;

/**
 * Con el setting `ui.sap_orders_default` encendido, el listado y el detalle clásicos de Pedidos llevan a la
 * vista nueva. La clásica sigue existiendo: con ?clasica=1 se queda en ella el resto de la sesión (hasta volver
 * a abrir la vista nueva). Las llamadas JSON y el modo incrustado (embed=1) no pasan por aquí.
 */
class PreferSapOrders
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(EnsureSapOrdersUi::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(EnsureSapOrdersUi::SESSION_KEY) || ! SapOrdersUi::defaultOn() || ! SapOrdersUi::enabled()) {
            return $next($request);
        }

        $order = $request->route('salesOrder');
        $orderId = is_object($order) ? $order->getKey() : $order;

        $target = match ($request->route()?->getName()) {
            'admin.sales-orders.index' => route('admin.orders-v2.index', $request->query()),
            'admin.sales-orders.show'  => route('admin.orders-v2.show', $orderId),
            default                    => null,
        };

        return $target ? redirect()->to($target) : $next($request);
    }
}
