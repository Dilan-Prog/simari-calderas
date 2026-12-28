<?php

namespace App\Http\Controllers\Backend\Crm;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Quote;
use App\Services\QuoteFollowUpService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * «Dar seguimiento» a una cotización: la deja en la Bandeja de leads (lead + negocio + tarea)
 * y abre la ficha del lead. Desde Cotizaciones (lista/detalle) y desde la ficha del lead.
 */
class QuoteFollowUpController extends Controller
{
    public function store(Request $request, Quote $quote, QuoteFollowUpService $service)
    {
        try {
            $result = $service->followUp($quote, $request->user());
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'No se pudo dar seguimiento a la cotización.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $lead = $result['lead'];
        $url = route('admin.leads-inbox.index', ['lead' => $lead->id, 'inbox' => Lead::inboxOf($lead->source)]);
        $msg = $result['created']
            ? 'Cotización ' . $quote->quote_number . ' en seguimiento'
                . ($result['deal'] ? ' (negocio ' . $result['deal']->folio . ')' : ' (agrega al lead como cliente para crear el negocio)')
                . '. Tarea creada para dentro de ' . QuoteFollowUpService::FOLLOW_UP_DAYS . ' días.'
            : ($result['task']
                ? 'Seguimiento de la cotización ' . $quote->quote_number . ' al día. Próximo recordatorio: ' . $result['task']->due_at->format('d/m/Y') . '.'
                : 'La cotización ' . $quote->quote_number . ' ya tenía seguimiento.');

        if ($request->expectsJson()) {
            return response()->json(['message' => $msg, 'lead_url' => $url, 'created' => $result['created']]);
        }

        return redirect($url)->with('success', $msg);
    }
}
