<?php

namespace Tests\Feature\Crm;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\Role;
use App\Models\User;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ficha del lead: tarjeta «También está en Correo / Entrada» cuando el mismo contacto tiene un lead en la otra
 * bandeja (mismo cliente, correo o teléfono por sus últimos 10 dígitos). Solo enlaza, nunca fusiona.
 */
class LeadCrossInboxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    private function lead(string $source, array $over = []): Lead
    {
        return Lead::create($over + [
            'source' => $source, 'status' => 'nuevo', 'contact_name' => 'Contacto ' . ucfirst($source), 'last_activity_at' => now(),
        ]);
    }

    /** Lead de correo con su correo entrante, por el mismo camino que usa la API de correo. */
    private function correoLead(string $email, string $subject, array $over = []): Lead
    {
        $r = app(LeadService::class)->captureFromEmail(['message_id' => '<' . uniqid() . '@x>', 'email' => $email, 'name' => 'Carlos Herrera', 'subject' => $subject]);
        $lead = Lead::findOrFail($r['lead_id']);
        if ($over) {
            $lead->update($over);
        }

        return $lead->fresh();
    }

    private function customer(): Customer
    {
        return Customer::create([
            'first_name' => 'Carlos', 'last_name' => 'Herrera', 'email' => 'otro@cliente.test', 'company' => 'Sigma', 'phone' => '4420000000',
            'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
        ]);
    }

    private function page(Lead $lead, array $params = [])
    {
        return $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $lead->id] + $params))->assertOk();
    }

    public function test_lead_de_entrada_muestra_el_correo_del_mismo_contacto_por_email(): void
    {
        $correo = $this->correoLead('carlos@sigma.com', 'Cotización de caldera 50 HP');
        LeadInboundEmail::create(['message_id' => '<' . uniqid() . '@x>', 'lead_id' => $correo->id, 'from_email' => 'carlos@sigma.com', 'subject' => 'Re: Cotización de caldera 50 HP', 'received_at' => now()]);
        $entrada = $this->lead('whatsapp', ['contact_email' => '  Carlos@Sigma.com ', 'phone_normalized' => '+524491112233', 'contact_phone' => '4491112233']);

        $this->page($entrada)
            ->assertSee('También está en Correo')
            ->assertSee('Re: Cotización de caldera 50 HP')
            ->assertSee('2 correos')
            ->assertSee('Ver correo')
            ->assertSee('data-xin-lead="' . $correo->id . '"', false)
            ->assertDontSee('También está en Entrada');

        $this->assertSame(Lead::INBOX_CORREO, Lead::inboxOf($correo->source));
        $this->assertSame([$correo->id], $entrada->crossInboxMatches()->pluck('id')->all());
    }

    public function test_lead_de_correo_muestra_la_entrada_por_telefono_con_otro_formato(): void
    {
        $correo = $this->correoLead('ana@delta.test', 'Mantenimiento', ['contact_phone' => '+52 1 (449) 123-4567', 'phone_normalized' => LeadService::normalizePhone('+52 1 (449) 123-4567')]);
        $wa = $this->lead('whatsapp', ['contact_whatsapp' => '449 123 4567', 'whatsapp_normalized' => LeadService::normalizePhone('449 123 4567')]);

        $this->page($correo)
            ->assertSee('También está en Entrada')
            ->assertSee('WhatsApp')
            ->assertSee('Ver chat')
            ->assertSee('data-xin-lead="' . $wa->id . '"', false)
            ->assertDontSee('También está en Correo');

        $this->assertSame([$wa->id], $correo->crossInboxMatches()->pluck('id')->all());
    }

    public function test_coincide_por_mismo_cliente(): void
    {
        $customer = $this->customer();
        $correo = $this->correoLead('compras@sigma.test', 'Pedido', ['customer_id' => $customer->id]);
        $form = $this->lead('formulario', ['customer_id' => $customer->id, 'contact_email' => 'otra@persona.test']);

        $this->page($correo)->assertSee('También está en Entrada')->assertSee('Formulario')->assertSee('Ver lead');
        $this->page($form)->assertSee('También está en Correo')->assertSee('Pedido');
    }

    public function test_sin_coincidencia_no_muestra_la_tarjeta_y_otro_contacto_no_aparece(): void
    {
        $this->correoLead('alguien@otro.test', 'Asunto ajeno', ['contact_phone' => '5511112222', 'phone_normalized' => '+525511112222']);
        $entrada = $this->lead('llamada', ['contact_email' => 'yo@mio.test', 'contact_phone' => '4499998888', 'phone_normalized' => '+524499998888']);
        // Mismo inbox (entrada) con el mismo correo: no es "la otra bandeja".
        $this->lead('whatsapp', ['contact_email' => 'yo@mio.test']);

        $this->page($entrada)
            ->assertDontSee('También está en Correo')
            ->assertDontSee('También está en Entrada')
            ->assertDontSee('Asunto ajeno')
            ->assertDontSee('data-xin-lead=', false);

        $this->assertTrue($entrada->crossInboxMatches()->isEmpty());
    }

    public function test_el_enlace_abre_el_lead_en_la_otra_bandeja_y_conserva_embed(): void
    {
        $correo = $this->correoLead('carlos@sigma.com', 'Cotizar');
        $entrada = $this->lead('formulario', ['contact_email' => 'carlos@sigma.com']);

        $toCorreo = e(route('admin.leads-inbox.index', ['inbox' => 'correo', 'lead' => $correo->id]));
        $this->page($entrada)->assertSee('href="' . $toCorreo . '"', false);

        $toEntrada = e(route('admin.leads-inbox.index', ['inbox' => 'entrada', 'lead' => $entrada->id]));
        $this->page($correo)->assertSee('href="' . $toEntrada . '"', false);

        $embedded = e(route('admin.leads-inbox.index', ['inbox' => 'correo', 'lead' => $correo->id, 'embed' => 1]));
        $this->page($entrada, ['embed' => 1])->assertSee('href="' . $embedded . '"', false);

        // Solo lectura: no se fusionó nada.
        $this->assertSame(2, Lead::count());
        $this->assertSame('correo', $correo->fresh()->source);
        $this->assertSame('formulario', $entrada->fresh()->source);
    }
}
