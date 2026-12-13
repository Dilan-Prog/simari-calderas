<?php

namespace Tests\Feature\DealsV2;

use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Pipeline;
use App\Models\Task;
use App\Services\DealService;
use App\Services\PipelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Fase 0 de Negocios v2 (decisión D5): correcciones del servicio que comparten el panel clásico,
 * la vista nueva y la app móvil. Cada prueba fija un error que existía antes.
 */
class DealServiceFixesTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    private function svc(): DealService
    {
        return app(DealService::class);
    }

    public function test_mover_a_una_etapa_de_otro_pipeline_cambia_tambien_el_pipeline(): void
    {
        [$a, $sa] = $this->makePipeline('A');
        [$b, $sb] = $this->makePipeline('B');
        $deal = $this->makeDeal($a, $sa[0]);

        $this->svc()->moveStage($deal, $sb[1], null);

        $deal->refresh();
        $this->assertSame($b->id, $deal->pipeline_id);
        $this->assertSame($sb[1]->id, $deal->pipeline_stage_id);
    }

    public function test_sacar_un_negocio_de_ganado_lo_reabre(): void
    {
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $this->svc()->moveStage($deal, $s[3]);
        $this->assertSame('won', $deal->fresh()->status);
        $this->assertNotNull($deal->fresh()->closed_at);

        $this->svc()->moveStage($deal->fresh(), $s[1]);

        $deal->refresh();
        $this->assertSame('open', $deal->status);
        $this->assertNull($deal->closed_at);
    }

    public function test_cambiar_estado_al_editar_mueve_a_la_etapa_de_cierre_con_historial(): void
    {
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[1]);

        $this->svc()->update($deal, ['status' => 'lost', 'lost_reason' => 'Precio']);

        $deal->refresh();
        $this->assertSame('lost', $deal->status);
        $this->assertSame($s[4]->id, $deal->pipeline_stage_id);
        $this->assertSame('Precio', $deal->lost_reason);
        $this->assertTrue(DealStageHistory::where('deal_id', $deal->id)->where('to_stage_id', $s[4]->id)->exists());
    }

    public function test_reabrir_al_editar_regresa_a_la_primera_etapa_abierta(): void
    {
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[3]);

        $this->svc()->update($deal, ['status' => 'open']);

        $deal->refresh();
        $this->assertSame('open', $deal->status);
        $this->assertSame($s[0]->id, $deal->pipeline_stage_id);
    }

    public function test_cambiar_pipeline_al_editar_mueve_a_su_primera_etapa_con_historial(): void
    {
        [$a, $sa] = $this->makePipeline('A');
        [$b, $sb] = $this->makePipeline('B');
        $deal = $this->makeDeal($a, $sa[1]);

        $this->svc()->update($deal, ['pipeline_id' => $b->id]);

        $deal->refresh();
        $this->assertSame($b->id, $deal->pipeline_id);
        $this->assertSame($sb[0]->id, $deal->pipeline_stage_id);
        $this->assertSame(2, DealStageHistory::where('deal_id', $deal->id)->count());
    }

    public function test_editar_sin_cambiar_estado_ni_pipeline_no_escribe_historial(): void
    {
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[1]);

        $this->svc()->update($deal, ['pipeline_id' => $p->id, 'status' => 'open', 'name' => 'Otro nombre']);

        $this->assertSame(1, DealStageHistory::where('deal_id', $deal->id)->count());
        $this->assertSame('Otro nombre', $deal->fresh()->name);
    }

    public function test_campos_obligatorios_de_la_etapa_siguen_validandose(): void
    {
        [$p, $s] = $this->makePipeline();
        $s[2]->update(['required_fields' => ['expected_close_date']]);
        $deal = $this->makeDeal($p, $s[1]);

        $this->expectException(ValidationException::class);
        $this->svc()->moveStage($deal, $s[2]);
    }

    public function test_borrar_etapa_reasigna_con_historial_y_rechaza_destino_de_otro_pipeline(): void
    {
        [$p, $s] = $this->makePipeline();
        [, $other] = $this->makePipeline('Otro');
        $deal = $this->makeDeal($p, $s[1]);

        try {
            app(PipelineService::class)->deleteStage($s[1], $other[0]->id);
            $this->fail('Debió rechazar el destino de otro pipeline');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('mismo pipeline', $e->getMessage());
        }

        app(PipelineService::class)->deleteStage($s[1]->fresh(), $s[0]->id);

        $this->assertSame($s[0]->id, $deal->fresh()->pipeline_stage_id);
        $this->assertTrue(DealStageHistory::where('deal_id', $deal->id)->where('to_stage_id', $s[0]->id)->exists());
    }

    public function test_negocios_en_papelera_cuentan_al_borrar_una_etapa_y_se_reasignan(): void
    {
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[1]);
        $deal->delete();

        try {
            app(PipelineService::class)->deleteStage($s[1]);
            $this->fail('Debió pedir reasignar');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('papelera', $e->getMessage());
        }

        app(PipelineService::class)->deleteStage($s[1]->fresh(), $s[0]->id);
        $this->assertSame($s[0]->id, Deal::withTrashed()->find($deal->id)->pipeline_stage_id);
    }

    public function test_borrar_pipeline_reasigna_tambien_los_de_la_papelera(): void
    {
        [$a, $sa] = $this->makePipeline('A');
        [$b, $sb] = $this->makePipeline('B');
        $deal = $this->makeDeal($a, $sa[1]);
        $deal->delete();

        app(PipelineService::class)->deletePipeline($a, $b->id);

        $this->assertNull(Pipeline::find($a->id));
        $moved = Deal::withTrashed()->find($deal->id);
        $this->assertSame($b->id, $moved->pipeline_id);
        $this->assertSame($sb[0]->id, $moved->pipeline_stage_id);
    }

    public function test_solo_un_pipeline_predeterminado_por_canal(): void
    {
        $svc = app(PipelineService::class);
        $a = $svc->createPipeline(['name' => 'A', 'is_default' => true, 'stages' => [['name' => 'X', 'probability' => 10]]]);
        $b = $svc->createPipeline(['name' => 'B', 'is_default' => true, 'stages' => [['name' => 'Y', 'probability' => 10]]]);

        $this->assertFalse($a->fresh()->is_default);
        $this->assertTrue($b->fresh()->is_default);

        $svc->updatePipeline($a->fresh(), ['name' => 'A', 'is_default' => true]);
        $this->assertTrue($a->fresh()->is_default);
        $this->assertFalse($b->fresh()->is_default);
    }

    public function test_borrado_en_lote_deja_bitacora_y_quien_borro(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $d1 = $this->makeDeal($p, $s[0]);
        $d2 = $this->makeDeal($p, $s[0]);

        $this->actingAs($admin)->postJson(route('admin.deals.bulk-action'), ['ids' => [$d1->id, $d2->id], 'action' => 'delete'])->assertOk();

        $this->assertSoftDeleted('deals', ['id' => $d1->id]);
        $this->assertSame($admin->id, Deal::withTrashed()->find($d1->id)->deleted_by);
        $this->assertTrue(\App\Models\SystemLog::where('entity_type', 'deal')->where('entity_id', $d2->id)->where('action', 'deleted')->exists());
    }

    public function test_borrado_definitivo_desliga_las_tareas_del_negocio(): void
    {
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);
        $task = Task::create(['title' => 'Llamar', 'status' => 'open', 'taskable_type' => Deal::class, 'taskable_id' => $deal->id]);

        $deal->delete();
        $this->assertSame($deal->id, $task->fresh()->taskable_id, 'En la papelera la tarea sigue ligada (se puede restaurar)');

        $deal->forceDelete();
        $this->assertNull($task->fresh()->taskable_id);
    }
}
