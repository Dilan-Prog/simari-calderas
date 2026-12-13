<?php

namespace App\Http\Middleware;

use App\Support\SapFunnelUi;
use Closure;
use Illuminate\Http\Request;

/** Rutas de la vista SAP del Embudo de Venta: 404 si el interruptor no está encendido para este usuario. */
class EnsureSapFunnelUi
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(SapFunnelUi::enabled(), 404);

        return $next($request);
    }
}
