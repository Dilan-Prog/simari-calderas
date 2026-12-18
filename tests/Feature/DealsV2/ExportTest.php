<?php

namespace Tests\Feature\DealsV2;

use App\Models\Setting;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Negocios v2 — panel «Exportar negocios»: alcance, columnas elegidas, CSV y XLSX. */
class ExportTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableDealsV2();
    }

    private function sheetRows($response): array
    {
        $file = $response->baseResponse->getFile()->getPathname();

        return IOFactory::load($file)->getActiveSheet()->toArray(null, false, false, false);
    }

    public function test_catalogo_de_columnas_con_grupos_del_diseno_y_extras(): void
    {
        [$p, $s] = $this->makePipeline();
        $this->makeDeal($p, $s[0]);
        $this->makeDeal($p, $s[3]);

        $res = $this->actingAs($this->makeAdmin())->getJson(route('admin.deals-v2.export.columns', ['filters' => ['status' => 'won']]));

        $res->assertOk()->assertJsonPath('counts.all', 2)->assertJsonPath('counts.filtered', 1);
        $groups = collect($res->json('groups'));
        $this->assertSame(['Negocio', 'Monto y cierre', 'Responsables'], $groups->pluck('label')->all());
        $cols = collect($res->json('columns'));
        $this->assertSame(['Folio', 'Nombre', 'Pipeline', 'Etapa', 'Estado', 'Origen'], $cols->where('group', 'negocio')->where('design', true)->pluck('label')->values()->all());
        $this->assertTrue($cols->firstWhere('id', 'folio')['default']);
        $this->assertFalse($cols->firstWhere('id', 'probability')['default']);
        foreach (['Probabilidad', 'Ponderado', 'Días en etapa', 'Motivo de pérdida', 'Etiquetas', 'Contacto', 'Correo', 'Teléfono', 'Creado', 'Cerrado'] as $extra) {
            $this->assertNotNull($cols->firstWhere('label', $extra), $extra);
        }
    }

    public function test_csv_con_columnas_elegidas_y_nombre_por_omision(): void
    {
        [$p, $s] = $this->makePipeline();
        $a = $this->makeDeal($p, $s[1], ['name' => 'Caldera Ñandú', 'amount' => 1500]);

        $res = $this->actingAs($this->makeAdmin())->post(route('admin.deals-v2.export'), [
            'scope' => 'todos', 'format' => 'csv', 'columns' => ['amount', 'folio', 'name', 'no_existe'],
        ]);

        $res->assertOk();
        $this->assertStringContainsString('negocios_' . now()->format('Y-m-d') . '.csv', $res->headers->get('Content-Disposition'));
        $rows = $this->sheetRows($res);
        $this->assertSame(['Folio', 'Nombre', 'Monto'], $rows[0], 'Orden del catálogo, sin columnas desconocidas');
        $this->assertSame($a->folio, $rows[1][0]);
        $this->assertSame('Caldera Ñandú', $rows[1][1]);
        $this->assertEquals(1500, $rows[1][2]);
    }

    public function test_xlsx_solo_seleccionados_con_extras(): void
    {
        [$p, $s] = $this->makePipeline();
        $a = $this->makeDeal($p, $s[1], ['amount' => 1000]);
        $this->makeDeal($p, $s[0]);
        $c = $this->makeDeal($p, $s[4], ['status' => 'lost', 'lost_reason' => 'Precio']);
        $tag = Tag::create(['name' => 'Calderas']);
        $a->tags()->attach($tag->id);

        $res = $this->actingAs($this->makeAdmin())->post(route('admin.deals-v2.export'), [
            'scope' => 'seleccionados', 'ids' => [$a->id, $c->id], 'format' => 'xlsx', 'filename' => 'Mi lista',
            'columns' => ['folio', 'status', 'probability', 'weighted', 'lost_reason', 'tags'],
        ]);

        $res->assertOk();
        $this->assertStringContainsString('mi_lista.xlsx', $res->headers->get('Content-Disposition'));
        $rows = $this->sheetRows($res);
        $this->assertCount(3, $rows);
        $this->assertSame(['Folio', 'Estado', 'Probabilidad', 'Motivo de pérdida', 'Etiquetas', 'Ponderado'], $rows[0], 'Orden del catálogo');
        $byFolio = collect(array_slice($rows, 1))->keyBy(0);
        $this->assertSame('Abierto', $byFolio[$a->folio][1]);
        $this->assertEquals(50, $byFolio[$a->folio][2]);
        $this->assertEquals(500, $byFolio[$a->folio][5]);
        $this->assertSame('Calderas', $byFolio[$a->folio][4]);
        $this->assertSame('Perdido', $byFolio[$c->folio][1]);
        $this->assertSame('Precio', $byFolio[$c->folio][3]);
    }

    public function test_filtrados_aplica_los_filtros_del_listado(): void
    {
        [$p, $s] = $this->makePipeline();
        [$p2, $s2] = $this->makePipeline('Proyectos');
        $this->makeDeal($p, $s[0], ['name' => 'Alfa', 'amount' => 100]);
        $b = $this->makeDeal($p, $s[1], ['name' => 'Beta', 'amount' => 5000]);
        $this->makeDeal($p, $s[3], ['name' => 'Beta ganado', 'amount' => 9000]);
        $this->makeDeal($p2, $s2[0], ['name' => 'Beta otro pipeline', 'amount' => 9000]);

        $res = $this->actingAs($this->makeAdmin())->post(route('admin.deals-v2.export'), [
            'scope' => 'filtrados', 'format' => 'csv', 'columns' => ['folio'],
            'filters' => ['pipeline_id' => $p->id, 'q' => 'Beta', 'min' => 1000],
        ]);

        $res->assertOk();
        $this->assertSame(['Folio', $b->folio], array_column($this->sheetRows($res), 0), 'Sin incluir cerrados, solo el pipeline y el texto');
    }

    public function test_seleccionados_sin_ids_y_sin_columnas_dan_422(): void
    {
        $this->actingAs($this->makeAdmin());
        $this->postJson(route('admin.deals-v2.export'), ['scope' => 'seleccionados', 'format' => 'csv', 'columns' => ['folio']])->assertStatus(422);
        $this->postJson(route('admin.deals-v2.export'), ['scope' => 'todos', 'format' => 'csv', 'columns' => []])->assertStatus(422);
        $this->postJson(route('admin.deals-v2.export'), ['scope' => 'todos', 'format' => 'pdf', 'columns' => ['folio']])->assertStatus(422);
    }

    public function test_el_panel_se_pinta_con_el_markup_del_diseno(): void
    {
        $this->actingAs($this->makeAdmin());
        $html = view('admin.deals-v2.partials.export-panel')->render();

        $this->assertStringContainsString('EXPORTAR COMO', $html);
        $this->assertStringContainsString('QUÉ EXPORTAR', $html);
        $this->assertStringContainsString('NOMBRE DEL ARCHIVO', $html);
        $this->assertStringContainsString(route('admin.deals-v2.export'), $html);
        $this->assertStringNotContainsString('Historial', $html, 'La pestaña Historial quedó diferida');
    }

    public function test_exportar_da_404_con_el_interruptor_apagado(): void
    {
        Setting::set('ui.sap_deals', '0');
        $this->resetSettingCache();

        $this->actingAs($this->makeAdmin())->postJson(route('admin.deals-v2.export'), ['scope' => 'todos', 'format' => 'csv', 'columns' => ['folio']])->assertNotFound();
    }
}
