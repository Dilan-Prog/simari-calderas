<?php

namespace App\Support\EmailTemplates;

use App\Models\EmailCampaign;
use App\Models\EmailSequenceStep;
use App\Models\EmailTemplate;
use App\Models\WorkflowStep;
use App\Services\StoreOrderMailService;

/** Plantillas de correo — qué envíos salen con cada plantilla. Los automáticos impiden desactivarla o eliminarla. */
class Usage
{
    private ?array $all = null;

    public function __construct(private StoreOrderMailService $orders)
    {
    }

    /** @return array<int,array{module:string,send:string,to:string,how:string,url:?string,auto:bool}> */
    public function of(EmailTemplate $t): array
    {
        return $this->all()[$t->id] ?? [];
    }

    private function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $out = [];
        $add = function ($id, $module, $send, $to, $how, $url, $auto = true) use (&$out) {
            if ($id) {
                $out[(int) $id][] = compact('module', 'send', 'to', 'how', 'url', 'auto');
            }
        };
        $add(EmailTemplate::where('system_key', 'quote_manual_send')->value('id'), 'Cotizaciones', 'Enviar cotización', 'Cliente', 'Se puede cambiar al enviar', route('admin.quotes-v2.index'));
        foreach (StoreOrderMailService::EVENTS as $i => $event) {
            $add($this->orders->customTemplate($event)?->id, 'Correos de pedidos', (string) config("order_emails.events.$event.label"), 'Cliente', 'Automático', route('admin.order-emails-v2.show', $i + 1));
        }
        foreach (WorkflowStep::with('workflow:id,name')->where('action_type', 'send_email')->get() as $s) {
            $add($s->action_config['template_id'] ?? null, 'Automatizaciones', $s->workflow?->name ?? 'Flujo', 'Cliente', 'Automático', null);
        }
        foreach (EmailSequenceStep::with('sequence:id,name')->get() as $s) {
            $add($s->template_id, 'Email Marketing', 'Secuencia ' . ($s->sequence?->name ?? ''), 'Lista', 'Automático', route('admin.email-marketing.index'));
        }
        foreach (EmailCampaign::get(['id', 'name', 'template_id', 'status']) as $c) {
            $add($c->template_id, 'Email Marketing', 'Campaña ' . $c->name, 'Lista', 'Se elige en la campaña', route('admin.email-marketing.index'));
        }

        return $this->all = $out;
    }
}
