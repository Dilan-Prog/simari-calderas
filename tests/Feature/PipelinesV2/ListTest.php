<?php

namespace Tests\Feature\PipelinesV2;

use App\Models\Pipeline;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pipelines v2 — Vista general (hoja ALV): interruptor, página, datos, KPIs, celdas, lote, predeterminado y duplicar. */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use PipelinesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_interruptor_apagado_da_404(): void
    {
        Setting::set('ui.sap_deals', '0');
        $this->resetSettingCache();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.pipelines-v2.index'))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.pipelines-v2.data'))->assertNotFound();
    }

    public function test_sin_el_modulo_deals_v2_da_404_y_con_el_entra(): void
    {
        $this->enableDealsV2();
        $u = $this->userWith([['pipeline', 'view']], 'SinV2');
        $this->actingAs($u)->get(route('admin.pipelines-v2.index'))->assertNotFound();

        $ok = $this->pipelineUser(['view']);
        $this->actingAs($ok)->get(route('admin.pipelines-v2.index'))->assertOk();
    }

    public function test_sin_permiso_de_pipeline_no_entra(): void
    {
        $this->enableDealsV2();
        $u = $this->userWith([['deals-v2', 'view'], ['deals', 'view']], 'SoloNegocios');
        $this->actingAs($u)->getJson(route('admin.pipelines-v2.data'))->assertStatus(403);
    }

    public function test_la_pagina_se_pinta_con_el_diseno(): void
    {
        $this->enableDealsV2();
        $res = $this->actingAs($this->makeAdmin())->get(route('admin.pipelines-v2.index'))->assertOk();
        $res->assertSee('Índice de pipelines')
            ->assertSee('Mostrar:')
            ->assertSee('Plantillas')
            ->assertSee('ETAPAS CONFIGURADAS')
            ->assertSee('NEGOCIOS EN CURSO')
            ->assertSee('VALOR PONDERADO')
            ->assertSee('Embudos de chat')
            ->assertSee('Activar')
            ->assertSee('Desactivar')
            ->assertSee('data-pipelines-list', false)
            ->assertSee('pipelines-list.js', false)
            ->assertSee('pipelines-delete.js', false)
            ->assertSee('Ventas B2B clásico')
            ->assertDontSee('data-sap-action="export"', false)
            ->assertDontSee('data-sap-action="import"', false)
            ->assertDontSee('data-alv="chart"', false);
    }

    public function test_solo_lectura_no_ve_crear_ni_eliminar(): void
    {
        $this->enableDealsV2();
        $u = $this->pipelineUser(['view']);
        $this->actingAs($u)->get(route('admin.pipelines-v2.index'))->assertOk()
            ->assertDontSee('data-sap-action="create"', false)
            ->assertDontSee('data-sap-action="delete"', false);
    }

    public function test_datos_y_kpis_con_la_misma_cuenta_que_la_clasica(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline('Ventas directas', null, ['is_default' => true]);
        // Prospecto 10 %, Propuesta 50 %, Negociación 75 %, Venta cerrada 100 % ganada, Venta perdida 0 % perdida.
        $this->makeDeal($p, $s[0], ['amount' => 100000]);   // 10 000
        $this->makeDeal($p, $s[2], ['amount' => 200000]);   // 150 000
        $this->makeDeal($p, $s[3], ['amount' => 50000]);    // ganado: 50 000
        $this->makeDeal($p, $s[4], ['amount' => 90000]);    // perdido: 0
        $trashed = $this->makeDeal($p, $s[1], ['amount' => 1000000]);
        $trashed->delete();                                  // la papelera no cuenta
        [$c, $cs] = $this->chatPipeline();
        $this->makeConversation($c, $cs[0]);
        [$off] = $this->makePipeline('Albercas temporada 2025', [['Contacto', 20, null], ['Venta', 100, 'won']], ['is_active' => false]);

        $d = $this->actingAs($this->makeAdmin())->getJson(route('admin.pipelines-v2.data'))->assertOk()->json();

        $this->assertSame(3, $d['total']);
        $row = collect($d['rows'])->firstWhere('id', $p->id);
        $this->assertSame('Ventas directas', $row['name']);
        $this->assertSame('deals', $row['channel']);
        $this->assertSame('Negocios', $row['channel_label']);
        $this->assertSame(5, $row['stages']);
        $this->assertSame(4, $row['deals']);
        $this->assertEquals(210000, $row['weighted']);
        $this->assertTrue($row['is_default']);
        $this->assertSame('Predeterminado', $row['default_label']);
        $this->assertSame('1', $row['is_active']);
        $this->assertStringContainsString('pipeline_id=' . $p->id, $row['kanban_url']);

        $chat = collect($d['rows'])->firstWhere('id', $c->id);
        $this->assertSame('Chats', $chat['channel_label']);
        $this->assertSame(1, $chat['deals']);
        $this->assertNull($chat['kanban_url']);
        $this->assertSame('0', collect($d['rows'])->firstWhere('id', $off->id)['is_active']);

        $k = collect($d['kpis'])->keyBy('key');
        $this->assertSame(11, $k['stages']['value']);
        $this->assertSame(5, $k['deals']['value']);
        $this->assertEquals(210000, $k['weighted']['value']);
        $this->assertSame('$210,000', $k['weighted']['display']);
    }

    public function test_filtros_tipo_estado_y_busqueda_por_etapa(): void
    {
        $this->enableDealsV2();
        $this->makePipeline('Ventas directas');
        $this->chatPipeline();
        $this->makePipeline('Albercas temporada 2025', [['Contacto', 20, null]], ['is_active' => false]);
        $admin = $this->makeAdmin();

        $names = fn ($q) => collect($this->actingAs($admin)->getJson(route('admin.pipelines-v2.data', $q))->assertOk()->json('rows'))->pluck('name')->all();

        $this->assertSame(['WhatsApp ventas'], $names(['channel' => 'whatsapp']));
        $this->assertSame(['Albercas temporada 2025'], $names(['est' => 'off']));
        $this->assertCount(2, $names(['est' => 'on']));
        $this->assertSame(['WhatsApp ventas'], $names(['q' => 'interesado']));
        $this->assertSame(['Ventas directas'], $names(['q' => 'negociacion']));
        $this->assertSame(['Ventas directas', 'WhatsApp ventas', 'Albercas temporada 2025'], $names(['sort_col' => 'stages', 'sort_dir' => 'desc']));
    }

    public function test_celdas_editan_nombre_y_estado_pero_no_las_calculadas(): void
    {
        $this->enableDealsV2();
        [$p] = $this->makePipeline('Ventas directas');
        $this->makePipeline('Proyectos de calderas');

        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.pipelines-v2.cells'), ['changes' => [
            ['id' => $p->id, 'field' => 'name', 'value' => 'Ventas B2B'],
            ['id' => $p->id, 'field' => 'is_active', 'value' => 0],
            ['id' => $p->id, 'field' => 'stages', 'value' => 9],
        ]])->assertOk()->json();

        $by = collect($res['results'])->keyBy('field');
        $this->assertTrue($by['name']['ok']);
        $this->assertTrue($by['is_active']['ok']);
        $this->assertFalse($by['stages']['ok']);
        $this->assertSame('Ventas B2B', $p->fresh()->name);
        $this->assertFalse($p->fresh()->is_active);

        $dup = $this->actingAs($this->makeAdmin())->postJson(route('admin.pipelines-v2.cells'), ['changes' => [
            ['id' => $p->id, 'field' => 'name', 'value' => 'Proyectos de calderas'],
        ]])->assertOk()->json('results.0');
        $this->assertFalse($dup['ok']);
        $this->assertSame('Ya existe un pipeline con ese nombre.', $dup['error']);
    }

    public function test_celdas_requieren_permiso_de_editar(): void
    {
        $this->enableDealsV2();
        [$p] = $this->makePipeline();
        $this->actingAs($this->pipelineUser(['view']))->postJson(route('admin.pipelines-v2.cells'), ['changes' => [['id' => $p->id, 'field' => 'name', 'value' => 'X']]])
            ->assertStatus(403);
    }

    public function test_lote_activar_y_desactivar(): void
    {
        $this->enableDealsV2();
        [$a] = $this->makePipeline('A', null, ['is_active' => false]);
        [$b] = $this->makePipeline('B', null, ['is_active' => false]);
        $u = $this->pipelineUser(['view', 'edit']);

        $this->actingAs($u)->postJson(route('admin.pipelines-v2.bulk'), ['action' => 'activate', 'ids' => [$a->id, $b->id]])
            ->assertOk()->assertJson(['ok' => true, 'updated' => 2]);
        $this->assertTrue($a->fresh()->is_active);
        $this->assertTrue($b->fresh()->is_active);

        $this->actingAs($u)->postJson(route('admin.pipelines-v2.bulk'), ['action' => 'deactivate', 'ids' => [$a->id]])->assertOk();
        $this->assertFalse($a->fresh()->is_active);

        $this->actingAs($u)->postJson(route('admin.pipelines-v2.bulk'), ['action' => 'borrar', 'ids' => [$a->id]])
            ->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['action']]);
    }

    public function test_marcar_como_predeterminado_deja_uno_por_canal(): void
    {
        $this->enableDealsV2();
        [$a] = $this->makePipeline('A', null, ['is_default' => true]);
        [$b] = $this->makePipeline('B');
        [$chat] = $this->chatPipeline('Chats', ['is_default' => true]);

        $this->actingAs($this->pipelineUser(['view', 'edit']))->postJson(route('admin.pipelines-v2.default', $b->id))
            ->assertOk()->assertJson(['ok' => true]);

        $this->assertFalse($a->fresh()->is_default);
        $this->assertTrue($b->fresh()->is_default);
        $this->assertTrue($chat->fresh()->is_default, 'el predeterminado de Chats no cambia');
        $this->assertSame(1, Pipeline::where('channel', 'deals')->where('is_default', true)->count());
    }

    public function test_duplicar_copia_etapas_y_campos_obligatorios_con_nombre_libre(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline('Ventas directas');
        $s[2]->update(['required_fields' => ['amount']]);
        $this->makePipeline('Ventas directas (copia)');

        $res = $this->actingAs($this->pipelineUser(['view', 'create']))->postJson(route('admin.pipelines-v2.duplicate', $p->id))->assertOk()->json();

        $clone = Pipeline::with('stages')->findOrFail($res['id']);
        $this->assertSame('Ventas directas (copia 2)', $clone->name);
        $this->assertFalse($clone->is_active);
        $this->assertFalse($clone->is_default);
        $this->assertSame(['Prospecto', 'Propuesta', 'Negociación', 'Venta cerrada', 'Venta perdida'], $clone->stages->pluck('name')->all());
        $this->assertSame(['amount'], $clone->stages[2]->required_fields);
        $this->assertStringContainsString('/pipelines-v2/' . $clone->id, $res['url']);
    }

    public function test_duplicar_requiere_permiso_de_crear(): void
    {
        $this->enableDealsV2();
        [$p] = $this->makePipeline();
        $this->actingAs($this->pipelineUser(['view', 'edit']))->postJson(route('admin.pipelines-v2.duplicate', $p->id))->assertStatus(403);
    }
}
