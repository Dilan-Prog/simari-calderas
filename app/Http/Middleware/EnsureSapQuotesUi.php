<?php

namespace App\Http\Middleware;

use App\Support\SapQuotesUi;
use Closure;
use Illuminate\Http\Request;

/** Rutas de la vista SAP de Cotizaciones: 404 si el interruptor no está encendido para este usuario. */
class EnsureSapQuotesUi
{
    public const SESSION_KEY = 'sap_quotes_classic';

    public function handle(Request $request, Closure $next)
    {
        abort_unless(SapQuotesUi::enabled(), 404);

        // Abrir la vista nueva deja de fijar la clásica para el resto de la sesión.
        if ($request->isMethod('GET') && $request->hasSession() && ! $request->expectsJson()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $next($request);
    }
}
