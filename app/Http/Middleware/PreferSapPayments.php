<?php

namespace App\Http\Middleware;

use App\Support\SapPaymentsUi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Con `ui.sap_payments_default` (o «solo v2») encendido, el listado, Registrar pago y la ficha clásicos de Pagos
 * llevan a la vista nueva (así los enlaces de CxC / CxP clásicas abren la v2). Registrar pago conserva
 * direction, customer_id, supplier_id y doc. Con ?clasica=1 se queda en la clásica el resto de la sesión.
 * Las llamadas JSON no pasan por aquí.
 */
class PreferSapPayments
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(EnsureSapPaymentsUi::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(EnsureSapPaymentsUi::SESSION_KEY) || ! SapPaymentsUi::defaultOn() || ! SapPaymentsUi::enabled()) {
            return $next($request);
        }

        $target = match ($request->route()?->getName()) {
            'admin.payments.index' => ['admin.payments-v2.index', []],
            'admin.payments.create' => ['admin.payments-v2.create', array_filter($request->only(['direction', 'customer_id', 'supplier_id', 'doc']), fn ($v) => is_scalar($v) && $v !== '')],
            'admin.payments.show' => ['admin.payments-v2.show', ['payment' => $request->route('id')]],
            default => null,
        };

        if (! $target || ! Route::has($target[0])) {
            return $next($request);
        }

        return redirect()->route($target[0], $target[1]);
    }
}
