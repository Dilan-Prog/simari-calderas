<?php

namespace App\Services\Funnel;

use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Task;
use App\Models\WhatsappConversation;
use App\Support\LeadStages;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Datos del tablero del Embudo de Venta: el embudo elegido, sus etapas, las conversaciones de WhatsApp
 * abiertas por etapa, los leads sin conversación por etapa, el lead ligado a cada conversación y las tareas
 * abiertas de cada lead. Es exactamente lo que armaba WhatsappFunnelController::index (de ahí se extrajo,
 * 13 dic 2026) para que el Embudo clásico y la vista SAP (/admin/embudo-v2) lean lo mismo sin duplicar
 * la consulta.
 *
 * Acepta ?pipeline_id= (solo embudos channel='whatsapp') y los filtros de servidor search, agent_id, unread y stale.
 */
class FunnelBoard
{
    /**
     * @return array{pipelines: Collection, pipeline: ?Pipeline, stages: Collection, conversationsByStage: Collection,
     *               leadsByStage: Collection, linkedLeads: Collection, tasksByLead: Collection}
     */
    public function load(Request $request): array
    {
        $pipelines = Pipeline::query()->whatsapp()->orderBy('name')->get();

        if ($request->filled('pipeline_id')) {
            $pipeline = $pipelines->firstWhere('id', (int) $request->pipeline_id);
        } else {
            $pipeline = $pipelines->firstWhere('is_default', true) ?? $pipelines->first();
        }

        $stages = collect();
        $conversationsByStage = collect();
        $leadsByStage = collect();
        $linkedLeads = collect();
        $tasksByLead = collect();

        if ($pipeline) {
            $stages = PipelineStage::where('pipeline_id', $pipeline->id)
                ->orderBy('order')
                ->get();

            // Se eager-carga messages() completo (ordenado ascendente, igual
            // que el modal) en vez de limitarlo por conversación — Eloquent
            // no soporta un limit() por-padre confiable en un eager load de
            // hasMany en este contexto; el volumen esperado por
            // conversación es bajo. La vista solo usa el último
            // (->messages->last()) para el preview de la tarjeta.
            $query = WhatsappConversation::with(['customer', 'assignedUser', 'deal', 'messages' => function ($q) {
                    $q->orderBy('sent_at');
                }])
                ->where('pipeline_id', $pipeline->id)
                ->open();

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('contact_phone', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($cq) use ($search) {
                            $cq->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('company', 'like', "%{$search}%");
                        });
                });
            }

            if ($request->filled('agent_id')) {
                $query->where('assigned_user_id', $request->agent_id);
            }

            if ($request->boolean('unread')) {
                $query->where('unread_count', '>', 0);
            }

            if ($request->boolean('stale')) {
                $query->stale();
            }

            // Chat que solo tiene leads unificados en otro (el conservado se quedó con su propio chat): fuera del tablero.
            if (Lead::supportsMerge()) {
                $leadOf = fn ($q) => $q->selectRaw('1')->from('leads')->whereColumn('leads.whatsapp_conversation_id', 'whatsapp_conversations.id');
                $query->where(fn ($q) => $q
                    ->whereNotExists(fn ($s) => $leadOf($s)->whereNotNull('leads.merged_into_id'))
                    ->orWhereExists(fn ($s) => $leadOf($s)->whereNull('leads.merged_into_id')));
            }

            $conversations = $query->orderByDesc('last_message_at')->get();
            $conversationsByStage = $conversations->groupBy('pipeline_stage_id');

            // Lead de cada conversación: de ahí sale el responsable cuando la conversación no
            // tiene agente propio (el responsable se asigna desde la bandeja de leads).
            $linkedLeads = Lead::with(['assignee', 'deal', 'deals.stage'])
                ->whereIn('whatsapp_conversation_id', $conversations->pluck('id'))
                ->notMerged()
                ->get()
                ->keyBy('whatsapp_conversation_id');

            $leadsByStage = $this->leadsWithoutConversation($request, $pipeline, $stages);

            // Tareas abiertas de cada lead (la mas proxima sale en la tarjeta como "Hoy · Enviar ficha...").
            $leadIds = $linkedLeads->pluck('id')->merge($leadsByStage->flatten(1)->pluck('id'))->unique()->values();
            $tasksByLead = $leadIds->isEmpty() ? collect() : Task::open()
                ->where('taskable_type', Lead::class)
                ->whereIn('taskable_id', $leadIds)
                ->orderByRaw('due_at is null')
                ->orderBy('due_at')
                ->get()
                ->groupBy('taskable_id');
        }

        return compact('pipelines', 'pipeline', 'stages', 'conversationsByStage', 'leadsByStage', 'linkedLeads', 'tasksByLead');
    }

    /**
     * Leads que no tienen conversación de WhatsApp (correo, formulario, llamada, manual), agrupados por
     * etapa, para que el Embudo muestre también esos contactos. Los que ya tienen conversación salen como
     * tarjeta de esa conversación. Con los filtros "Sin leer" / "Sin responder" no aplican (son de chat).
     *
     * @return Collection<int, Collection<int, Lead>>
     */
    private function leadsWithoutConversation(Request $request, Pipeline $pipeline, $stages): Collection
    {
        if ($request->boolean('unread') || $request->boolean('stale')) {
            return collect();
        }

        $isDefault = (int) optional(LeadStages::defaultPipeline())->id === (int) $pipeline->id;
        $stageIds = $stages->pluck('id')->all();

        $query = Lead::with(['assignee', 'customer', 'deal', 'deals.stage'])
            ->notMerged()
            ->whereNull('whatsapp_conversation_id')
            ->where(function ($q) use ($stageIds, $isDefault) {
                $q->whereIn('pipeline_stage_id', $stageIds);
                if ($isDefault) {
                    $q->orWhereNull('pipeline_stage_id');
                }
            });

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('contact_name', 'like', "%{$s}%")
                    ->orWhere('contact_phone', 'like', "%{$s}%")
                    ->orWhere('contact_email', 'like', "%{$s}%");
            });
        }
        if ($request->filled('agent_id')) {
            $query->where('assigned_to', $request->agent_id);
        }

        $leads = $query->orderByDesc('last_activity_at')->orderByDesc('id')->limit(300)->get();

        // Último correo recibido de cada lead, para la vista previa de la tarjeta.
        $previews = LeadInboundEmail::whereIn('lead_id', $leads->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->unique('lead_id')
            ->keyBy('lead_id');

        foreach ($leads as $lead) {
            $mail = $previews->get($lead->id);
            $lead->funnel_preview = $mail ? trim(($mail->subject ?: '') . ' ' . ($mail->excerpt ?: '')) : trim((string) $lead->notes);
            $lead->funnel_stage_id = LeadStages::current($lead, $stages)?->id;
        }

        return $leads->groupBy('funnel_stage_id');
    }
}
