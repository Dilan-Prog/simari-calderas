<?php

namespace App\Http\Middleware;

use App\Support\SapQuotesUi;
use Closure;
use Illuminate\Http\Request;

/**
 * Con el setting `ui.sap_quotes_default` encendido, el listado, crear, ver y editar clásicos de Cotizaciones
 * llevan a la vista nueva. La clásica sigue existiendo: con ?clasica=1 se queda en ella el resto de la sesión
 * (hasta volver a abrir la vista nueva). Las llamadas JSON, el modo incrustado (embed=1) y la app móvil no pasan por aquí.
 */
class PreferSapQuotes
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->boolean('embed')) {
            return $next($request);
        }

        if ($request->boolean('clasica')) {
            $request->session()->put(EnsureSapQuotesUi::SESSION_KEY, true);

            return $next($request);
        }

        if ($request->session()->get(EnsureSapQuotesUi::SESSION_KEY) || ! SapQuotesUi::defaultOn() || ! SapQuotesUi::enabled()) {
            return $next($request);
        }

        $quote = $request->route('quote');
        $quoteId = is_object($quote) ? $quote->getKey() : $quote;

        $target = match ($request->route()?->getName()) {
            'admin.quotes.index'  => route('admin.quotes-v2.index', $request->query()),
            'admin.quotes.create' => route('admin.quotes-v2.create', $request->only(['customer_id', 'deal_id', 'from_lead', 'from_email', 'delivery_date', 'valid_until', 'validity_days'])),
            'admin.quotes.show'   => route('admin.quotes-v2.show', $quoteId),
            'admin.quotes.edit'   => route('admin.quotes-v2.edit', $quoteId),
            default               => null,
        };

        return $target ? redirect()->to($target) : $next($request);
    }
}
