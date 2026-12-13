<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\LeadOutboundEmail;
use App\Services\LeadService;
use App\Services\QuoteFollowUpService;
use App\Support\LeadsV2\LeadRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Bandeja de leads v2 — «Eliminar» (M.eliminar.modo = 'desactivar'). Hoy un lead no se borra: Eliminar CIERRA la
 * conversación (LeadService::closeInbox, igual que «Cerrar conversación» de la bandeja clásica) y Deshacer la reabre
 * (LeadService::reopenInbox). Nada se borra: negocio, cotizaciones, notas, llamadas, tareas y bitácora se conservan.
 *
 *  GET  /eliminar/revisar?ids[]=…&inbox=correo|entrada → {supported, alt, items:[{id,label,status,meta,closed,deps:[{t,effect,url}]}]}
 *  POST /eliminar          {ids[]}  → {ok, closed:[ids], already:[ids], message}
 *  POST /eliminar/deshacer {ids[]}  → {ok, reopened:[ids], message}
 */
class DeleteController extends Controller
{
    public const ALT = 'Cerrar conversación: sale de la bandeja y vuelve sola cuando el cliente escribe';
    public const ALT_MAIL = 'Cerrar conversación: sale del Inbox de correo y vuelve sola cuando el cliente responde';

    public function __construct(private LeadService $leads)
    {
    }

    public function check(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $mail = (string) $request->query('inbox', '') === Lead::INBOX_CORREO;
        $leads = Lead::with(['deal:id,folio', 'tags:id'])->withCount(['noteEntries', 'calls', 'tasks'])->whereIn('id', $ids)->get();
        $quotes = app(QuoteFollowUpService::class);

        $items = $leads->map(function (Lead $l) use ($mail, $quotes) {
            $nQuotes = $quotes->quotesForLead($l, 200)->count();
            $deps = [[
                't' => $mail ? 'Hoy un lead no se borra: se cierra la conversación' : 'Hoy un lead no se borra: se cierra la conversación (propuesta: borrar solo leads sin negocio ni cotizaciones)',
                'effect' => 'No impide; se conserva como está.',
            ]];
            if ($mail) {
                $nIn = LeadInboundEmail::where('lead_id', $l->id)->count();
                $nOut = class_exists(LeadOutboundEmail::class) ? LeadOutboundEmail::where('lead_id', $l->id)->count() : 0;
                $deps[] = ['t' => ($nIn + $nOut) . ' ' . ($nIn + $nOut === 1 ? 'correo recibido o enviado' : 'correos recibidos y enviados') . ' con sus adjuntos: se conservan en la bitácora', 'effect' => 'No impide; se conserva como está.'];
            } else {
                $parts = [];
                if ($l->deal) {
                    $parts[] = 'Negocio ' . $l->deal->folio;
                }
                if ($nQuotes) {
                    $parts[] = $nQuotes . ' ' . ($nQuotes === 1 ? 'cotización' : 'cotizaciones');
                }
                $deps[] = [
                    't' => $parts ? implode(' y ', $parts) . ': se conservan' : 'Sin negocio ni cotizaciones',
                    'effect' => 'No impide; se conserva como está.',
                    'url' => $l->deal && Route::has('admin.deals.show') ? route('admin.deals.show', $l->deal->id) : null,
                ];
            }
            $nNotes = (int) $l->note_entries_count;
            $deps[] = [
                't' => $nNotes . ' ' . ($nNotes === 1 ? 'nota' : 'notas') . ', ' . (int) $l->calls_count . ' ' . ((int) $l->calls_count === 1 ? 'llamada' : 'llamadas') . ', '
                    . (int) $l->tasks_count . ' ' . ((int) $l->tasks_count === 1 ? 'tarea' : 'tareas') . ($mail ? ' y etiquetas' : ' y bitácora') . ': se conservan',
                'effect' => 'No impide; se conserva como está.',
            ];
            $deps[] = [
                't' => $mail ? 'Se reabre con «Reabrir» o cuando llega un correo nuevo del mismo remitente' : 'Se reabre con «Reabrir» o cuando el cliente vuelve a escribir',
                'effect' => 'No impide; se conserva como está.',
            ];
            $closed = $l->isInboxClosed();
            $tone = LeadRow::STATUS_TONES[$l->status] ?? 'neu';

            return [
                'id' => $l->id,
                'label' => $l->display_name,
                'status' => $closed ? ['Cerrada', 'neu'] : [Lead::STATUSES[$l->status] ?? (string) $l->status, $tone],
                'meta' => implode(' · ', array_values(array_filter([(string) $l->contact_company, Lead::SOURCES[$l->source] ?? '', Lead::STATUSES[$l->status] ?? ''], fn ($x) => $x !== '')))
                    ?: '—',
                'closed' => $closed,
                'deps' => array_map(fn ($d) => $d + ['url' => null], $deps),
                'counts' => ['deal' => $l->deal?->folio, 'quotes' => $nQuotes, 'notes' => $nNotes, 'calls' => (int) $l->calls_count, 'tasks' => (int) $l->tasks_count],
            ];
        })->values();

        return response()->json([
            'supported' => Lead::supportsInboxClose(),
            'alt' => $mail ? self::ALT_MAIL : self::ALT,
            'items' => $items,
        ]);
    }

    public function apply(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        if (! Lead::supportsInboxClose()) {
            return response()->json(['message' => 'Cerrar conversación aún no está disponible: falta actualizar la base de datos.'], 422);
        }
        $closed = [];
        $already = [];
        foreach (Lead::whereIn('id', $ids)->get() as $l) {
            if ($l->inbox_closed_at !== null) {
                $already[] = $l->id;
                continue;
            }
            $this->leads->closeInbox($l, $request->user()?->id);
            $closed[] = $l->id;
        }
        $n = count($closed);

        return response()->json([
            'ok' => true, 'closed' => $closed, 'already' => $already,
            'message' => $n === 1 && count($ids) === 1
                ? '«' . Lead::find($closed[0])->display_name . '»: conversación cerrada.'
                : $n . ' de ' . count($ids) . ' ' . (count($ids) === 1 ? 'lead' : 'leads') . ': conversación cerrada.',
        ]);
    }

    public function undo(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $reopened = [];
        foreach (Lead::whereIn('id', $ids)->get() as $l) {
            if ($l->isInboxClosed()) {
                $this->leads->reopenInbox($l);
                $reopened[] = $l->id;
            }
        }

        return response()->json([
            'ok' => true, 'reopened' => $reopened,
            'message' => count($reopened) . ' ' . (count($reopened) === 1 ? 'conversación reabierta' : 'conversaciones reabiertas') . ': regresan a la bandeja.',
        ]);
    }

    /** @return list<int> */
    private function ids(Request $request): array
    {
        $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Elige al menos un lead.']);

        return array_values(array_unique(array_map('intval', (array) $request->input('ids'))));
    }
}
