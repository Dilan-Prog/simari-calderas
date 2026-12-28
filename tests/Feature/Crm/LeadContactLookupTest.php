<?php

namespace Tests\Feature\Crm;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LeadContactLookupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = $this->user($role);
    }

    private function user(Role $role): User
    {
        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    private function lead(array $over = []): Lead
    {
        return Lead::create($over + ['source' => 'correo', 'status' => 'nuevo', 'last_activity_at' => now()]);
    }

    private function customer(array $over = []): Customer
    {
        return Customer::create($over + [
            'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@vallcuatro.com', 'company' => 'Vallcuatro SA', 'phone' => '(449) 123-4567',
            'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
        ]);
    }

    private function lookup(string $field, string $q, ?Lead $lead = null): array
    {
        return $this->actingAs($this->admin)
            ->getJson(route('admin.leads-inbox.contact.lookup', ['field' => $field, 'q' => $q, 'lead' => $lead?->id]))
            ->assertOk()->json('suggestions');
    }

    public function test_busca_empresa_en_clientes_leads_y_proveedores_y_excluye_el_lead_actual(): void
    {
        $current = $this->lead(['contact_name' => 'Yo', 'contact_company' => 'Vallcuatro Norte']);
        $other = $this->lead(['contact_name' => 'José de Jesús Martínez', 'contact_company' => 'Vallcuatro SA', 'contact_email' => 'jose@vallcuatro.com']);
        $customer = $this->customer();
        $supplier = Supplier::create(['company_name' => 'Aceros Vallcuatro', 'contact_name' => 'Pedro', 'phone' => '4440001122', 'email' => 'p@aceros.mx']);

        $items = collect($this->lookup('company', 'vallcuatro', $current));

        $this->assertTrue($items->contains(fn ($i) => $i['type'] === 'cliente' && $i['id'] === $customer->id && str_contains($i['url'], (string) $customer->id)));
        $this->assertTrue($items->contains(fn ($i) => $i['type'] === 'lead' && $i['id'] === $other->id && str_contains($i['url'], 'lead=' . $other->id)));
        $this->assertTrue($items->contains(fn ($i) => $i['type'] === 'proveedor' && $i['id'] === $supplier->id));
        $this->assertFalse($items->contains(fn ($i) => $i['type'] === 'lead' && $i['id'] === $current->id));
        $this->assertSame([], $this->lookup('company', 'v', $current)); // mínimo 2 letras
    }

    public function test_busca_por_correo_y_por_telefono_normalizado(): void
    {
        $customer = $this->customer();
        $lead = $this->lead(['contact_name' => 'Luis', 'contact_phone' => '449 123 4567', 'phone_normalized' => '+524491234567', 'contact_email' => 'luis@otra.com']);
        $supplier = Supplier::create(['company_name' => 'Gas Bajío', 'phone' => '449-123-4567', 'email' => 'ventas@gasbajio.mx']);

        $byEmail = collect($this->lookup('email', 'vallcuatro'));
        $this->assertTrue($byEmail->contains(fn ($i) => $i['type'] === 'cliente' && $i['id'] === $customer->id));
        $this->assertTrue(collect($this->lookup('email', 'gasbajio'))->contains(fn ($i) => $i['type'] === 'proveedor' && $i['id'] === $supplier->id));

        // Con formato distinto ("+52 (449) 123-45-67") se encuentran los tres por dígitos.
        $byPhone = collect($this->lookup('phone', '+52 (449) 123-45-67'));
        $this->assertTrue($byPhone->contains(fn ($i) => $i['type'] === 'cliente' && $i['id'] === $customer->id));
        $this->assertTrue($byPhone->contains(fn ($i) => $i['type'] === 'lead' && $i['id'] === $lead->id));
        $this->assertTrue($byPhone->contains(fn ($i) => $i['type'] === 'proveedor' && $i['id'] === $supplier->id));
        $this->assertFalse(collect($this->lookup('phone', '+52 449 123 4567', $lead))->contains(fn ($i) => $i['type'] === 'lead' && $i['id'] === $lead->id));
        $this->assertSame([], $this->lookup('phone', '44')); // mínimo 4 dígitos
    }

    public function test_la_busqueda_exige_permiso_de_la_bandeja(): void
    {
        $route = Route::getRoutes()->getByName('admin.leads-inbox.contact.lookup');
        $this->assertContains('permission:leads-inbox', $route->gatherMiddleware());

        $user = $this->user(Role::create(['name_role' => 'Sin permisos', 'name_role_es' => 'Sin permisos']));
        $this->customer();

        $res = $this->actingAs($user)->getJson(route('admin.leads-inbox.contact.lookup', ['field' => 'company', 'q' => 'vallcuatro']));
        $this->assertContains($res->status(), [302, 403]);
        $this->assertStringNotContainsString('Vallcuatro', $res->getContent());
    }

    public function test_guarda_el_cargo_del_contacto_y_lo_muestra(): void
    {
        $lead = $this->lead(['contact_name' => 'Carlos']);

        $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $lead->id]))
            ->assertOk()->assertSee('Cargo')->assertSee('Ej. Contacto, Compras, Gerente de mantenimiento');

        $this->actingAs($this->admin)->put(route('admin.leads-inbox.contact.update', $lead), ['name' => 'Carlos', 'position' => '  Gerente de mantenimiento '])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Gerente de mantenimiento', $lead->fresh()->contact_position);

        $this->actingAs($this->admin)->put(route('admin.leads-inbox.contact.update', $lead), ['position' => str_repeat('x', 121)])
            ->assertSessionHasErrors('position');

        $this->actingAs($this->admin)->put(route('admin.leads-inbox.contact.update', $lead), ['name' => 'Carlos', 'position' => ''])->assertRedirect();
        $this->assertNull($lead->fresh()->contact_position);
    }

    public function test_coincidencias_por_misma_empresa_y_mismo_dominio(): void
    {
        $customer = $this->customer(['company' => 'Vallcuatro SA']);
        Lead::create(['source' => 'whatsapp', 'status' => 'nuevo', 'customer_id' => $customer->id, 'contact_name' => 'Previo']);
        $sameDomain = $this->lead(['contact_name' => 'José de Jesús Martínez', 'contact_email' => 'jose@vallcuatro.com']);
        $lead = $this->lead(['contact_name' => 'Nuevo', 'contact_company' => ' vallcuatro sa ', 'contact_email' => 'compras@vallcuatro.com']);

        $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $lead->id]))
            ->assertOk()
            ->assertSee('Coincidencias')
            ->assertSee('Misma empresa')
            ->assertSee('Mismo correo / dominio')
            ->assertSee('Vallcuatro SA · 1 contacto')
            ->assertSee('José de Jesús Martínez (vallcuatro.com)');
    }

    public function test_un_lead_unificado_ya_no_sale_en_coincidencias_ni_en_sugerencias(): void
    {
        $same = ['contact_name' => 'Daniel', 'contact_company' => 'Porras SA', 'contact_email' => 'daniel@gmail.com', 'contact_phone' => '6181700586', 'phone_normalized' => '+526181700586'];
        $lead = $this->lead($same);
        $merged = $this->lead($same);
        $matches = \App\Http\Controllers\Backend\Crm\LeadContactLookupController::matchesFor($lead);
        $this->assertSame(['Misma empresa', 'Mismo correo', 'Mismo teléfono'], array_keys($matches));

        app(\App\Services\LeadMergeService::class)->merge($lead, $merged, $this->admin);

        $this->assertSame([], \App\Http\Controllers\Backend\Crm\LeadContactLookupController::matchesFor($lead->fresh()));
        foreach (['company' => 'Porras', 'email' => 'daniel@', 'phone' => '6181700586'] as $field => $q) {
            $this->assertSame([$lead->id], array_column($this->lookup($field, $q), 'id'), $field);
        }

        // Uno sin unificar (p. ej. de la otra bandeja) sí sigue saliendo.
        $other = $this->lead(['source' => 'whatsapp'] + $same);
        $matches = \App\Http\Controllers\Backend\Crm\LeadContactLookupController::matchesFor($lead->fresh());
        $this->assertSame([$other->id], array_column($matches['Mismo teléfono'], 'id'));
    }

    public function test_sin_coincidencias_por_dominio_gratuito(): void
    {
        $this->lead(['contact_name' => 'Otra persona', 'contact_email' => 'otra@gmail.com']);
        $lead = $this->lead(['contact_name' => 'Nuevo', 'contact_email' => 'nuevo@gmail.com']);

        $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $lead->id]))
            ->assertOk()
            ->assertDontSee('Coincidencias')
            ->assertDontSee('Otra persona (gmail.com)');
    }
}
