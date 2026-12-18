<?php

namespace App\Http\Middleware;

use App\Support\SapPayablesUi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Con `ui.sap_payables_default` encendido, el listado, la ficha, Crear y Editar clásicos de Cuentas por pagar
 * llevan a la vista nueva. Con ?clasica=1 se queda en la clásica el resto de la sesión. Las llamadas JSON no pasan por aquí.
 */
class PreferSapPayables
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(EnsureSapPayablesUi::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(EnsureSapPayablesUi::SESSION_KEY) || ! SapPayablesUi::defaultOn() || ! SapPayablesUi::enabled()) {
            return $next($request);
        }

        $id = $request->route('id');
        $query = $request->only(['supplier_id']);

        $target = match ($request->route()?->getName()) {
            'admin.payables.index'  => ['admin.payables-v2.index', []],
            'admin.payables.create' => ['admin.payables-v2.create', $query],
            'admin.payables.show'   => ['admin.payables-v2.show', ['payable' => $id]],
            'admin.payables.edit'   => ['admin.payables-v2.edit', ['payable' => $id]],
            default => null,
        };

        if (! $target || ! Route::has($target[0])) {
            return $next($request);
        }

        return redirect()->route($target[0], $target[1]);
    }
}
