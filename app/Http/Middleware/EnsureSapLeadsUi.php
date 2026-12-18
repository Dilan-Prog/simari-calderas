<?php

namespace App\Http\Middleware;

use App\Support\SapLeadsUi;
use Closure;
use Illuminate\Http\Request;

/**
 * Rutas de las vistas SAP de la Bandeja de leads: 404 si el interruptor de esa pantalla no está encendido
 * para este usuario. Uso: `sap.leads` (Vista general y ficha), `sap.leads:correo`, `sap.leads:entrada`,
 * `sap.leads:respuestas`. Con `sap.leads:inbox` la pantalla sale del parámetro de ruta {box}.
 */
class EnsureSapLeadsUi
{
    public function handle(Request $request, Closure $next, string $screen = SapLeadsUi::SCREEN_LEADS)
    {
        if ($screen === 'inbox') {
            $screen = $request->route('box') === SapLeadsUi::SCREEN_MAIL ? SapLeadsUi::SCREEN_MAIL : SapLeadsUi::SCREEN_ENTRY;
        }

        abort_unless(SapLeadsUi::enabled(null, $screen), 404);

        return $next($request);
    }
}
