<?php

namespace App\Http\Middleware;

use App\Support\SapPayablesUi;
use Closure;
use Illuminate\Http\Request;

/** Rutas de la vista SAP de Cuentas por pagar (sap.payables): 404 si el interruptor no está encendido para este usuario. */
class EnsureSapPayablesUi
{
    public const SESSION_KEY = 'sap_payables_classic';

    public function handle(Request $request, Closure $next)
    {
        abort_unless(SapPayablesUi::enabled(), 404);

        if ($request->isMethod('GET') && ! $request->expectsJson() && $request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $next($request);
    }
}
