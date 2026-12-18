<?php

namespace App\Http\Controllers\Backend\PipelinesV2;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\WhatsappConversation;
use App\Services\Deals\PipelineDependencies;
use App\Services\PipelineService;
use App\Support\DealsV2\DealRow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pipelines v2 — Ficha Ver / Crear / Editar (VentasCRM-pipeline.dc.html, pantallas ficha, crear y editar).
 * Pestañas: Datos generales, Etapas, Vista previa del embudo, Validaciones, Negocios e Historial.
 * Guardar pasa por PipelineService (createPipeline / updatePipeline con stages → syncStages). Las etapas
 * quitadas con negocios piden destino del mismo pipeline (PipelineService::deleteStage, con historial).
 * El tipo (Negocios / Chats) no cambia después de crear, igual que la pantalla clásica.
 */
class FichaController extends Controller
{
    public const TABS = [
        'general' => ['Datos generales', 'info'],
        'etapas' => ['Etapas', 'flow'],
        'embudo' => ['Vista previa del embudo', 'filter'],
        'validaciones' => ['Validaciones', 'warn'],
        'negocios' => ['Negocios', 'box'],
        'historial' => ['Historial', 'history'],
    ];

    public function __construct(private PipelineService $service)
    {
    }

    public function create(Request $request)
    {
        $pipeline = new Pipeline(['name' => '', 'channel' => Pipeline::CHANNEL_DEALS, 'is_default' => false, 'is_active' => true]);
        $stages = [];
        $note = null;
        $tplKey = (string) $request->query('plantilla', '');
        if ($tplKey !== '' && isset(PipelineCatalog::TEMPLATES[$tplKey])) {
            $tpl = PipelineCatalog::TEMPLATES[$tplKey];
            $pipeline->name = PipelineCatalog::nameTaken($tpl['name']) ? '' : $tpl['name'];
            $pipeline->channel = $tpl['channel'];
            $stages = PipelineCatalog::templateStages($tplKey);
            $note = 'Desde la plantilla «' . $tpl['name'] . '»: revisa las etapas y guarda.';
        } elseif ($request->filled('copiar') && ($src = Pipeline::with('stages')->find((int) $request->query('copiar')))) {
            $pipeline->name = $src->name . ' (copia)';
            $pipeline->channel = $src->channel;
            $pipeline->is_active = $src->is_active;
            $stages = $this->stageRows($src, null, false);
            $note = 'Copia de «' . $src->name . '»: no es predeterminado; las etapas se copian sin negocios.';
        } else {
            $stages = [['id' => null, 'name' => 'Nuevo', 'probability' => 10, 'kind' => 'open', 'wip_limit' => null, 'required_fields' => [], 'deals' => 0]];
        }

        return $this->page($pipeline, 'crear', $stages, $note, $request);
    }

    public function show(Request $request, Pipeline $pipeline)
    {
        return $this->page($pipeline, 'ver', null, null, $request);
    }

    public function edit(Request $request, Pipeline $pipeline)
    {
        $stages = null;
        $note = null;
        $tplKey = (string) $request->query('plantilla', '');
        if ($tplKey !== '' && isset(PipelineCatalog::TEMPLATES[$tplKey])) {
            // «Aplicar plantilla»: las etapas con el mismo nombre conservan su id (y sus negocios); las demás se
            // quitan al guardar (si tienen negocios se pide la etapa destino).
            $tpl = PipelineCatalog::TEMPLATES[$tplKey];
            $current = collect($this->stageRows($pipeline->load('stages')));
            $stages = array_map(function ($s) use ($current) {
                $hit = $current->first(fn ($c) => PipelineCatalog::norm($c['name']) === PipelineCatalog::norm($s['name']));

                return $hit ? array_merge($hit, ['probability' => $s['probability'], 'kind' => $s['kind']]) : $s;
            }, PipelineCatalog::templateStages($tplKey));
            $note = 'Plantilla «' . $tpl['name'] . '» aplicada: revisa las etapas y guarda (las etapas quitadas con negocios piden destino).';
        }

        return $this->page($pipeline, 'editar', $stages, $note, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = PipelineForm::validate($request);
        $pipeline = $this->service->createPipeline([
            'name' => $data['name'],
            'channel' => $data['channel'] ?? Pipeline::CHANNEL_DEALS,
            'is_default' => $data['is_default'] ?? false,
            'is_active' => $data['is_active'] ?? true,
            'stages' => $data['stages'] ?? [],
        ]);

        return response()->json([
            'ok' => true, 'id' => $pipeline->id, 'name' => $pipeline->name,
            'url' => PipelineCatalog::showUrl($pipeline->id),
            'edit_url' => PipelineCatalog::showUrl($pipeline->id) . '/editar',
            'message' => 'Se creó el pipeline «' . $pipeline->name . '»',
        ]);
    }

    public function update(Request $request, Pipeline $pipeline): JsonResponse
    {
        $data = PipelineForm::validate($request, $pipeline);
        $pipeline->load('stages');
        $current = $pipeline->stages->keyBy('id');
        $stages = $data['stages'];

        // Etapas del arreglo que dicen ser de este pipeline.
        if ($stages !== null) {
            foreach ($stages as $i => $s) {
                if (! empty($s['id']) && ! $current->has($s['id'])) {
                    throw ValidationException::withMessages(["stages.$i.id" => 'La etapa ya no existe en este pipeline: recarga la ficha.']);
                }
            }
            $keptIds = array_values(array_filter(array_map(fn ($s) => $s['id'] ?? null, $stages)));
        } else {
            $keptIds = $current->keys()->all();
        }

        // Quitadas: las que mandó el editor y las que ya no vienen en stages.
        $removed = collect($data['removed'])->keyBy(fn ($r) => (int) $r['id']);
        if ($stages !== null) {
            foreach ($current->keys() as $id) {
                if (! in_array($id, $keptIds, true) && ! $removed->has($id)) {
                    $removed->put($id, ['id' => $id, 'target_id' => null]);
                }
            }
        }
        $errors = [];
        $plan = [];
        foreach ($removed->values() as $i => $r) {
            $stage = $current->get((int) $r['id']);
            if (! $stage || in_array($stage->id, $keptIds, true)) {
                continue;
            }
            $n = Deal::withTrashed()->where('pipeline_stage_id', $stage->id)->count() + WhatsappConversation::where('pipeline_stage_id', $stage->id)->count();
            $target = isset($r['target_id']) && $r['target_id'] ? (int) $r['target_id'] : null;
            if ($n > 0 && ! $target) {
                $errors["removed.$i.target_id"] = 'La etapa «' . $stage->name . '» tiene ' . $n . ' ' . ($n === 1 ? 'negocio' : 'negocios') . ': elige a qué etapa moverlos antes de quitarla.';
                continue;
            }
            if ($n > 0 && (! $current->has($target) || ! in_array($target, $keptIds, true) || $target === $stage->id)) {
                $errors["removed.$i.target_id"] = 'La etapa destino de «' . $stage->name . '» debe ser otra etapa que se queda en este pipeline.';
                continue;
            }
            $plan[] = [$stage, $n > 0 ? $target : null];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        try {
            DB::transaction(function () use ($pipeline, $plan, $data, $stages) {
                foreach ($plan as [$stage, $target]) {
                    if ($target) {
                        WhatsappConversation::where('pipeline_stage_id', $stage->id)->update(['pipeline_stage_id' => $target]);
                    }
                    $this->service->deleteStage($stage, $target);
                }
                $payload = ['name' => $data['name']];
                if ($data['is_default'] !== null) {
                    $payload['is_default'] = $data['is_default'];
                }
                if ($data['is_active'] !== null) {
                    $payload['is_active'] = $data['is_active'];
                }
                if ($stages !== null) {
                    $payload['stages'] = $stages;
                }
                $this->service->updatePipeline($pipeline->fresh(), $payload);
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['stages' => [$e->getMessage()]]], 422);
        }
        $pipeline->refresh();

        return response()->json([
            'ok' => true, 'id' => $pipeline->id, 'name' => $pipeline->name,
            'url' => PipelineCatalog::showUrl($pipeline->id),
            'updated_at' => $pipeline->updated_at?->toIso8601String(),
            'message' => 'Se guardó el pipeline «' . $pipeline->name . '»',
        ]);
    }

    public function history(Pipeline $pipeline): JsonResponse
    {
        return response()->json(['items' => PipelineHistory::items($pipeline)]);
    }

    // ── Página ────────────────────────────────────────────────────────────────

    private function page(Pipeline $pipeline, string $mode, ?array $stages, ?string $note, Request $request)
    {
        $exists = $pipeline->exists;
        if ($exists) {
            $pipeline->load('stages');
        }
        $stats = $exists ? PipelineCatalog::stats(collect([$pipeline]))[$pipeline->id] : ['stages' => 0, 'deals' => 0, 'weighted' => 0.0, 'stage' => []];
        $current = $exists ? $this->stageRows($pipeline, $stats) : [];
        $stages = $stages ?? $current;

        $activeTab = (string) $request->query('tab', 'general');
        if (! isset(self::TABS[$activeTab])) {
            $activeTab = 'general';
        }
        $user = auth()->user();

        return view('admin.pipelines-v2.ficha.show', [
            'pipeline' => $pipeline,
            'mode' => $mode,
            'tabs' => self::TABS,
            'activeTab' => $activeTab,
            'stages' => $stages,
            'currentStages' => $current,
            'stats' => $stats,
            'note' => $note,
            // En Crear el diseño también muestra Negocios (tabla vacía) e Historial (sin cambios).
            'deals' => $exists ? $this->dealsTable($pipeline) : $this->emptyDealsTable(),
            'impact' => $exists ? [
                'deals' => (int) Deal::withTrashed()->whereIn('pipeline_stage_id', $pipeline->stages->pluck('id'))->count()
                    + ($pipeline->channel === Pipeline::CHANNEL_WHATSAPP ? WhatsappConversation::whereIn('pipeline_stage_id', $pipeline->stages->pluck('id'))->count() : 0),
                'automations' => app(PipelineDependencies::class)->automations($pipeline->stages->pluck('id')->map(fn ($i) => (int) $i)->all()),
            ] : ['deals' => 0, 'automations' => 0],
            'historyItems' => $exists ? PipelineHistory::items($pipeline) : [],
            'canEdit' => $user && $user->hasPermission('pipeline', 'edit'),
            'canCreate' => $user && $user->hasPermission('pipeline', 'create'),
            'canDelete' => $user && $user->hasPermission('pipeline', 'delete'),
            'templates' => collect(PipelineCatalog::TEMPLATES)->map(fn ($t, $k) => ['key' => $k, 'name' => $t['name'], 'channel' => $t['channel']])->values()->all(),
        ]);
    }

    /** Etapas en la forma del editor: id, name, probability, kind, wip_limit, required_fields, deals. */
    private function stageRows(Pipeline $pipeline, ?array $stats = null, bool $keepIds = true): array
    {
        $stats = $stats ?? PipelineCatalog::stats(collect([$pipeline]))[$pipeline->id];
        $trashed = Deal::onlyTrashed()->whereIn('pipeline_stage_id', $pipeline->stages->pluck('id'))
            ->selectRaw('pipeline_stage_id, COUNT(*) c')->groupBy('pipeline_stage_id')->pluck('c', 'pipeline_stage_id');

        return $pipeline->stages->map(fn (PipelineStage $s) => [
            'id' => $keepIds ? $s->id : null,
            'name' => $s->name,
            'probability' => (int) $s->probability,
            'kind' => PipelineCatalog::kindOf($s),
            'wip_limit' => $s->wip_limit !== null ? (int) $s->wip_limit : null,
            'required_fields' => array_values((array) ($s->required_fields ?? [])),
            'deals' => $keepIds ? (int) ($stats['stage'][$s->id]['count'] ?? 0) : 0,
            'trashed' => $keepIds ? (int) ($trashed[$s->id] ?? 0) : 0,
            'weighted' => $keepIds ? (float) ($stats['stage'][$s->id]['weighted'] ?? 0) : 0.0,
        ])->values()->all();
    }

    /** Pestaña Negocios de un pipeline nuevo: «Negocios en curso» sin filas. */
    private function emptyDealsTable(): array
    {
        return ['id' => 'negocios', 'title' => 'Negocios en curso', 'meta' => '0 abiertos', 'openLabel' => 'el negocio',
            'columns' => [['label' => 'FOLIO'], ['label' => 'NEGOCIO'], ['label' => 'ETAPA'], ['label' => 'MONTO', 'right' => true, 'type' => 'money']], 'rows' => []];
    }

    /** Pestaña Negocios: «Negocios en curso» (abiertos) en x-sap.mini-table; en un pipeline de Chats, sus conversaciones. */
    private function dealsTable(Pipeline $pipeline): array
    {
        if ($pipeline->channel === Pipeline::CHANNEL_WHATSAPP) {
            $rows = WhatsappConversation::with('stage')->whereIn('pipeline_stage_id', $pipeline->stages->pluck('id'))
                ->orderByDesc('last_message_at')->limit(200)->get()
                ->map(fn ($c) => ['cells' => [
                    ['v' => (string) ($c->contact_phone ?? ''), 'mono' => true],
                    ['v' => (string) ($c->stage?->name ?? ''), 'chip' => 'brand'],
                    $c->last_message_at ? ['v' => PipelineHistory::dateLabel($c->last_message_at), 'sort' => $c->last_message_at->format('Y-m-d H:i:s')] : '—',
                ], 'url' => \Illuminate\Support\Facades\Route::has('admin.whatsapp-funnel.index') ? route('admin.whatsapp-funnel.index') : null])->all();

            return ['id' => 'negocios', 'title' => 'Conversaciones en curso', 'meta' => count($rows) . ' en el Embudo de Venta', 'openLabel' => 'la conversación',
                'columns' => [['label' => 'CONTACTO'], ['label' => 'ETAPA'], ['label' => 'ÚLTIMO MENSAJE']], 'rows' => $rows];
        }

        $deals = DealRow::query()->where('pipeline_id', $pipeline->id)->where('status', 'open')
            ->orderByDesc('amount')->limit(500)->get();
        $rows = $deals->map(function (Deal $d) {
            $r = DealRow::make($d);

            return ['cells' => [
                ['v' => (string) $r['folio'], 'mono' => true],
                ['v' => (string) $r['name'], 'bold' => true],
                ['v' => (string) $r['stage'], 'chip' => 'brand'],
                ['v' => '$' . number_format((float) $r['amount'], 2), 'n' => (float) $r['amount']],
            ], 'url' => $r['urls']['show']];
        })->all();

        return ['id' => 'negocios', 'title' => 'Negocios en curso', 'meta' => count($rows) . ' abiertos', 'openLabel' => 'el negocio',
            'columns' => [['label' => 'FOLIO'], ['label' => 'NEGOCIO'], ['label' => 'ETAPA'], ['label' => 'MONTO', 'right' => true, 'type' => 'money']], 'rows' => $rows];
    }
}
