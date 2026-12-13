<?php

namespace App\Http\Middleware;

use App\Support\SapClientsUi;
use Closure;
use Illuminate\Http\Request;

/**
 * Con el setting `ui.sap_clients_default` encendido, el listado y la ficha clásicos de Clientes
 * llevan a la vista nueva. La clásica sigue existiendo: con ?clasica=1 se queda en ella el resto
 * de la sesión (hasta volver a abrir la vista nueva). Las llamadas JSON y la app móvil no pasan por aquí.
 */
class PreferSapClients
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(EnsureSapClientsUi::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(EnsureSapClientsUi::SESSION_KEY) || ! SapClientsUi::defaultOn() || ! SapClientsUi::enabled()) {
            return $next($request);
        }

        $target = match ($request->route()?->getName()) {
            'admin.clients.index'       => route('admin.clients-v2.index', $request->query()),
            'admin.clients.information' => route('admin.clients-v2.show', ['customer' => $request->route('id')]),
            default                     => null,
        };

        return $target ? redirect()->to($target) : $next($request);
    }
}
