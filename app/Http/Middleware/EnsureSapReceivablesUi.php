<?php

namespace App\Http\Middleware;

use App\Support\SapReceivablesUi;
use Closure;
use Illuminate\Http\Request;

/** Rutas de la vista SAP de Cuentas por Cobrar: 404 si el interruptor no está encendido para este usuario. */
class EnsureSapReceivablesUi
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(SapReceivablesUi::enabled(), 404);

        return $next($request);
    }
}
