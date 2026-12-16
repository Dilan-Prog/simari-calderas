<?php

namespace App\Http\Controllers\Backend\Crm;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Services\LeadDuplicateService;
use App\Services\LeadMergeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * «Unificar» dos leads duplicados de la misma bandeja: confirmación (qué lead se queda y qué se mueve) y la
 * unificación. Las redirecciones de la Ficha del lead del Embudo conservan embed=1 (KeepEmbedMode).
 */
class LeadMergeController extends Controller
{
    public function __construct(private LeadMergeService $merger)
    {
    }

    public function confirm(Request $request, Lead $lead, Lead $other)
    {
        if ($error = $this->merger->cannotMerge($lead, $other)) {
            return $this->back($request, $lead)->with('error', $error);
        }

        $lead->loadMissing(['customer', 'assignee']);
        $other->loadMissing(['customer', 'assignee']);
        $keep = $this->merger->defaultKeep($lead, $other);

        return view('admin.leads-inbox.merge', [
            'lead'      => $lead,
            'other'     => $other,
            'candidates' => [$lead, $other],
            'keepId'    => (int) old('keep_id', $keep->id),
            'summaries' => [
                $lead->id  => $this->merger->summary($lead),
                $other->id => $this->merger->summary($other),
            ],
            'reasons'   => LeadDuplicateService::reasons($lead, $other),
        ]);
    }

    public function store(Request $request, Lead $lead, Lead $other): RedirectResponse
    {
        $data = $request->validate(['keep_id' => 'required|integer|in:' . $lead->id . ',' . $other->id]);

        [$keep, $drop] = (int) $data['keep_id'] === (int) $lead->id ? [$lead, $other] : [$other, $lead];

        try {
            $kept = $this->merger->merge($keep, $drop, $request->user());
        } catch (RuntimeException $e) {
            return $this->back($request, $lead)->with('error', $e->getMessage());
        }

        return $this->back($request, $kept)
            ->with('success', 'Se unificó el lead #' . $drop->id . ' en el lead #' . $kept->id . '.');
    }

    /** De vuelta a la bandeja, en el lead indicado (y en el Embudo, si de ahí venía). */
    private function back(Request $request, Lead $lead): RedirectResponse
    {
        $params = ['lead' => $lead->id, 'inbox' => Lead::inboxOf($lead->source)];
        if ($request->input('from') === 'embudo') {
            $params['from'] = 'embudo';
        }

        return redirect()->route('admin.leads-inbox.index', $params);
    }
}
