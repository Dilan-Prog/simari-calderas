<?php

namespace App\Http\Controllers\Backend\LeadsV2;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Tag;
use App\Models\User;
use App\Support\LeadsV2\LeadRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bandeja de leads v2 — ayudas de valores F4 (SAP.f4): owners (Responsable), tags (Etiqueta), sources (Origen) y
 * statuses (Estado). GET /f4/{entity} → {columns, rows}. ?q filtra por texto.
 */
class ValueHelpController extends Controller
{
    public function index(Request $request, string $entity): JsonResponse
    {
        $out = match ($entity) {
            'owners' => $this->owners($request),
            'tags' => $this->tags($request),
            'sources' => $this->fixed(Lead::SOURCES, 'Origen', $request),
            'statuses' => $this->fixed(Lead::STATUSES, 'Estado', $request),
            default => null,
        };
        abort_if($out === null, 404);

        return response()->json($out);
    }

    private function fixed(array $map, string $title, Request $request): array
    {
        $box = (string) $request->query('inbox', '');
        $rows = [];
        foreach ($map as $id => $label) {
            // En el Inbox de entrada no se ofrece «Correo» (ese lead caería en el Inbox de correo).
            if ($title === 'Origen' && $box === Lead::INBOX_ENTRADA && $id === 'correo') {
                continue;
            }
            $rows[] = ['id' => (string) $id, 'label' => $label, 'name' => $label];
        }

        return ['columns' => [['key' => 'name', 'label' => $title]], 'rows' => $this->search($rows, $request)];
    }

    private function owners(Request $request): array
    {
        $open = Lead::query()->open()->whereNotNull('assigned_to')->selectRaw('assigned_to, COUNT(*) n')->groupBy('assigned_to')->pluck('n', 'assigned_to');
        $rows = User::where('status', 'active')->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'email'])
            ->map(fn ($u) => [
                'id' => (string) $u->id, 'label' => LeadRow::userShort($u), 'name' => trim($u->first_name . ' ' . $u->last_name),
                'email' => (string) $u->email, 'open' => (int) ($open[$u->id] ?? 0),
            ])->values()->all();
        array_unshift($rows, ['id' => '', 'label' => 'Sin asignar', 'name' => 'Sin asignar', 'email' => '', 'open' => 0]);

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Responsable'],
                ['key' => 'email', 'label' => 'Correo'],
                ['key' => 'open', 'label' => 'Leads abiertos', 'type' => 'number', 'width' => '110px'],
            ],
            'rows' => $this->search($rows, $request),
        ];
    }

    private function tags(Request $request): array
    {
        $rows = Tag::query()->withCount('leads')->orderBy('name')->limit(500)->get()
            ->map(fn ($t) => ['id' => (string) $t->id, 'label' => $t->name, 'name' => $t->name, 'leads' => (int) $t->leads_count])->values()->all();

        return [
            'columns' => [['key' => 'name', 'label' => 'Etiqueta'], ['key' => 'leads', 'label' => 'Leads', 'type' => 'number', 'width' => '80px']],
            'rows' => $this->search($rows, $request),
        ];
    }

    private function search(array $rows, Request $request): array
    {
        $q = LeadRow::norm((string) $request->query('q', ''));
        if ($q === '') {
            return $rows;
        }

        return array_values(array_filter($rows, fn ($r) => str_contains(LeadRow::norm($r['name'] . ' ' . ($r['email'] ?? '')), $q)));
    }
}
