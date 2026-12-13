<?php

namespace Tests\Feature\TasksV2;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tareas v2 · ayudas F4 (ValueHelpController). */
class ValueHelpTest extends TestCase
{
    use RefreshDatabase;
    use TasksV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
    }

    public function test_sin_interruptor_responde_404(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->getJson(route('admin.tasks-v2.f4', 'users'))->assertNotFound();
    }

    public function test_entidad_desconocida_404(): void
    {
        $this->enableTasksV2();
        $this->actingAs($this->makeAdmin())->getJson(route('admin.tasks-v2.f4', 'nada'))->assertNotFound();
    }

    public function test_usuarios_con_puesto_y_carga(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $inactivo = $this->makeAdmin('Pedro', 'Baja');
        $inactivo->update(['status' => 'inactive']);
        $this->makeTask(['assigned_to' => $admin->id]);
        $this->makeTask(['assigned_to' => $admin->id]);
        $this->makeTask(['assigned_to' => $admin->id, 'status' => 'closed']);

        $res = $this->actingAs($admin)->getJson(route('admin.tasks-v2.f4', 'users'));
        $res->assertOk()->assertJsonStructure(['columns', 'rows', 'meta' => ['title']]);
        $row = collect($res->json('rows'))->firstWhere('id', $admin->id);
        $this->assertSame('2 abiertas', $row['load']);
        $this->assertSame($admin->full_name, $row['label']);
        $this->assertNull(collect($res->json('rows'))->firstWhere('id', $inactivo->id));
    }

    public function test_catalogos_simples(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        foreach (['types' => 'llamada', 'priorities' => 'alta', 'statuses' => 'closed', 'reminders' => '1h'] as $entity => $id) {
            $rows = $this->actingAs($admin)->getJson(route('admin.tasks-v2.f4', $entity))->assertOk()->json('rows');
            $this->assertNotNull(collect($rows)->firstWhere('id', $id), $entity);
        }
    }

    public function test_relacionado_busca_en_el_servidor(): void
    {
        $this->enableTasksV2();
        $admin = $this->makeAdmin();
        $lead = Lead::create(['source' => 'formulario', 'status' => 'nuevo', 'contact_name' => 'Gabriela Ortiz', 'contact_company' => 'Lácteos del Bajío', 'last_activity_at' => now()]);
        $c = new Customer();
        $c->forceFill(['first_name' => 'Rafael', 'last_name' => 'Soto', 'company' => 'Hospital San Rafael', 'email' => 'h@example.com',
            'phone' => '4771234567', 'document_type' => 'cfdi', 'source' => 'admin', 'status' => 'active'])->save();
        $quote = Quote::create(['quote_number' => 'COT-2026-0399', 'status' => 'sent', 'created_by_user_id' => $admin->id, 'guest_name' => 'Textiles', 'guest_company' => 'Textiles Hidalgo']);

        $res = $this->actingAs($admin)->getJson(route('admin.tasks-v2.f4', ['entity' => 'related', 'q' => 'lacteos']));
        $res->assertOk()->assertJsonPath('meta.server_search', true);
        $ids = collect($res->json('rows'))->pluck('id')->all();
        $this->assertContains('lead:' . $lead->id, $ids);
        $this->assertNotContains('cliente:' . $c->id, $ids);

        $ids = collect($this->actingAs($admin)->getJson(route('admin.tasks-v2.f4', ['entity' => 'related', 'q' => 'Rafael']))->json('rows'))->pluck('id')->all();
        $this->assertContains('cliente:' . $c->id, $ids);

        $rows = collect($this->actingAs($admin)->getJson(route('admin.tasks-v2.f4', ['entity' => 'related', 'q' => '0399']))->json('rows'));
        $row = $rows->firstWhere('id', 'cotizacion:' . $quote->id);
        $this->assertNotNull($row);
        $this->assertSame('Cotización', $row['kind']);
    }
}
