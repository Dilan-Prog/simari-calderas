<?php

namespace Tests\Feature\PipelinesV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pipelines v2 — ayudas de valores F4 (tipo, tipo de cierre, campos obligatorios, pipelines destino, etapas y plantillas). */
class ValueHelpTest extends TestCase
{
    use RefreshDatabase;
    use PipelinesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableDealsV2();
    }

    private function f4(string $entity, array $q = [])
    {
        return $this->actingAs($this->pipelineUser(['view']))->getJson(route('admin.pipelines-v2.f4', array_merge(['entity' => $entity], $q)))->assertOk()->json();
    }

    public function test_catalogos_fijos(): void
    {
        $this->assertSame(['deals', 'whatsapp'], collect($this->f4('channels')['rows'])->pluck('id')->all());
        $this->assertSame(['Abierta', 'Ganada', 'Perdida'], collect($this->f4('kinds')['rows'])->pluck('label')->all());
        $fields = collect($this->f4('fields')['rows']);
        $this->assertSame(['amount', 'expected_close_date', 'owner_id', 'customer_id', 'source', 'contact_id'], $fields->pluck('id')->all());
        $this->assertSame('Monto', $fields->first()['label']);
    }

    public function test_pipelines_destino_mismo_tipo_con_etapas_sin_el_mismo(): void
    {
        [$a] = $this->makePipeline('A');
        [$b] = $this->makePipeline('B');
        $this->makePipeline('Sin etapas', []);
        $this->chatPipeline();

        $rows = collect($this->f4('pipelines', ['channel' => 'deals', 'exclude' => $a->id])['rows']);
        $this->assertSame([$b->id], $rows->pluck('id')->all());
    }

    public function test_etapas_de_un_pipeline_y_plantillas(): void
    {
        [$p, $s] = $this->makePipeline('A');
        $rows = collect($this->f4('stages', ['pipeline_id' => $p->id, 'exclude' => [$s[0]->id]])['rows']);
        $this->assertSame(['Propuesta', 'Negociación', 'Venta cerrada', 'Venta perdida'], $rows->pluck('label')->all());

        $tpl = collect($this->f4('templates')['rows']);
        $this->assertSame(['Ventas B2B clásico', 'Proyecto con visita técnica', 'Chats entrantes'], $tpl->pluck('label')->all());
        $this->assertSame(['ventas-b2b', 'proyecto-visita', 'chats-entrantes'], $tpl->pluck('id')->all());
        $this->assertSame(['ventas-b2b', 'proyecto-visita'], collect($this->f4('templates', ['channel' => 'deals'])['rows'])->pluck('id')->all());
    }

    public function test_entidad_desconocida_da_404(): void
    {
        $this->actingAs($this->makeAdmin())->getJson(route('admin.pipelines-v2.f4', ['entity' => 'usuarios']))->assertNotFound();
    }
}
