<?php

namespace Tests\Feature\Mail;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\LeadOutboundEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Crear lead» desde un hilo: aunque el contacto ya sea cliente, crea el lead de correo con el historial. */
class UiCreateLeadFromThreadTest extends TestCase
{
    use RefreshDatabase, MailUiFixtures;

    public function test_crea_lead_de_correo_con_los_mensajes_del_hilo_y_sin_duplicar(): void
    {
        $this->seedMailbox();
        $customer = new Customer();
        $customer->forceFill(['first_name' => 'Sandra', 'last_name' => 'Mota', 'email' => 'ilsa@gmail.com', 'company' => 'Omnium Electric', 'phone' => '8711581242', 'document_type' => '', 'source' => 'admin', 'status' => 'active'])->save();

        $t = $this->thread('R.F.Q. HONEYWELL', [
            ['message_id' => 'rfq-1@gmail.com', 'from_email' => 'ilsa@gmail.com', 'from_name' => 'SANDRA MOTA', 'text_body' => 'Favor de cotizarnos RM7890A1015'],
            ['message_id' => 'resp-1@equiterm.test', 'folder' => 'sent', 'direction' => 'out', 'from_email' => 'ventas@equiterm.test', 'to' => [['email' => 'ilsa@gmail.com', 'name' => 'Sandra']], 'text_body' => 'Con gusto le cotizamos', 'is_read' => true],
        ], ['customer_id' => $customer->id, 'category' => 'cliente']);
        // N8N ya había registrado el primer correo (sin lead): no se duplica, solo se liga.
        LeadInboundEmail::create(['message_id' => '<rfq-1@gmail.com>', 'from_email' => 'ilsa@gmail.com', 'subject' => 'R.F.Q. HONEYWELL', 'excerpt' => 'x', 'received_at' => now()]);

        // El botón aparece aunque el contacto ya sea cliente.
        $this->actingAs($this->admin)->get(route('admin.emails.index', ['thread' => $t->id]))->assertOk()->assertSee('Crear lead (Inbox de correo)');

        $res = $this->actingAs($this->admin)->postJson(route('admin.emails.threads.create-lead', $t), ['email' => 'ilsa@gmail.com', 'name' => 'SANDRA MOTA'])
            ->assertOk()->assertJsonPath('ok', true);

        $lead = Lead::findOrFail($res->json('lead_id'));
        $this->assertSame('correo', $lead->source);
        $this->assertSame($customer->id, (int) $lead->customer_id);
        $this->assertSame('Omnium Electric', $lead->contact_company);
        $this->assertSame($lead->id, (int) $t->fresh()->lead_id);
        $this->assertSame(1, LeadInboundEmail::where('message_id', '<rfq-1@gmail.com>')->count());
        $this->assertSame($lead->id, (int) LeadInboundEmail::where('message_id', '<rfq-1@gmail.com>')->value('lead_id'));
        $this->assertSame(1, LeadOutboundEmail::where('lead_id', $lead->id)->count());
        $this->assertStringContainsString('inbox=correo', $res->json('lead_url'));

        // Aparece en Inbox de correo con su historial; el hilo ahora ofrece "Ver en Bandeja de leads".
        $this->actingAs($this->admin)->get($res->json('lead_url'))->assertOk()->assertSee('Favor de cotizarnos RM7890A1015')->assertSee('Con gusto le cotizamos');
        $this->actingAs($this->admin)->get(route('admin.emails.index', ['thread' => $t->id]))->assertSee('Ver en Bandeja de leads');
    }
}
