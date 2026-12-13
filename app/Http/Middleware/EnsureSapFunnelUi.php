<?php

namespace App\Http\Middleware;

use App\Support\SapFunnelUi;
use Closure;
use Illuminate\Http\Request;

/**
 * Rutas de la vista SAP del Embudo de Venta: 404 si el interruptor no está encendido para este usuario.
 * `sap.funnel` = tablero; `sap.funnel:settings` = Configuración v2.
 */
class EnsureSapFunnelUi
{
    public function handle(Request $request, Closure $next, string $screen = 'board')
    {
        abort_unless($screen === 'settings' ? SapFunnelUi::settingsEnabled() : SapFunnelUi::enabled(), 404);

        return $next($request);
    }
}
