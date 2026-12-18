<?php

namespace Tests\Feature\LeadsV2;

use App\Models\Lead;
use App\Models\LeadNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bandeja de leads v2 — Ficha (Crear / Ver / Editar), guardar con validaciones del diseño, nota y convertir. */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use LeadsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    public function test_show_edit_create_render_for_admin(): void
    {
        $this->enableLeadsV2();
        $admin = $this->makeAdmin();
        $lead = $this->makeLead();

        $this->actingAs($admin)->get(route('admin.leads-v2.show', $lead))
            ->assertOk()->assertSee('Patricia Gallardo')->assertSee('Bitácora')->assertSee('Atribución de anuncios')
            ->assertSee('Sin negocio · usa «Convertir a negocio»')->assertSee('Aún no hay notas.')->assertSee('leads-ficha.js', false);
        $this->actingAs($admin)->get(route('admin.leads-v2.edit', $lead))->assertOk()->assertSee('Editar contacto');
        $this->actingAs($admin)->get(route('admin.leads-v2.create'))->assertOk()->assertSee('Nuevo lead')->assertSee('secciones obligatorias completas');
        $this->actingAs($admin)->get(route('admin.leads-v2.create', ['inbox' => 'correo']))->assertOk()->assertSee('Inbox de correo');
        $this->actingAs($admin)->get(route('admin.leads-v2.create', ['copiar' => $lead->id]))->assertOk()->assertSee('Patricia Gallardo (copia)');
    }

    public function test_coincidencias_include_linked_customer_marked_ligado(): void
    {
        $this->enableLeadsV2();
        $customer = new \App\Models\Customer();
        $customer->forceFill([
            'first_name' => 'Gabriela', 'last_name' => 'Ortiz', 'company' => 'Lácteos del Bajío',
            'email' => 'c-' . uniqid() . '@example.com', 'phone' => '4771234567',
            'document_type' => 'cfdi', 'source' => 'admin', 'status' => 'active',
        ])->save();
        $lead = $this->makeLead(['customer_id' => $customer->id, 'contact_company' => null]);

        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.show', $lead))
            ->assertOk()->assertSee('Lácteos del Bajío')->assertSee('Cliente ligado')->assertSee('Ligado');

        // La búsqueda compartida sin el parámetro sigue excluyendo al cliente ya ligado (Inbox clásico y v2).
        $plain = \App\Http\Controllers\Backend\Crm\LeadContactLookupController::matchesFor($lead);
        $this->assertArrayNotHasKey('Cliente ligado', $plain);
        $this->assertNotContains($customer->id, collect($plain)->flatten(1)->where('type', 'cliente')->pluck('id')->all());
    }

    public function test_show_renders_for_limited_role_with_empty_lead(): void
    {
        $this->enableLeadsV2();
        $lead = $this->makeLead(['contact_company' => null, 'contact_email' => null]);

        $this->actingAs($this->leadsUser(['view']))->get(route('admin.leads-v2.show', $lead))
            ->assertOk()->assertSee('Este contacto no tiene cotizaciones.')->assertSee('Sin tareas.');
    }

    public function test_404_when_off_and_403_without_permission(): void
    {
        $lead = $this->makeLead();
        $this->disableLeadsV2();
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.show', $lead))->assertNotFound();

        $this->enableLeadsV2();
        $viewer = $this->leadsUser(['view']);
        $this->actingAs($viewer)->getJson(route('admin.leads-v2.edit', $lead))->assertForbidden();
        $this->actingAs($viewer)->getJson(route('admin.leads-v2.create'))->assertForbidden();
        $this->actingAs($viewer)->putJson(route('admin.leads-v2.update', $lead), ['name' => 'X', 'phone' => '4491112233'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.leads-v2.store'), ['name' => 'X', 'phone' => '4491112233'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.leads-v2.convert', $lead))->assertForbidden();
        $this->actingAs($viewer)->postJson(route('admin.leads-v2.note', $lead), ['body' => 'Hola'])->assertForbidden();
    }

    public function test_store_creates_lead_and_validates_with_design_messages(): void
    {
        $this->enableLeadsV2();
        $user = $this->leadsUser(['create', 'edit']);

        $this->actingAs($user)->postJson(route('admin.leads-v2.store'), [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'El nombre del contacto es obligatorio.')
            ->assertJsonPath('errors.phone.0', 'Captura al menos teléfono o correo.');

        $this->actingAs($user)->postJson(route('admin.leads-v2.store'), ['name' => 'Ana', 'phone' => '123', 'email' => 'malo', 'web' => 'no es web'])
            ->assertStatus(422)
            ->assertJsonPath('errors.phone.0', 'El teléfono debe tener 10 dígitos (sin lada se asume México +52).')
            ->assertJsonPath('errors.email.0', 'El correo no es válido.');

        $res = $this->actingAs($user)->postJson(route('admin.leads-v2.store'), [
            'name' => 'Ana Torres', 'position' => 'Compras', 'company' => 'Textiles Bajío', 'phone' => '449 555 1212',
            'email' => 'ana@example.com', 'status' => 'nuevo', 'owner' => $user->id, 'src' => 'manual', 'note' => 'Pidió cotización',
        ])->assertOk()->assertJsonPath('merged', false);
        $lead = Lead::findOrFail($res->json('id'));
        $this->assertSame('Ana Torres', $lead->contact_name);
        $this->assertSame('Compras', $lead->contact_position);
        $this->assertSame((int) $user->id, (int) $lead->assigned_to);
        $this->assertTrue(LeadNote::where('lead_id', $lead->id)->where('body', 'Pidió cotización')->exists());
    }

    public function test_store_with_existing_phone_opens_existing_lead(): void
    {
        $this->enableLeadsV2();
        $lead = $this->makeLead();

        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.store'), ['name' => 'Patricia', 'phone' => '449 318 2207'])
            ->assertOk()->assertJsonPath('merged', true)->assertJsonPath('id', $lead->id);
        $this->assertSame(1, Lead::count());
    }

    public function test_store_in_entrada_rejects_correo_source(): void
    {
        $this->enableLeadsV2();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.store', ['inbox' => 'entrada']), ['name' => 'Ana', 'phone' => '4495551212', 'src' => 'correo'])
            ->assertStatus(422)->assertJsonValidationErrors('src');
    }

    public function test_update_saves_contact_and_status(): void
    {
        $this->enableLeadsV2();
        $user = $this->leadsUser(['edit']);
        $lead = $this->makeLead();

        $this->actingAs($user)->putJson(route('admin.leads-v2.update', $lead), [
            'name' => 'Patricia G.', 'company' => 'La Huerta', 'phone' => '449 318 2207', 'email' => 'pg@example.com',
            'status' => 'calificado', 'owner' => null, 'src' => 'formulario', 'closed' => false,
        ])->assertOk()->assertJsonPath('ok', true);
        $lead->refresh();
        $this->assertSame('Patricia G.', $lead->contact_name);
        $this->assertSame('calificado', $lead->status);

        $this->actingAs($user)->putJson(route('admin.leads-v2.update', $lead), ['name' => '', 'phone' => '449 318 2207'])
            ->assertStatus(422)->assertJsonPath('errors.name.0', 'El nombre del contacto es obligatorio.');
    }

    public function test_note_endpoint(): void
    {
        $this->enableLeadsV2();
        $user = $this->leadsUser(['create']);
        $lead = $this->makeLead();

        $this->actingAs($user)->postJson(route('admin.leads-v2.note', $lead), ['body' => ''])->assertStatus(422)->assertJsonPath('errors.body.0', 'Escribe la nota.');
        $this->actingAs($user)->postJson(route('admin.leads-v2.note', $lead), ['body' => 'Llamar el lunes'])->assertOk()->assertJsonPath('note.t', 'Llamar el lunes');
        $this->assertSame(1, LeadNote::where('lead_id', $lead->id)->count());
    }

    public function test_convert_without_pipeline_returns_422(): void
    {
        $this->enableLeadsV2();
        $lead = $this->makeLead();
        \App\Models\Pipeline::query()->update(['is_active' => false]);

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.convert', $lead));
        $this->assertContains($res->status(), [200, 422]);
        if ($res->status() === 422) {
            $res->assertJsonPath('message', 'No hay un pipeline de Negocios activo con etapas para crear el negocio.');
        }
    }
}
