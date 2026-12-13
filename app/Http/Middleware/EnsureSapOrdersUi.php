<?php

namespace App\Http\Middleware;

use App\Support\SapOrdersUi;
use Closure;
use Illuminate\Http\Request;

/** Rutas de la vista SAP de Pedidos: 404 si el interruptor no está encendido para este usuario. */
class EnsureSapOrdersUi
{
    public const SESSION_KEY = 'sap_orders_classic';

    public function handle(Request $request, Closure $next)
    {
        abort_unless(SapOrdersUi::enabled(), 404);

        // Abrir la vista nueva deja de fijar la clásica para el resto de la sesión.
        if ($request->isMethod('GET') && $request->hasSession() && ! $request->expectsJson()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $next($request);
    }
}
