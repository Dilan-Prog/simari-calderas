<?php

namespace Tests\Feature\Crm;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Role;
use App\Models\User;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadQuotesSectionTest extends TestCase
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

    private function customer(string $email, string $company): Customer
    {
        return Customer::create([
            'first_name' => 'Carlos', 'last_name' => 'Herrera', 'email' => $email, 'company' => $company, 'phone' => '44212' . random_int(10000, 99999),
            'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
        ]);
    }

    private function quote(string $number, array $over = []): Quote
    {
        return Quote::create($over + [
            'quote_number' => $number, 'status' => 'sent', 'created_by_user_id' => $this->admin->id, 'guest_name' => 'Carlos',
            'total' => 1500, 'currency' => 'MXN', 'valid_until' => now()->addDays(15)->toDateString(),
        ]);
    }

    public function test_la_ficha_lista_las_cotizaciones_del_cliente_y_de_invitado_con_su_correo(): void
    {
        $r = app(LeadService::class)->captureFromEmail(['message_id' => '<' . uniqid() . '@x>', 'email' => 'carlos@sigma.com', 'name' => 'Carlos Herrera', 'subject' => 'Cotizar']);
        $lead = Lead::findOrFail($r['lead_id']);
        $mine = $this->customer('carlos@sigma.com', 'Sigma Alimentos');
        $lead->update(['customer_id' => $mine->id]);
        $other = $this->customer('otro@acme.com', 'Acme');

        $this->quote('COT-CLI-001', ['customer_id' => $mine->id, 'total' => 12345.5]);
        $this->quote('COT-INV-002', ['guest_name' => 'Carlos', 'guest_email' => 'Carlos@Sigma.com']);
        $this->quote('COT-OTRO-003', ['customer_id' => $other->id, 'guest_email' => 'otro@acme.com']);

        $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $lead->id]))
            ->assertOk()
            ->assertSee('data-sec="cotizaciones"', false)
            ->assertSee('Cotizaciones del cliente (2)')
            ->assertSee('COT-CLI-001')
            ->assertSee('$12,345.50 MXN')
            ->assertSee('COT-INV-002')
            ->assertDontSee('COT-OTRO-003')
            ->assertSee('Dar seguimiento')
            ->assertSee('Válida hasta ' . now()->addDays(15)->format('d/m/Y'));
    }

    public function test_sin_cotizaciones_muestra_el_mensaje_vacio(): void
    {
        $r = app(LeadService::class)->captureFromEmail(['message_id' => '<' . uniqid() . '@x>', 'email' => 'nadie@vacio.com', 'name' => 'Nadie', 'subject' => 'Hola']);

        $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $r['lead_id']]))
            ->assertOk()
            ->assertSee('Cotizaciones del cliente (0)')
            ->assertSee('Este contacto no tiene cotizaciones.');
    }
}
