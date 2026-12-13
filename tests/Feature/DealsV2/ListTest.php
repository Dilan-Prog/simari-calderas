<?php

namespace Tests\Feature\DealsV2;

use App\Models\Goal;
use App\Models\Pipeline;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\Task;
use App\Services\DealService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Negocios v2 — Vista general (Kanban / Lista / Pronóstico): página, datos, indicadores, meta y resumen del panel. */
class ListTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_responde_404_con_el_interruptor_apagado(): void
    {
        Setting::set('ui.sap_deals', '0');
        $this->resetSettingCache();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.deals-v2.index'))->assertNotFound();
        $this->actingAs($admin)->getJson(route('admin.deals-v2.data'))->assertNotFound();
    }

    public function test_un_rol_sin_negocios_v2_recibe_404(): void
    {
        $this->enableDealsV2();
        $u = $this->userWith([['deals', 'view'], ['deals', 'edit']]);
        $this->actingAs($u)->get(route('admin.deals-v2.index'))->assertNotFound();
        $this->actingAs($u)->getJson(route('admin.deals-v2.data'))->assertNotFound();
    }

    public function test_la_pagina_pinta_las_etiquetas_del_diseno(): void
    {
        $this->enableDealsV2();
        [$p] = $this->makePipeline('Ventas B2B', null, ['is_default' => true]);
        $this->makePipeline('Proyectos con visita técnica');

        $res = $this->actingAs($this->makeAdmin())->get(route('admin.deals-v2.index'))->assertOk();
        foreach (['Negocios', 'Nuevo negocio', 'Crear cotización', 'Ganado', 'Perdido', 'Etiquetas', 'Exportar',
            'Kanban', 'Lista', 'Pronóstico', 'Ventas', 'Pipeline', 'Buscar por nombre, folio o cliente…',
            'Míos', 'Estancados', 'Cierran este mes', 'Más filtros', 'Todos los responsables', 'Todas las etiquetas',
            'Cierre desde', 'Cierre hasta', 'Valor mín. (MXN)', 'Valor máx. (MXN)', 'Ventas B2B (predeterminado)',
            'Agrupar por etapa', 'Incluir ganados y perdidos', 'Embudo de conversión', 'Rendimiento por ejecutivo',
            'Motivo de pérdida', 'Selecciona un motivo…', 'Se fue con la competencia', 'Abrir ficha', 'Marcar ganado', 'Marcar perdido',
            'El negocio ya está cerrado; el resultado no se puede cambiar desde aquí.'] as $label) {
            $res->assertSee($label);
        }
        $res->assertSee('deals-list.js', false)->assertSee('deals-close.js', false)->assertSee('deals-list.css', false)
            ->assertSee('data-deals-list', false)
            ->assertSee('data-sap-action="new-deal"', false)
            ->assertSee('Ctrl+Shift+E', false)
            ->assertDontSee('Cambiar a tema oscuro');
    }

    public function test_un_rol_de_solo_lectura_no_ve_nuevo_ni_acciones_de_edicion(): void
    {
        $this->enableDealsV2();
        $this->makePipeline('Ventas B2B', null, ['is_default' => true]);
        $u = $this->userWith([['deals', 'view'], ['deals-v2', 'view']]);

        $res = $this->actingAs($u)->get(route('admin.deals-v2.index'))->assertOk();
        $res->assertDontSee('data-sap-action="new-deal"', false)
            ->assertDontSee('data-sap-action="won"', false)
            ->assertSee('"canEdit":false', false)
            ->assertSee('"canDelete":false', false);
    }

    public function test_deal_en_la_url_abre_el_panel(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline('Ventas B2B', null, ['is_default' => true]);
        $d = $this->makeDeal($p, $s[0]);

        $this->actingAs($this->makeAdmin())->get(route('admin.deals-v2.index', ['deal' => $d->id]))
            ->assertOk()->assertSee('"openDeal":' . $d->id, false)->assertSee('"pipelineId":' . $p->id, false);
    }

    public function test_datos_traen_pipelines_de_negocios_etapas_y_todos_los_negocios(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline('Ventas B2B', null, ['is_default' => true]);
        $s[1]->update(['wip_limit' => 3]);
        Pipeline::create(['name' => 'Embudo WhatsApp', 'channel' => 'whatsapp', 'is_default' => true, 'is_active' => true]);
        $tag = Tag::create(['name' => 'Caldera', 'color' => '#ea580c']);
        $open = $this->makeDeal($p, $s[1], ['amount' => 200000]);
        $open->tags()->attach($tag->id);
        $this->makeDeal($p, $s[3], ['closed_at' => now()]);
        $this->makeDeal($p, $s[4], ['closed_at' => now(), 'lost_reason' => 'Precio']);

        $res = $this->actingAs($this->makeAdmin())->getJson(route('admin.deals-v2.data'))->assertOk();
        $j = $res->json();

        $this->assertSame([$p->id], array_column($j['pipelines'], 'id'));
        $this->assertTrue($j['pipelines'][0]['is_default']);
        $this->assertSame($p->id, $j['pipeline']['id']);
        $this->assertCount(5, $j['stages']);
        $this->assertSame(3, $j['stages'][1]['wip_limit']);
        $this->assertSame(1, $j['stages'][1]['count']);
        $this->assertEquals(200000, $j['stages'][1]['total']);
        $this->assertEquals(100000, $j['stages'][1]['weighted']);
        $this->assertTrue($j['stages'][3]['is_won']);
        $this->assertCount(3, $j['deals']);
        $this->assertEqualsCanonicalizing(['open', 'won', 'lost'], array_column($j['deals'], 'status'));
        foreach (['id', 'folio', 'name', 'stage_id', 'probability', 'amount', 'weighted', 'status', 'owner', 'customer', 'days_in_stage', 'stalled', 'next_task', 'tags', 'urls'] as $k) {
            $this->assertArrayHasKey($k, $j['deals'][0]);
        }
        $this->assertSame('Caldera', collect($j['deals'])->firstWhere('id', $open->id)['tags'][0]['name']);
        $this->assertSame('Caldera', $j['tags'][0]['name']);
        $this->assertNotEmpty($j['owners']);
        $this->assertSame(14, $j['stalled_days']);
        $this->assertArrayHasKey('kpis', $j);
    }

    public function test_indicadores_ponderado_tasa_de_cierre_y_estancados(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline('Ventas B2B', null, ['is_default' => true]);
        $this->makeDeal($p, $s[0], ['amount' => 100000], now()->subDays(20)); // estancado (historial viejo)
        $this->makeDeal($p, $s[1], ['amount' => 200000], now()->subDays(3));
        $this->makeDeal($p, $s[1], ['amount' => 0]);                           // sin monto
        $this->makeDeal($p, $s[3], ['amount' => 50000, 'closed_at' => now()]);  // ganado este mes
        $this->makeDeal($p, $s[3], ['amount' => 70000, 'closed_at' => now()->subMonths(2)]);
        $this->makeDeal($p, $s[4], ['amount' => 30000, 'closed_at' => now(), 'lost_reason' => 'Precio']);

        $k = $this->actingAs($this->makeAdmin())->getJson(route('admin.deals-v2.data', ['pipeline_id' => $p->id]))->assertOk()->json('kpis');

        $this->assertSame(3, $k['open_count']);
        $this->assertSame(1, $k['open_without_amount']);
        $this->assertEquals(300000, $k['open_value']);
        $this->assertEquals(110000, $k['weighted']);
        $this->assertEquals(150000, $k['avg_ticket']);
        $this->assertEquals(50000, $k['won_month_amount']);
        $this->assertSame(1, $k['won_month_count']);
        $this->assertSame(2, $k['won_count']);
        $this->assertSame(1, $k['lost_count']);
        $this->assertSame(67, $k['win_rate']);
        $this->assertSame(1, $k['stalled_count']);
    }

    public function test_meta_del_mes_desde_metas_y_oculta_sin_meta(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline('Ventas B2B', null, ['is_default' => true]);
        $this->makeDeal($p, $s[3], ['amount' => 250000, 'closed_at' => now()]);
        $this->makeDeal($p, $s[1], ['amount' => 100000, 'expected_close_date' => now()->endOfMonth()->toDateString()]);
        $admin = $this->makeAdmin();

        $this->assertNull($this->actingAs($admin)->getJson(route('admin.deals-v2.data'))->json('goal'));

        Goal::create(['name' => 'Ventas del mes', 'metric_type' => 'deals_won_amount', 'target_value' => 1000000,
            'period_start' => now()->startOfMonth()->toDateString(), 'period_end' => now()->endOfMonth()->toDateString()]);

        $g = $this->actingAs($admin)->getJson(route('admin.deals-v2.data'))->json('goal');
        $this->assertEquals(1000000, $g['target']);
        $this->assertEquals(250000, $g['won']);
        $this->assertEquals(50000, $g['expected']);
        $this->assertSame(25, $g['percent']);
    }

    public function test_resumen_del_panel_trae_tareas_y_actividad(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline('Ventas B2B', null, ['is_default' => true]);
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $d = $this->makeDeal($p, $s[0]);
        app(DealService::class)->moveStage($d, $s[1], $admin);
        Task::create(['taskable_type' => \App\Models\Deal::class, 'taskable_id' => $d->id, 'title' => 'Llamar al cliente', 'status' => 'open', 'due_at' => now()->addDay()]);

        $j = $this->getJson(route('admin.deals-v2.summary', $d))->assertOk()->json();
        $this->assertSame($d->id, $j['deal']['id']);
        $this->assertSame('Llamar al cliente', $j['tasks'][0]['title']);
        $this->assertFalse($j['tasks'][0]['done']);
        $this->assertSame([], $j['quotes']);
        $texts = array_column($j['activity'], 'text');
        $this->assertContains('Prospecto → Propuesta', $texts);
        $this->assertContains('Negocio creado en «Prospecto»', $texts);
    }
}
