<?php

namespace Tests\Feature\PipelinesV2;

use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pipelines v2 — Ficha (Ver / Crear / Editar): páginas, alta con etapas, edición con reorden/alta/baja de etapas e Historial. */
class FichaTest extends TestCase
{
    use RefreshDatabase;
    use PipelinesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableDealsV2();
    }

    public function test_crear_ver_y_editar_se_pintan(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline('Ventas directas');
        $this->makeDeal($p, $s[1], ['name' => 'Suavizador para lavandería']);

        $this->actingAs($admin)->get(route('admin.pipelines-v2.create'))->assertOk()
            ->assertSee('Nuevo pipeline')
            ->assertSee('Datos generales')
            ->assertSee('Tipo de pipeline')
            ->assertSee('Pipeline predeterminado')
            ->assertSee('pipelines-ficha.js', false);

        $this->actingAs($admin)->get(route('admin.pipelines-v2.show', $p->id))->assertOk()
            ->assertSee('Ventas directas')
            ->assertSee('PIPELINE · NEGOCIOS')
            ->assertSee('Etapas')
            ->assertSee('Vista previa del embudo')
            ->assertSee('Validaciones')
            ->assertSee('Historial')
            ->assertSee('Negocios en curso')
            ->assertSee('Suavizador para lavandería')
            ->assertSee('Modo ver');

        $this->actingAs($admin)->get(route('admin.pipelines-v2.edit', $p->id))->assertOk()
            ->assertSee('Editando')
            ->assertSee('+ Agregar etapa')
            ->assertSee('Arrastra para reordenar');
    }

    public function test_crear_desde_plantilla_precarga_las_etapas(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.pipelines-v2.create', ['plantilla' => 'proyecto-visita']))->assertOk()
            ->assertSee('Visita técnica')
            ->assertSee('Adjudicado');
    }

    public function test_ficha_de_chats_y_aplicar_plantilla_y_copiar(): void
    {
        $admin = $this->makeAdmin();
        [$c, $cs] = $this->chatPipeline();
        $this->makeConversation($c, $cs[1]);
        $this->actingAs($admin)->get(route('admin.pipelines-v2.show', $c->id))->assertOk()
            ->assertSee('PIPELINE · CHATS')
            ->assertSee('Chats (Embudo de Venta)')
            ->assertSee('Conversaciones en curso');

        [$p, $s] = $this->makePipeline('Ventas directas');
        $this->actingAs($admin)->get(route('admin.pipelines-v2.edit', ['pipeline' => $p->id, 'plantilla' => 'ventas-b2b']))->assertOk()
            ->assertSee('Plantilla «Ventas B2B clásico» aplicada')
            ->assertSee('Calificado');

        $this->actingAs($admin)->get(route('admin.pipelines-v2.create', ['copiar' => $p->id]))->assertOk()
            ->assertSee('Copia de «Ventas directas»');
    }

    public function test_editar_requiere_permiso(): void
    {
        [$p] = $this->makePipeline();
        $this->actingAs($this->pipelineUser(['view']))->putJson(route('admin.pipelines-v2.update', $p->id), ['name' => 'X'])->assertStatus(403);
        $this->actingAs($this->pipelineUser(['view'], 'Otro'))->postJson(route('admin.pipelines-v2.store'), ['name' => 'X'])->assertStatus(403);
    }

    public function test_alta_con_etapas_y_campos_obligatorios(): void
    {
        $res = $this->actingAs($this->pipelineUser(['view', 'create']))->postJson(route('admin.pipelines-v2.store'), [
            'name' => 'Proyectos de calderas',
            'channel' => 'deals',
            'is_default' => true,
            'is_active' => true,
            'stages' => [
                $this->stage('Levantamiento', 15),
                $this->stage('Ingeniería', 35, 'open', 5, ['amount', 'customer_id']),
                $this->stage('Ganado', 100, 'won'),
                $this->stage('Perdido', 0, 'lost'),
            ],
        ])->assertOk()->json();

        $p = Pipeline::with('stages')->findOrFail($res['id']);
        $this->assertSame('Proyectos de calderas', $p->name);
        $this->assertTrue($p->is_default);
        $this->assertSame(['Levantamiento', 'Ingeniería', 'Ganado', 'Perdido'], $p->stages->pluck('name')->all());
        $this->assertSame(5, (int) $p->stages[1]->wip_limit);
        $this->assertSame(['amount', 'customer_id'], $p->stages[1]->required_fields);
        $this->assertTrue($p->stages[2]->is_won);
        $this->assertTrue($p->stages[3]->is_lost);
        $this->assertStringContainsString('/pipelines-v2/' . $p->id, $res['url']);
    }

    public function test_nombre_obligatorio_y_unico_con_los_mensajes_del_diseno(): void
    {
        $this->makePipeline('Servicio y mantenimiento');
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->postJson(route('admin.pipelines-v2.store'), ['name' => '  ', 'stages' => [$this->stage('Nuevo', 10)]])
            ->assertStatus(422)->assertJsonPath('errors.name.0', 'El nombre es obligatorio.');

        $this->actingAs($admin)->postJson(route('admin.pipelines-v2.store'), ['name' => 'servicio y mantenimiento', 'stages' => [$this->stage('Nuevo', 10)]])
            ->assertStatus(422)->assertJsonPath('errors.name.0', 'Ya existe un pipeline con ese nombre.')
            ->assertJsonStructure(['message', 'errors']);
    }

    public function test_validaciones_de_etapa_con_los_mensajes_del_diseno(): void
    {
        $res = $this->actingAs($this->makeAdmin())->postJson(route('admin.pipelines-v2.store'), [
            'name' => 'Nuevo',
            'stages' => [
                ['name' => '', 'probability' => 10, 'kind' => 'open'],
                ['name' => 'B', 'probability' => 140, 'kind' => 'open'],
                ['name' => 'C', 'probability' => 10, 'kind' => 'open', 'wip_limit' => 0],
                ['name' => 'D', 'probability' => 10, 'kind' => 'open', 'required_fields' => ['password']],
            ],
        ])->assertStatus(422)->json('errors');

        $this->assertSame('La etapa necesita nombre.', $res['stages.0.name'][0]);
        $this->assertSame('La probabilidad debe estar entre 0 y 100 %.', $res['stages.1.probability'][0]);
        $this->assertSame('El límite WIP debe ser un número mayor que 0 o quedar vacío.', $res['stages.2.wip_limit'][0]);
        $this->assertArrayHasKey('stages.3.required_fields.0', $res);
    }

    public function test_editar_reordena_agrega_y_quita_etapas_y_el_tipo_no_cambia(): void
    {
        [$p, $s] = $this->makePipeline('Ventas directas');
        // Quita «Propuesta» (sin negocios), sube «Negociación» al primer lugar, agrega «Visita técnica».
        $this->actingAs($this->pipelineUser(['view', 'edit']))->putJson(route('admin.pipelines-v2.update', $p->id), [
            'name' => 'Ventas directas B2B',
            'channel' => 'whatsapp',
            'is_default' => false,
            'is_active' => true,
            'stages' => [
                $this->stage('Negociación', 80, 'open', 8, ['amount'], $s[2]->id),
                $this->stage('Prospecto', 10, 'open', null, [], $s[0]->id),
                $this->stage('Visita técnica', 40),
                $this->stage('Venta cerrada', 100, 'won', null, [], $s[3]->id),
                $this->stage('Venta perdida', 0, 'lost', null, [], $s[4]->id),
            ],
            'removed' => [['id' => $s[1]->id]],
        ])->assertOk()->assertJson(['ok' => true]);

        $p->refresh();
        $this->assertSame('Ventas directas B2B', $p->name);
        $this->assertSame('deals', $p->channel, 'el tipo es inmutable');
        $this->assertSame(['Negociación', 'Prospecto', 'Visita técnica', 'Venta cerrada', 'Venta perdida'], $p->stages()->pluck('name')->all());
        $this->assertSame(80, (int) $s[2]->fresh()->probability);
        $this->assertSame(['amount'], $s[2]->fresh()->required_fields);
        $this->assertNull(PipelineStage::find($s[1]->id));
    }

    public function test_quitar_una_etapa_con_negocios_pide_destino_y_con_destino_los_mueve_con_historial(): void
    {
        [$p, $s] = $this->makePipeline('Ventas directas');
        $deal = $this->makeDeal($p, $s[1]);
        $trashed = $this->makeDeal($p, $s[1], ['name' => 'En papelera']);
        $trashed->delete();
        $u = $this->pipelineUser(['view', 'edit']);
        $kept = [
            $this->stage('Prospecto', 10, 'open', null, [], $s[0]->id),
            $this->stage('Negociación', 75, 'open', null, [], $s[2]->id),
            $this->stage('Venta cerrada', 100, 'won', null, [], $s[3]->id),
            $this->stage('Venta perdida', 0, 'lost', null, [], $s[4]->id),
        ];

        $err = $this->actingAs($u)->putJson(route('admin.pipelines-v2.update', $p->id), ['name' => 'Ventas directas', 'stages' => $kept, 'removed' => [['id' => $s[1]->id]]])
            ->assertStatus(422)->json();
        $this->assertStringContainsString('Propuesta', $err['errors']['removed.0.target_id'][0]);
        $this->assertNotNull(PipelineStage::find($s[1]->id), 'no se borra nada');

        // Destino de otro pipeline: no vale.
        [$other, $os] = $this->makePipeline('Otro');
        $this->actingAs($u)->putJson(route('admin.pipelines-v2.update', $p->id), ['name' => 'Ventas directas', 'stages' => $kept, 'removed' => [['id' => $s[1]->id, 'target_id' => $os[0]->id]]])
            ->assertStatus(422);

        $this->actingAs($u)->putJson(route('admin.pipelines-v2.update', $p->id), ['name' => 'Ventas directas', 'stages' => $kept, 'removed' => [['id' => $s[1]->id, 'target_id' => $s[2]->id]]])
            ->assertOk();

        $this->assertNull(PipelineStage::find($s[1]->id));
        $this->assertSame($s[2]->id, (int) $deal->fresh()->pipeline_stage_id);
        $this->assertSame($s[2]->id, (int) Deal::withTrashed()->find($trashed->id)->pipeline_stage_id);
        $this->assertTrue(DealStageHistory::where('deal_id', $deal->id)->where('to_stage_id', $s[2]->id)->exists());
    }

    public function test_un_solo_predeterminado_por_canal_al_guardar(): void
    {
        [$a] = $this->makePipeline('A', null, ['is_default' => true]);
        [$b, $s] = $this->makePipeline('B');
        $this->actingAs($this->makeAdmin())->putJson(route('admin.pipelines-v2.update', $b->id), ['name' => 'B', 'is_default' => true, 'is_active' => true])->assertOk();
        $this->assertFalse($a->fresh()->is_default);
        $this->assertTrue($b->fresh()->is_default);
        $this->assertCount(5, $b->stages()->get(), 'sin «stages» no se tocan las etapas');
    }

    public function test_historial_del_pipeline_y_sus_etapas(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $res = $this->postJson(route('admin.pipelines-v2.store'), ['name' => 'Servicio', 'stages' => [$this->stage('Solicitud', 20), $this->stage('Cerrado', 100, 'won')]])->assertOk()->json();
        $p = Pipeline::with('stages')->findOrFail($res['id']);
        $this->putJson(route('admin.pipelines-v2.update', $p->id), ['name' => 'Servicio y mantenimiento', 'stages' => [
            $this->stage('Solicitud', 25, 'open', null, [], $p->stages[0]->id),
            $this->stage('Cerrado', 100, 'won', null, [], $p->stages[1]->id),
        ]])->assertOk();

        $items = $this->getJson(route('admin.pipelines-v2.history', $p->id))->assertOk()->json('items');
        $what = collect($items)->pluck('what')->implode(' | ');
        $this->assertStringContainsString('Creó el pipeline', $what);
        $this->assertStringContainsString('Agregó la etapa «Solicitud»', $what);
        $this->assertStringContainsString('Cambió el nombre a «Servicio y mantenimiento»', $what);
        $this->assertStringContainsString('Cambió la probabilidad de «Solicitud» a 25 %', $what);
        $this->assertSame('Mariana Reyes', $items[0]['who']);
        $this->assertNotEmpty($items[0]['when']);
    }
}
