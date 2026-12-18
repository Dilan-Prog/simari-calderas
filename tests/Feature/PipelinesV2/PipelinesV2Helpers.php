<?php

namespace Tests\Feature\PipelinesV2;

use App\Models\Pipeline;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\Workflow;
use Tests\Feature\DealsV2\DealsV2Helpers;

/** Utilidades propias de las pruebas de Pipelines v2 (se apoyan en DealsV2Helpers). */
trait PipelinesV2Helpers
{
    use DealsV2Helpers;

    /** Vendedor con el módulo deals-v2 y los permisos de pipeline dados. */
    protected function pipelineUser(array $actions = ['view'], string $role = 'Coordinador'): \App\Models\User
    {
        $perms = [['deals-v2', 'view']];
        foreach ($actions as $a) {
            $perms[] = ['pipeline', $a];
        }

        return $this->userWith($perms, $role);
    }

    /** Payload de etapa del editor: [nombre, probabilidad, open|won|lost, wip, campos]. */
    protected function stage(string $name, int $prob, string $kind = 'open', $wip = null, array $fields = [], ?int $id = null): array
    {
        return array_filter([
            'id' => $id,
            'name' => $name,
            'probability' => $prob,
            'kind' => $kind,
            'wip_limit' => $wip,
            'required_fields' => $fields,
        ], fn ($v) => $v !== null);
    }

    protected function chatPipeline(string $name = 'WhatsApp ventas', array $attrs = []): array
    {
        return $this->makePipeline($name, [['Primer mensaje', 10, null], ['Interesado', 30, null], ['Venta', 100, 'won'], ['Sin respuesta', 0, 'lost']], array_merge(['channel' => 'whatsapp'], $attrs));
    }

    protected function makeConversation(Pipeline $pipeline, $stage): WhatsappConversation
    {
        static $account = null;
        if (! $account || ! WhatsappAccount::find($account->id)) {
            $account = WhatsappAccount::create([
                'name' => 'Cuenta de prueba', 'phone_number' => '+52 55 1234 5678', 'phone_number_id' => (string) random_int(100000, 999999),
                'provider' => 'meta_cloud_api', 'is_active' => true,
                'encrypted_access_token' => WhatsappAccount::encryptAccessToken('fake-token'),
            ]);
        }

        return WhatsappConversation::create([
            'account_id' => $account->id, 'contact_phone' => '52155' . random_int(10000000, 99999999), 'status' => 'open',
            'started_at' => now(), 'unread_count' => 0, 'pipeline_id' => $pipeline->id, 'pipeline_stage_id' => $stage->id,
        ]);
    }

    protected function makeWorkflow(int $toStageId, string $name = 'Avisar al entrar a Negociación'): Workflow
    {
        return Workflow::create([
            'name' => $name, 'type' => 'deal', 'is_active' => true,
            'enrollment_trigger' => ['event' => 'updated', 'field' => 'pipeline_stage_id', 'to_stage_id' => $toStageId],
        ]);
    }
}
