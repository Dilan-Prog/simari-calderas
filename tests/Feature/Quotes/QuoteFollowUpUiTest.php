<?php

namespace Tests\Feature\Quotes;

use App\Models\Lead;
use App\Models\Permission;
use App\Models\Quote;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UI de «Dar seguimiento» en Cotizaciones (lista y detalle): botón POST a
 * admin.quotes.follow-up o enlace «Ver seguimiento» si ya tiene lead.
 */
class QuoteFollowUpUiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = $this->userWith($role);
    }

    private function userWith(Role $role): User
    {
        return User::create([
            'first_name' => 'Usuario', 'last_name' => 'Test', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    private function quote(string $number, array $over = []): Quote
    {
        return Quote::create($over + [
            'quote_number' => $number, 'status' => 'draft', 'guest_name' => 'Cliente ' . $number,
            'currency' => 'MXN', 'subtotal' => 100, 'total' => 116, 'created_by_user_id' => $this->admin->id,
        ]);
    }

    public function test_index_muestra_boton_dar_seguimiento_con_form_a_la_ruta(): void
    {
        $quote = $this->quote('COT-FU1');

        $html = $this->actingAs($this->admin)->get(route('admin.quotes.index'))->assertOk()->getContent();

        $this->assertStringContainsString('action="' . route('admin.quotes.follow-up', $quote) . '"', $html);
        $this->assertStringContainsString('js-quote-followup-form', $html);
        $this->assertStringContainsString('aria-label="Dar seguimiento"', $html);
        $this->assertStringContainsString('window.eqConfirm', $html);
        // Columna opcional en el menú «Columnas».
        $this->assertStringContainsString('data-col-key="seguimiento"', $html);
        $this->assertStringNotContainsString('En seguimiento', $html);
    }

    public function test_index_con_lead_muestra_ver_seguimiento_y_badge(): void
    {
        $lead = Lead::create(['source' => 'correo', 'status' => 'nuevo', 'contact_name' => 'Cliente FU']);
        $quote = $this->quote('COT-FU2');
        $quote->forceFill(['lead_id' => $lead->id])->saveQuietly();

        $html = $this->actingAs($this->admin)->get(route('admin.quotes.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Ver seguimiento', $html);
        $this->assertStringContainsString('En seguimiento', $html);
        $this->assertStringContainsString(
            e(route('admin.leads-inbox.index', ['lead' => $lead->id, 'inbox' => Lead::inboxOf('correo')])),
            $html
        );
        $this->assertStringNotContainsString('action="' . route('admin.quotes.follow-up', $quote) . '"', $html);
    }

    public function test_index_sin_permiso_de_bandeja_no_muestra_boton(): void
    {
        $role = Role::create(['name_role' => 'Vendedor ' . uniqid(), 'name_role_es' => 'Vendedor']);
        $perm = Permission::firstOrCreate(
            ['code' => 'quotes.view'],
            ['name' => 'Cotizaciones view', 'module' => 'quotes', 'action' => 'view']
        );
        $role->permissions()->attach($perm->id);
        $user = $this->userWith($role);
        $quote = $this->quote('COT-FU3');

        $html = $this->actingAs($user)->get(route('admin.quotes.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('action="' . route('admin.quotes.follow-up', $quote) . '"', $html);
    }

    public function test_show_muestra_dar_seguimiento_o_ver_seguimiento(): void
    {
        $quote = $this->quote('COT-FU4');

        $this->actingAs($this->admin)->get(route('admin.quotes.show', $quote))
            ->assertOk()
            ->assertSee('action="' . route('admin.quotes.follow-up', $quote) . '"', false)
            ->assertSee('Dar seguimiento');

        $lead = Lead::create(['source' => 'whatsapp', 'status' => 'nuevo', 'contact_name' => 'Cliente FU4']);
        $quote->forceFill(['lead_id' => $lead->id])->saveQuietly();

        $this->actingAs($this->admin)->get(route('admin.quotes.show', $quote))
            ->assertOk()
            ->assertSee('Ver seguimiento')
            ->assertSee(route('admin.leads-inbox.index', ['lead' => $lead->id, 'inbox' => Lead::inboxOf('whatsapp')]))
            ->assertDontSee('action="' . route('admin.quotes.follow-up', $quote) . '"', false);
    }
}
