<?php

namespace App\Http\Middleware;

use App\Support\SapPaymentsUi;
use Closure;
use Illuminate\Http\Request;

/** Rutas de la vista SAP de Pagos (sap.payments): 404 si el interruptor no está encendido para este usuario. */
class EnsureSapPaymentsUi
{
    public const SESSION_KEY = 'sap_payments_classic';

    public function handle(Request $request, Closure $next)
    {
        abort_unless(SapPaymentsUi::enabled(), 404);

        if ($request->isMethod('GET') && ! $request->expectsJson() && $request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $next($request);
    }
}
