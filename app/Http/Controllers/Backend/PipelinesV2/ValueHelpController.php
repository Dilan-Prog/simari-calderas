<?php

namespace App\Http\Controllers\Backend\PipelinesV2;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pipelines v2 — ayudas de valores F4 (SAP.f4): Tipo de pipeline, Tipo de cierre, Campos obligatorios para
 * entrar, pipelines destino («Mover negocios a»), etapas destino al quitar una etapa y Plantillas.
 * GET /f4/{entity} → {columns, rows}. POST no crea nada (catálogos fijos): 405 de cortesía con mensaje.
 */
class ValueHelpController extends Controller
{
    public function index(Request $request, string $entity): JsonResponse
    {
        $out = match ($entity) {
            'channels' => $this->fixed(PipelineCatalog::CHANNELS, 'Tipo', [
                'deals' => 'Negocios: aparece en Negocios (Kanban, lista y pronóstico)',
                'whatsapp' => 'Chats: aparece en el Embudo de Venta (WhatsApp)',
            ]),
            'kinds' => $this->fixed(array_map(fn ($k) => $k[0], PipelineCatalog::KINDS), 'Tipo de cierre', [
                'open' => 'La etapa sigue abierta', 'won' => 'Entrar aquí marca el negocio como ganado', 'lost' => 'Entrar aquí marca el negocio como perdido',
            ]),
            'fields' => $this->fixed(PipelineCatalog::REQUIRED_FIELDS, 'Campo del negocio'),
            'pipelines' => $this->pipelines($request),
            'stages' => $this->stages($request),
            'templates' => $this->templates($request),
            default => null,
        };
        abort_if($out === null, 404);

        return response()->json($out);
    }

    public function store(string $entity): JsonResponse
    {
        return response()->json(['message' => 'Este catálogo es fijo: no se pueden agregar valores.'], 405);
    }

    private function fixed(array $map, string $title, array $desc = []): array
    {
        $rows = [];
        foreach ($map as $id => $label) {
            $rows[] = ['id' => (string) $id, 'label' => $label, 'name' => $label, 'description' => $desc[$id] ?? ''];
        }
        $cols = [['key' => 'name', 'label' => $title]];
        if ($desc) {
            $cols[] = ['key' => 'description', 'label' => 'Descripción'];
        }

        return ['columns' => $cols, 'rows' => $rows];
    }

    /** Pipelines del mismo tipo con etapas (destinos de «Mover negocios a»). ?channel, ?exclude. */
    private function pipelines(Request $request): array
    {
        $rows = Pipeline::query()->withCount('stages')->whereHas('stages')
            ->when($request->filled('channel'), fn ($q) => $q->where('channel', (string) $request->input('channel')))
            ->when($request->filled('exclude'), fn ($q) => $q->whereNotIn('id', (array) $request->input('exclude')))
            ->orderByDesc('is_active')->orderBy('name')->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'label' => $p->name, 'name' => $p->name,
                'tipo' => PipelineCatalog::channelLabel($p->channel),
                'stages' => $p->stages_count,
                'status' => $p->is_active ? 'Activo' : 'Inactivo',
                'inactive' => ! $p->is_active,
                'description' => $p->is_default ? 'Predeterminado' : '',
            ])->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Pipeline'],
                ['key' => 'tipo', 'label' => 'Tipo', 'width' => '96px'],
                ['key' => 'stages', 'label' => 'Etapas', 'type' => 'number', 'width' => '80px'],
                ['key' => 'status', 'label' => 'Estado', 'width' => '90px'],
            ],
            'rows' => $rows,
        ];
    }

    /** Etapas de un pipeline (?pipeline_id, ?exclude[]) — destino al quitar una etapa con negocios. */
    private function stages(Request $request): array
    {
        $rows = PipelineStage::query()->where('pipeline_id', (int) $request->input('pipeline_id'))
            ->when($request->filled('exclude'), fn ($q) => $q->whereNotIn('id', (array) $request->input('exclude')))
            ->orderBy('order')->get()
            ->map(fn ($s) => [
                'id' => $s->id, 'label' => $s->name, 'name' => $s->name,
                'probability' => $s->probability . ' %',
                'kind' => PipelineCatalog::KINDS[PipelineCatalog::kindOf($s)][0],
            ])->values();

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Etapa'],
                ['key' => 'probability', 'label' => 'Probabilidad', 'width' => '100px'],
                ['key' => 'kind', 'label' => 'Tipo de cierre', 'width' => '110px'],
            ],
            'rows' => $rows,
        ];
    }

    /** Plantillas existentes (pipelines-index.js). ?channel filtra («Aplicar plantilla» a un pipeline). */
    private function templates(Request $request): array
    {
        $rows = [];
        foreach (PipelineCatalog::TEMPLATES as $key => $t) {
            if ($request->filled('channel') && $t['channel'] !== $request->input('channel')) {
                continue;
            }
            $rows[] = [
                'id' => $key, 'label' => $t['name'], 'name' => $t['name'],
                'tipo' => PipelineCatalog::channelLabel($t['channel']),
                'stages' => implode(' › ', array_map(fn ($s) => $s[0], $t['stages'])),
                'description' => $t['desc'],
            ];
        }

        return [
            'columns' => [
                ['key' => 'name', 'label' => 'Plantilla'],
                ['key' => 'tipo', 'label' => 'Tipo', 'width' => '90px'],
                ['key' => 'stages', 'label' => 'Etapas'],
            ],
            'rows' => $rows,
        ];
    }
}
