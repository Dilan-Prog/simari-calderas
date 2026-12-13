<?php

namespace App\Http\Middleware;

use App\Support\SapUi;
use Closure;
use Illuminate\Http\Request;

/**
 * Fase 7: con el setting `ui.sap_products_default` encendido, las pantallas clásicas de Productos
 * (listado, crear y editar) llevan a la vista nueva. La vista clásica sigue existiendo: con
 * ?clasica=1 se queda en ella el resto de la sesión (hasta volver a abrir la vista nueva).
 * Las llamadas internas de la app móvil (store/update/destroy) no pasan por aquí.
 */
class PreferSapProducts
{
    public const SESSION_KEY = 'sap_products_classic';

    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(self::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(self::SESSION_KEY) || ! SapUi::defaultOn() || ! SapUi::enabled()) {
            return $next($request);
        }

        $route = $request->route()?->getName();
        $target = match ($route) {
            'admin.products.index'  => route('admin.products-v2.index', $request->query()),
            'admin.products.create' => route('admin.products-v2.create'),
            'admin.products.edit'   => route('admin.products-v2.show', ['id' => $request->route('id'), 'modo' => 'editar']),
            default                 => null,
        };

        return $target ? redirect()->to($target) : $next($request);
    }
}
