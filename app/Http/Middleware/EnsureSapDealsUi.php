<?php

namespace App\Http\Middleware;

use App\Support\SapDealsUi;
use Closure;
use Illuminate\Http\Request;

/**
 * Rutas de la vista SAP de Negocios (sap.deals) y de Pipelines (sap.deals:pipelines):
 * 404 si el interruptor no está encendido para este usuario.
 */
class EnsureSapDealsUi
{
    public const SESSION_KEY = 'sap_deals_classic';

    public function handle(Request $request, Closure $next, string $area = 'deals')
    {
        $on = $area === 'pipelines' ? SapDealsUi::pipelinesEnabled() : SapDealsUi::enabled();
        abort_unless($on, 404);

        // Abrir la vista nueva deja de fijar la clásica para el resto de la sesión.
        if ($request->isMethod('GET') && ! $request->expectsJson() && $request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $next($request);
    }
}
