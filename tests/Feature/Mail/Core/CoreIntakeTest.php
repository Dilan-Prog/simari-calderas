<?php

namespace Tests\Feature\Mail\Core;

use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Mail\EmailRule;
use App\Models\Task;
use App\Models\User;

class CoreIntakeTest extends CoreTestCase
{
    public function test_modo_sistema_crea_lead_y_tarea_como_n8n(): void
    {
        $owner = User::factory()->create();
        $a = $this->account(['intake_mode' => 'system', 'default_assignee_id' => $owner->id]);

        $m = $this->import($a, $this->folder($a), $this->recent('plain.eml'), 1);

        $lead = Lead::first();
        $this->assertNotNull($lead);
        $this->assertSame('correo', $lead->source);
        $this->assertSame('carlos@sigma-industrial.com', $lead->contact_email);
        $this->assertSame($owner->id, $lead->assigned_to);
        $inbound = LeadInboundEmail::first();
        $this->assertSame('<plain-001@sigma-industrial.com>', $inbound->message_id);
        $this->assertSame('Cotizar caldera de 100 CC', $inbound->subject);
        $this->assertStringContainsString('Querétaro', $inbound->excerpt);
        $this->assertSame(1, Task::where('taskable_id', $lead->id)->count());

        $t = $m->thread->fresh();
        $this->assertSame($lead->id, $t->lead_id);
        $this->assertSame('lead', $t->category);
    }

    public function test_reimportar_no_duplica_lead(): void
    {
        $a = $this->account(['intake_mode' => 'system']);
        $raw = $this->recent('plain.eml');
        $this->import($a, $this->folder($a), $raw, 1);
        $this->import($a, $this->folder($a, 'archive'), $raw, 1);

        $this->assertSame(1, Lead::count());
        $this->assertSame(1, LeadInboundEmail::count());
    }

    public function test_modo_n8n_no_crea_leads(): void
    {
        $a = $this->account(['intake_mode' => 'n8n']);
        $this->import($a, $this->folder($a), $this->recent('plain.eml'), 1);
        $this->assertSame(0, Lead::count());
    }

    public function test_no_crea_lead_para_autorespuestas_rebotes_viejos_internos_ni_reglas(): void
    {
        $a = $this->account(['intake_mode' => 'system']);
        $inbox = $this->folder($a);

        $this->import($a, $inbox, $this->recent('autoreply.eml'), 1);
        $this->import($a, $inbox, $this->recent('bounce.eml'), 2);
        $this->import($a, $inbox, $this->fixture('iso-8859-1.eml'), 3); // fecha antigua (histórico)
        $this->import($a, $this->folder($a, 'spam'), $this->recent('outlook-re.eml'), 4); // no es bandeja de entrada
        User::factory()->create(['email' => 'ventas@proveedora.mx']);
        $this->import($a, $inbox, $this->recent('html-inline-pdf.eml'), 5); // usuario interno
        $noreply = str_replace('carlos@sigma-industrial.com', 'no-reply@sigma-industrial.com', $this->recent('reply.eml'));
        $this->import($a, $inbox, $noreply, 6);

        EmailRule::create(['name' => 'Ignorar', 'conditions' => [['field' => 'from', 'op' => 'contains', 'value' => 'sigma']], 'actions' => [['type' => 'ignore_intake']]]);
        $this->import($a, $inbox, $this->recent('plain.eml'), 7);

        $this->assertSame(0, Lead::count());
    }
}
