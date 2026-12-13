<?php

namespace Tests\Feature\PipelinesV2;

use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Services\Deals\PipelineDependencies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Pipelines v2 — diálogo Eliminar: dependencias (PipelineDependencies) y borrado definitivo con «Mover negocios a». */
class DeleteTest extends TestCase
{
    use RefreshDatabase;
    use PipelinesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableDealsV2();
    }

    public function test_dependencias_de_un_pipeline_con_negocios_predeterminado_y_automatizaciones(): void
    {
        [$p, $s] = $this->makePipeline('Ventas directas', null, ['is_default' => true]);
        $this->makeDeal($p, $s[0]);
        $this->makeDeal($p, $s[3]);
        $this->makeDeal($p, $s[1])->delete();
        $this->makeWorkflow($s[2]->id);
        $this->makeWorkflow(999999, 'Otra etapa');
        [$other] = $this->makePipeline('Proyectos de calderas');
        $this->chatPipeline();

        $d = $this->actingAs($this->makeAdmin())->getJson(route('admin.pipelines-v2.dependencies', $p->id))->assertOk()->json();

        $this->assertSame('Ventas directas', $d['label']);
        $this->assertSame('Ventas directas', $d['confirm']);
        $this->assertSame(3, $d['deals']);
        $this->assertSame(1, $d['trashed']);
        $this->assertSame(5, $d['stages']);
        $this->assertSame(1, $d['automations']);
        $this->assertTrue($d['is_default']);
        $this->assertFalse($d['can_delete']);
        $this->assertTrue($d['needs_target']);
        $this->assertCount(1, $d['blockers']);
        $this->assertStringContainsString('3 negocios en sus etapas', $d['blockers'][0]['label']);
        $this->assertStringContainsString('1 en la papelera', $d['blockers'][0]['label']);
        $keys = collect($d['warnings'])->pluck('key')->all();
        $this->assertSame(['default', 'stages', 'automations'], $keys);
        $this->assertSame('Es el pipeline predeterminado de Negocios: elige otro como predeterminado', $d['warnings'][0]['label']);
        $this->assertSame('Sus 5 etapas se borran junto con el pipeline', $d['warnings'][1]['label']);
        $this->assertSame([$other->id], collect($d['targets'])->pluck('id')->all(), 'destinos: mismo tipo, con etapas, sin él mismo');
    }

    public function test_pipeline_de_chats_cuenta_conversaciones_y_leads(): void
    {
        [$c, $cs] = $this->chatPipeline();
        $this->makeConversation($c, $cs[0]);
        DB::table('leads')->insert(['source' => 'whatsapp', 'status' => 'nuevo', 'pipeline_stage_id' => $cs[1]->id, 'created_at' => now(), 'updated_at' => now()]);

        $d = app(PipelineDependencies::class)->for($c);

        $this->assertSame(1, $d['conversations']);
        $this->assertSame(1, $d['leads']);
        $this->assertFalse($d['can_delete']);
        $this->assertStringContainsString('1 conversación', $d['blockers'][0]['label']);
        $this->assertContains('leads', collect($d['warnings'])->pluck('key')->all());
    }

    public function test_sin_dependencias_se_puede_borrar_escribiendo_el_nombre(): void
    {
        [$p, $s] = $this->makePipeline('Albercas temporada 2025', null, ['is_active' => false]);
        $u = $this->pipelineUser(['view', 'delete']);

        $d = $this->actingAs($u)->getJson(route('admin.pipelines-v2.dependencies', $p->id))->assertOk()->json();
        $this->assertTrue($d['can_delete']);
        $this->assertSame([], $d['blockers']);

        $this->actingAs($u)->deleteJson(route('admin.pipelines-v2.destroy', $p->id), ['confirm' => 'albercas'])
            ->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['confirm']]);
        $this->assertNotNull(Pipeline::find($p->id));

        $this->actingAs($u)->deleteJson(route('admin.pipelines-v2.destroy', $p->id), ['confirm' => 'Albercas temporada 2025'])
            ->assertOk()->assertJson(['ok' => true, 'deleted' => $p->id]);
        $this->assertNull(Pipeline::find($p->id));
        $this->assertSame(0, PipelineStage::where('pipeline_id', $p->id)->count());
    }

    public function test_con_negocios_sin_destino_se_bloquea_y_con_destino_los_mueve_con_historial(): void
    {
        [$p, $s] = $this->makePipeline('Ventas directas');
        $open = $this->makeDeal($p, $s[1]);
        $won = $this->makeDeal($p, $s[3]);
        $trashed = $this->makeDeal($p, $s[0]);
        $trashed->delete();
        [$t, $ts] = $this->makePipeline('Proyectos de calderas', [['Levantamiento', 15, null], ['Ingeniería', 35, null], ['Ganado', 100, 'won'], ['Perdido', 0, 'lost']]);
        $u = $this->pipelineUser(['view', 'delete']);

        $this->actingAs($u)->deleteJson(route('admin.pipelines-v2.destroy', $p->id), ['confirm' => 'Ventas directas'])
            ->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['target_id']]);
        $this->assertNotNull(Pipeline::find($p->id));

        [$chat] = $this->chatPipeline();
        $this->actingAs($u)->deleteJson(route('admin.pipelines-v2.destroy', $p->id), ['confirm' => 'Ventas directas', 'target_id' => $chat->id])
            ->assertStatus(422);

        $this->actingAs($u)->deleteJson(route('admin.pipelines-v2.destroy', $p->id), ['confirm' => 'Ventas directas', 'target_id' => $t->id])
            ->assertOk()->assertJson(['ok' => true, 'moved' => 3]);

        $this->assertNull(Pipeline::find($p->id));
        $this->assertSame($ts[0]->id, (int) $open->fresh()->pipeline_stage_id);
        $this->assertSame($t->id, (int) $open->fresh()->pipeline_id);
        $this->assertSame($ts[2]->id, (int) $won->fresh()->pipeline_stage_id, 'el ganado va a la etapa ganada del destino');
        $this->assertSame($t->id, (int) Deal::withTrashed()->find($trashed->id)->pipeline_id);
        $this->assertTrue(DealStageHistory::where('deal_id', $open->id)->where('to_stage_id', $ts[0]->id)->exists());
    }

    public function test_eliminar_requiere_permiso(): void
    {
        [$p] = $this->makePipeline();
        $this->actingAs($this->pipelineUser(['view', 'edit']))->deleteJson(route('admin.pipelines-v2.destroy', $p->id), ['confirm' => 'Ventas directas'])
            ->assertStatus(403);
    }
}
