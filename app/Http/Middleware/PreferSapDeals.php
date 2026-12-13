<?php

namespace App\Http\Middleware;

use App\Support\SapDealsUi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Con el setting `ui.sap_deals_default` encendido, el listado, la ficha, crear/editar de Negocios y la
 * página de Pipelines clásicos llevan a la vista nueva. La clásica sigue existiendo: con ?clasica=1 se
 * queda en ella el resto de la sesión. Las llamadas JSON (drawer clásico, app móvil) no pasan por aquí.
 */
class PreferSapDeals
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(EnsureSapDealsUi::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(EnsureSapDealsUi::SESSION_KEY) || ! SapDealsUi::defaultOn()) {
            return $next($request);
        }

        $name = $request->route()?->getName();
        $isPipelines = $name === 'admin.pipelines.index';
        if ($isPipelines ? ! SapDealsUi::pipelinesEnabled() : ! SapDealsUi::enabled()) {
            return $next($request);
        }

        $deal = $request->route('deal');
        $dealId = is_object($deal) ? $deal->getKey() : $deal;

        $target = match ($name) {
            'admin.deals.index', 'admin.deals.table' => ['admin.deals-v2.index', $request->query()],
            'admin.deals.create' => ['admin.deals-v2.create', $request->query()],
            'admin.deals.show'   => ['admin.deals-v2.show', ['deal' => $dealId]],
            'admin.deals.edit'   => ['admin.deals-v2.edit', ['deal' => $dealId]],
            'admin.pipelines.index' => ['admin.pipelines-v2.index', $request->query()],
            default => null,
        };

        if (! $target || ! Route::has($target[0])) {
            return $next($request);
        }

        return redirect()->route($target[0], $target[1]);
    }
}
