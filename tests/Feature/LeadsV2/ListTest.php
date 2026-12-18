<?php

namespace Tests\Feature\LeadsV2;

use App\Models\Lead;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bandeja de leads v2 — Vista general (hoja ALV): interruptor, permisos, página, datos, filtros, celdas, lote y F4. */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use LeadsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    public function test_index_renders_for_admin_with_setting_on(): void
    {
        $this->enableLeadsV2();
        $this->makeLead();

        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.index'))
            ->assertOk()
            ->assertSee('Índice de bandeja de Leads')
            ->assertSee('Respuestas rápidas')
            ->assertSee('data-leads-delete', false)
            ->assertSee('leads-list.js', false);
    }

    public function test_index_renders_for_limited_role_and_empty_table(): void
    {
        $this->enableLeadsV2();

        $this->actingAs($this->leadsUser(['view']))->get(route('admin.leads-v2.index'))
            ->assertOk()
            ->assertSee('Índice de bandeja de Leads');

        $this->actingAs($this->leadsUser(['view']))->getJson(route('admin.leads-v2.data'))
            ->assertOk()->assertJsonPath('total', 0)->assertJsonPath('rows', []);
    }

    public function test_404_when_setting_off_or_without_v2_module(): void
    {
        $this->disableLeadsV2();
        $this->actingAs($this->makeAdmin())->get(route('admin.leads-v2.index'))->assertNotFound();

        $this->enableLeadsV2();
        $user = $this->userWith([['leads-inbox', 'view']], 'Solo clasica');
        $this->actingAs($user)->get(route('admin.leads-v2.index'))->assertNotFound();
    }

    public function test_writes_need_leads_inbox_edit(): void
    {
        $this->enableLeadsV2();
        $lead = $this->makeLead();
        $user = $this->leadsUser(['view']);

        $this->actingAs($user)->postJson(route('admin.leads-v2.cells'), ['changes' => [['id' => $lead->id, 'field' => 'status', 'value' => 'contactado']]])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.leads-v2.bulk'), ['action' => 'take', 'ids' => [$lead->id]])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.leads-v2.take', $lead))->assertForbidden();
    }

    public function test_data_returns_rows_and_filters(): void
    {
        $this->enableLeadsV2();
        $admin = $this->makeAdmin();
        $a = $this->makeLead(['contact_name' => 'Patricia Gallardo', 'source' => 'formulario']);
        $b = $this->makeLead(['contact_name' => 'Jorge Ibarra', 'contact_company' => 'Lácteos', 'source' => 'correo', 'phone_normalized' => '+524421112233', 'contact_phone' => '442 111 2233']);

        $res = $this->actingAs($admin)->getJson(route('admin.leads-v2.data'))->assertOk();
        $this->assertSame(2, $res->json('total'));
        $row = collect($res->json('rows'))->firstWhere('id', $a->id);
        $this->assertSame('Patricia Gallardo', $row['name']);
        $this->assertSame('Sin asignar', $row['owner']);
        $this->assertSame('Sin atender', $row['pend']);

        $this->actingAs($admin)->getJson(route('admin.leads-v2.data', ['q' => 'Ibarra']))->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $b->id);
        $this->actingAs($admin)->getJson(route('admin.leads-v2.data', ['q' => '1112233']))->assertJsonPath('total', 1);
        $this->actingAs($admin)->getJson(route('admin.leads-v2.data', ['box' => 'correo']))->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $b->id);
        $this->actingAs($admin)->getJson(route('admin.leads-v2.data', ['src' => 'formulario']))->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $a->id);
    }

    public function test_save_cells_changes_status_and_owner_and_rejects_bad_values(): void
    {
        $this->enableLeadsV2();
        $admin = $this->makeAdmin();
        $lead = $this->makeLead();

        $this->actingAs($admin)->postJson(route('admin.leads-v2.cells'), ['changes' => [
            ['id' => $lead->id, 'field' => 'status', 'value' => 'calificado'],
            ['id' => $lead->id, 'field' => 'owner_id', 'value' => $admin->id],
        ]])->assertOk()->assertJsonPath('saved', 2);
        $lead->refresh();
        $this->assertSame((int) $admin->id, (int) $lead->assigned_to);

        $this->actingAs($admin)->postJson(route('admin.leads-v2.cells'), ['changes' => [['id' => $lead->id, 'field' => 'status', 'value' => 'nada']]])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('results.0.error', 'Elige un estado de la lista.');

        $this->actingAs($admin)->postJson(route('admin.leads-v2.cells'), [])->assertStatus(422);
    }

    public function test_bulk_take_assign_tag_and_validation(): void
    {
        $this->enableLeadsV2();
        $user = $this->leadsUser(['edit']);
        $a = $this->makeLead();
        $b = $this->makeLead(['contact_name' => 'Otro', 'phone_normalized' => '+524490000000']);

        $this->actingAs($user)->postJson(route('admin.leads-v2.bulk'), ['action' => 'take', 'ids' => [$a->id, $b->id]])
            ->assertOk()->assertJsonPath('updated', 2);
        $this->assertSame((int) $user->id, (int) $a->fresh()->assigned_to);

        $this->actingAs($user)->postJson(route('admin.leads-v2.bulk'), ['action' => 'assign', 'ids' => [$a->id], 'user_id' => null])->assertOk();
        $this->assertNull($a->fresh()->assigned_to);

        $this->actingAs($user)->postJson(route('admin.leads-v2.bulk'), ['action' => 'tag', 'ids' => [$a->id], 'name' => 'Caldera 50 HP'])->assertOk();
        $this->assertTrue($a->fresh()->tags()->exists());

        $this->actingAs($user)->postJson(route('admin.leads-v2.bulk'), ['action' => 'tag', 'ids' => [$a->id], 'name' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($user)->postJson(route('admin.leads-v2.bulk'), ['action' => 'borrar', 'ids' => [$a->id]])
            ->assertStatus(422)->assertJsonValidationErrors('action');
        $this->actingAs($user)->postJson(route('admin.leads-v2.bulk'), ['action' => 'take', 'ids' => []])
            ->assertStatus(422)->assertJsonValidationErrors('ids');
    }

    public function test_bulk_close_when_supported(): void
    {
        if (! Lead::supportsInboxClose()) {
            $this->markTestSkipped('Sin columnas inbox_closed_*');
        }
        $this->enableLeadsV2();
        $lead = $this->makeLead();

        $this->actingAs($this->makeAdmin())->postJson(route('admin.leads-v2.bulk'), ['action' => 'close', 'ids' => [$lead->id]])->assertOk();
        $this->assertTrue($lead->fresh()->isInboxClosed());
    }

    public function test_f4_value_helps(): void
    {
        $this->enableLeadsV2();
        $admin = $this->makeAdmin();
        Tag::create(['name' => 'Urgente', 'color' => '#ff0000']);

        $this->actingAs($admin)->getJson(route('admin.leads-v2.f4', 'owners'))->assertOk();
        $this->actingAs($admin)->getJson(route('admin.leads-v2.f4', 'tags'))->assertOk()->assertSee('Urgente');
        $sources = $this->actingAs($admin)->getJson(route('admin.leads-v2.f4', ['entity' => 'sources', 'inbox' => 'entrada']))->assertOk();
        $this->assertStringNotContainsString('"correo"', $sources->getContent());
        $this->actingAs($admin)->getJson(route('admin.leads-v2.f4', 'nada'))->assertNotFound();
    }
}
