<?php

namespace App\Services\Mobile\Forms\Adapters\Ventas;

use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\WhatsappConversation;
use App\Services\LeadService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Embudo de Venta v2: tarjetas = conversaciones de WhatsApp. Solo con internet.
 * Mismas acciones que WhatsappFunnelController::moveStage / reassignAgent. Mover la tarjeta nunca
 * mueve el negocio; el observador de la conversación lleva al lead a la misma etapa
 * (LeadStages::syncLeadFromConversation). Los mensajes de WhatsApp no se exponen.
 *
 * Más estricto que el panel: pide `sales-funnel,edit` (el panel solo pide ver) y la etapa debe
 * ser de un embudo de canal «whatsapp».
 */
class SalesFunnelAdapter extends BaseAdapter
{
    public function values(Model $record): array
    {
        /** @var WhatsappConversation $record */
        return [
            'pipeline_stage_id' => $record->pipeline_stage_id,
            'assigned_user_id'  => $record->assigned_user_id,
        ];
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Las conversaciones no se crean desde la app.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        throw new NotFoundHttpException('Las conversaciones no se editan desde la app.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new NotFoundHttpException('Las conversaciones no se eliminan desde la app.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var WhatsappConversation $record */
        return match ($action) {
            'move_stage'     => $this->moveStage($record, $data),
            'reassign_agent' => $this->reassignAgent($record, $data),
            default          => parent::action($action, $record, $data, $ctx),
        };
    }

    private function moveStage(WhatsappConversation $conversation, array $data): WhatsappConversation
    {
        $validated = Validator::make($data, ['to_stage_id' => 'required|integer|exists:pipeline_stages,id'], [], ['to_stage_id' => 'etapa'])->validate();
        $stage = PipelineStage::with('pipeline')->findOrFail($validated['to_stage_id']);
        if ($stage->pipeline?->channel !== Pipeline::CHANNEL_WHATSAPP) {
            throw ValidationException::withMessages(['to_stage_id' => 'Esa etapa no es del Embudo de Venta.']);
        }

        // save() (no update directo): el observador sincroniza el lead de la conversación.
        $conversation->pipeline_stage_id = $stage->id;
        $conversation->pipeline_id = $stage->pipeline_id;
        $conversation->save();

        return $conversation->fresh();
    }

    private function reassignAgent(WhatsappConversation $conversation, array $data): WhatsappConversation
    {
        $validated = Validator::make($data, ['assigned_user_id' => 'nullable|integer|exists:users,id'], [], ['assigned_user_id' => 'agente'])->validate();
        $userId = $validated['assigned_user_id'] ?? null;

        DB::transaction(function () use ($conversation, $userId) {
            $conversation->update(['assigned_user_id' => $userId]);
            // El responsable es el mismo en la bandeja de leads.
            $leads = app(LeadService::class);
            foreach (Lead::where('whatsapp_conversation_id', $conversation->id)->get() as $lead) {
                $leads->assign($lead, $userId);
            }
        });

        return $conversation->fresh();
    }
}
