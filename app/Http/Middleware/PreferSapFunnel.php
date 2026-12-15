<?php

namespace App\Http\Middleware;

use App\Support\SapFunnelUi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Embudo de Venta clásico (/admin/embudo-de-venta y su Configuración): con el Embudo v2 encendido para el usuario
 * lleva a la vista nueva, que ya no enlaza a la clásica (9900e6b9) y acepta los mismos parámetros
 * (pipeline_id, open_conversation, lead, search, agent_id, unread, stale). Varias pantallas v2 (Tareas, Pipelines,
 * dependencias de Negocios) siguen enlazando a la ruta clásica: así abren el tablero v2 con su lupa F4.
 * ?clasica=1 se queda en la clásica el resto de la sesión, como en los demás módulos. JSON, embed y POST no pasan por aquí.
 */
class PreferSapFunnel
{
    public const SESSION_KEY = 'sap_funnel_classic';

    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(self::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(self::SESSION_KEY)) {
            return $next($request);
        }

        $user = $request->user();
        $target = match ($request->route()?->getName()) {
            'admin.whatsapp-funnel.index' => SapFunnelUi::enabled($user) ? 'admin.funnel-v2.index' : null,
            'admin.whatsapp-funnel.settings' => SapFunnelUi::settingsEnabled($user) ? 'admin.funnel-v2.settings.edit' : null,
            default => null,
        };

        if (! $target || ! Route::has($target)) {
            return $next($request);
        }

        return redirect()->route($target, $request->query());
    }
}
