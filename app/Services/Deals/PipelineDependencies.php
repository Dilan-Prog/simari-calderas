<?php

namespace App\Services\Deals;

use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\WhatsappConversation;
use App\Models\Workflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * «Dónde se usa» un pipeline antes de borrarlo (diálogo Eliminar de Pipelines v2, VentasCRM-pipeline.dc.html
 * M.eliminar = {modo:'definitivo', alternativa:'Desactivar el pipeline', confirmarCon:'name'}).
 *
 * Bloquea: negocios en sus etapas (incluidos los de la papelera: la FK de deals es RESTRICT) o, en un pipeline
 * de Chats, conversaciones. Se resuelve eligiendo «Mover negocios a» (otro pipeline del mismo tipo con etapas):
 * PipelineService::deletePipeline($p, $targetId) los reasigna con historial.
 * Avisos: es el predeterminado de su tipo; sus N etapas se borran; automatizaciones (workflows) cuyo disparador
 * apunta a sus etapas; leads con una etapa de este embudo (pipeline_stage_id, quedan sin etapa).
 */
class PipelineDependencies
{
    public function for(Pipeline $pipeline): array
    {
        $pipeline->loadMissing('stages');
        $stageIds = $pipeline->stages->pluck('id')->map(fn ($id) => (int) $id)->all();
        $isChat = $pipeline->channel === Pipeline::CHANNEL_WHATSAPP;
        $typeLabel = $isChat ? 'Chats' : 'Negocios';

        $deals = $stageIds ? Deal::withTrashed()->whereIn('pipeline_stage_id', $stageIds)->count() : 0;
        $trashed = $stageIds ? Deal::onlyTrashed()->whereIn('pipeline_stage_id', $stageIds)->count() : 0;
        $conversations = $stageIds ? WhatsappConversation::whereIn('pipeline_stage_id', $stageIds)->count() : 0;
        $automations = $this->automations($stageIds);
        $leads = $stageIds && Schema::hasColumn('leads', 'pipeline_stage_id') ? DB::table('leads')->whereIn('pipeline_stage_id', $stageIds)->count() : 0;
        $nStages = count($stageIds);

        $dealsUrl = Route::has('admin.deals-v2.index') ? route('admin.deals-v2.index', ['pipeline_id' => $pipeline->id]) : route('admin.deals.index', ['pipeline_id' => $pipeline->id]);
        $funnelUrl = Route::has('admin.whatsapp-funnel.index') ? route('admin.whatsapp-funnel.index') : null;
        $showUrl = \App\Http\Controllers\Backend\PipelinesV2\PipelineCatalog::showUrl($pipeline->id);

        $blockers = [];
        if ($deals > 0) {
            $blockers[] = [
                'key' => 'deals',
                'label' => $deals . ' ' . ($deals === 1 ? 'negocio' : 'negocios') . ' en sus etapas'
                    . ($trashed ? ' (' . $trashed . ' en la papelera)' : '')
                    . ': hay que moverlos a otro pipeline de ' . $typeLabel . ' antes de borrar',
                'url' => $dealsUrl,
                'count' => $deals,
            ];
        }
        if ($conversations > 0) {
            $blockers[] = [
                'key' => 'conversations',
                'label' => $conversations . ' ' . ($conversations === 1 ? 'conversación' : 'conversaciones') . ' en sus etapas: hay que moverlas a otro pipeline de Chats antes de borrar',
                'url' => $funnelUrl ?? $showUrl,
                'count' => $conversations,
            ];
        }

        $warnings = [];
        if ($pipeline->is_default) {
            $warnings[] = ['key' => 'default', 'label' => 'Es el pipeline predeterminado de ' . $typeLabel . ': elige otro como predeterminado',
                'effect_text' => 'Al borrarlo, ningún pipeline de ' . $typeLabel . ' queda como predeterminado.', 'url' => route('admin.pipelines-v2.index')];
        }
        if ($nStages > 0) {
            $warnings[] = ['key' => 'stages', 'label' => 'Sus ' . $nStages . ' ' . ($nStages === 1 ? 'etapa se borra' : 'etapas se borran') . ' junto con el pipeline',
                'effect_text' => 'Se borran con el pipeline; el historial de etapas de los negocios movidos se conserva.', 'url' => $showUrl . '?tab=etapas'];
        }
        if ($automations > 0) {
            $warnings[] = ['key' => 'automations', 'label' => $automations . ' ' . ($automations === 1 ? 'automatización usa' : 'automatizaciones usan') . ' sus etapas en el disparador',
                'effect_text' => 'Dejarán de dispararse: revisa sus disparadores.', 'url' => Route::has('admin.workflows.index') ? route('admin.workflows.index') : $showUrl . '?tab=validaciones'];
        }
        if ($leads > 0) {
            $warnings[] = ['key' => 'leads', 'label' => $leads . ' ' . ($leads === 1 ? 'lead tiene' : 'leads tienen') . ' una etapa de este embudo',
                'effect_text' => 'Quedan sin etapa en la Bandeja de leads.', 'url' => Route::has('admin.leads-inbox.index') ? route('admin.leads-inbox.index') : $showUrl];
        }

        $targets = Pipeline::query()->where('channel', $pipeline->channel)->where('id', '!=', $pipeline->id)
            ->whereHas('stages')->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'is_active', 'is_default'])
            ->map(fn ($p) => ['id' => $p->id, 'label' => $p->name, 'active' => (bool) $p->is_active, 'default' => (bool) $p->is_default])->values()->all();

        $meta = [$typeLabel, $nStages . ' ' . ($nStages === 1 ? 'etapa' : 'etapas')];
        if ($pipeline->is_default) {
            $meta[] = 'Predeterminado';
        }

        return [
            'id' => $pipeline->id,
            'label' => $pipeline->name,
            'confirm' => $pipeline->name,
            'channel' => $pipeline->channel,
            'channel_label' => $typeLabel,
            'status' => $pipeline->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu'],
            'is_active' => (bool) $pipeline->is_active,
            'is_default' => (bool) $pipeline->is_default,
            'meta' => implode(' · ', $meta),
            'deals' => $deals,
            'trashed' => $trashed,
            'conversations' => $conversations,
            'stages' => $nStages,
            'automations' => $automations,
            'leads' => $leads,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'can_delete' => ! $blockers,
            'needs_target' => ($deals + $conversations) > 0,
            'targets' => $targets,
        ];
    }

    /** Workflows cuyo enrollment_trigger apunta a alguna de las etapas (to_stage_id / from_stage_id / stage_id). */
    public function automations(array $stageIds): int
    {
        if (! $stageIds || ! Schema::hasTable('workflows')) {
            return 0;
        }

        return Workflow::query()->where('enrollment_trigger', 'like', '%stage_id%')->get(['id', 'enrollment_trigger'])
            ->filter(function ($w) use ($stageIds) {
                $t = is_array($w->enrollment_trigger) ? $w->enrollment_trigger : [];
                foreach (['to_stage_id', 'from_stage_id', 'stage_id', 'pipeline_stage_id'] as $k) {
                    if (isset($t[$k]) && in_array((int) $t[$k], $stageIds, true)) {
                        return true;
                    }
                }

                return false;
            })->count();
    }
}
