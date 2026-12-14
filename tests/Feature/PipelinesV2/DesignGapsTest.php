<?php

namespace Tests\Feature\PipelinesV2;

use App\Http\Controllers\Backend\PipelinesV2\PipelineHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pipelines v2 — ajustes contra el diseño aprobado (VentasCRM-pipeline.dc.html): barras de Vista general,
 * Crear, Editar y Ver; pestañas de Crear; pie de la hoja; textos del diálogo Eliminar y fechas DD/MM/AAAA.
 */
class DesignGapsTest extends TestCase
{
    use RefreshDatabase;
    use PipelinesV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableDealsV2();
    }

    public function test_vista_general_plantillas_va_en_la_barra_entre_actualizar_e_imprimir(): void
    {
        $html = $this->actingAs($this->makeAdmin())->get(route('admin.pipelines-v2.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-sap-action="templates"', $html);
        $this->assertStringNotContainsString('data-templates', $html);
        $refresh = strpos($html, 'data-sap-action="refresh"');
        $tpl = strpos($html, 'data-sap-action="templates"');
        $print = strpos($html, 'data-sap-action="print"');
        $this->assertTrue($refresh < $tpl && $tpl < $print, 'orden: Actualizar · Plantillas · Imprimir');
        $this->assertStringContainsString('requisiciones…', $html);

        $this->actingAs($this->pipelineUser(['view']))->get(route('admin.pipelines-v2.index'))->assertOk()
            ->assertDontSee('data-sap-action="templates"', false);
    }

    public function test_pie_de_la_hoja_cuenta_filas_antes_de_los_filtros_de_columna(): void
    {
        $this->makePipeline('Ventas directas');
        $this->makePipeline('Proyectos de calderas');
        $d = $this->actingAs($this->makeAdmin())->getJson(route('admin.pipelines-v2.data', ['cf' => ['name' => 'calderas']]))->assertOk()->json();
        $this->assertSame(1, $d['total']);
        $this->assertSame(2, $d['totals']['base']);
    }

    public function test_barra_de_crear_con_las_acciones_que_no_aplican_en_gris(): void
    {
        $html = $this->actingAs($this->makeAdmin())->get(route('admin.pipelines-v2.create'))->assertOk()->getContent();
        foreach (['save', 'save-new', 'cancel', 'undo', 'redo', 'x-copy', 'x-delete', 'x-export', 'x-import', 'x-print'] as $id) {
            $this->assertStringContainsString('data-sap-action="' . $id . '"', $html, $id);
        }
        $this->assertStringNotContainsString('data-sap-action="templates"', $html);
        $this->assertStringContainsString('Exportar: no aplica en Crear', $html);
        // Las 6 pestañas del diseño también en Crear (Negocios vacía, Historial sin cambios).
        $this->assertStringContainsString('id="sap-tab-negocios"', $html);
        $this->assertStringContainsString('id="sap-tab-historial"', $html);
        $this->assertStringContainsString('Sin registros todavía.', $html);
        $this->assertStringContainsString('Sin cambios registrados todavía.', $html);
    }

    public function test_barra_de_editar_y_de_ver_como_el_diseno(): void
    {
        $admin = $this->makeAdmin();
        [$p] = $this->makePipeline('Ventas directas');

        $edit = $this->actingAs($admin)->get(route('admin.pipelines-v2.edit', $p->id))->assertOk()->getContent();
        foreach (['save', 'cancel', 'undo', 'redo', 'x-create', 'x-copy', 'x-delete', 'x-export', 'x-print'] as $id) {
            $this->assertStringContainsString('data-sap-action="' . $id . '"', $edit, $id);
        }
        foreach (['view', 'preview', 'search', 'more', 'flow'] as $id) {
            $this->assertStringNotContainsString('data-sap-action="' . $id . '"', $edit, $id);
        }

        $this->actingAs($admin)->get(route('admin.pipelines-v2.show', $p->id))->assertOk()
            ->assertSee('data-sap-action="more"', false)
            ->assertSee('data-sap-action="preview"', false)
            ->assertSee('Flujo de documentos')
            ->assertDontSee('data-sap-action="x-export"', false);
    }

    public function test_textos_del_dialogo_eliminar_y_validaciones_del_diseno(): void
    {
        $del = file_get_contents(public_path('js/admin/sap/pipelines-delete.js'));
        $this->assertStringContainsString('Conserva el registro, sus documentos y su historial. Se revierte cuando quieras.', $del);
        $this->assertStringContainsString('No tiene dependencias: no aparece en otros documentos.', $del);

        $ficha = file_get_contents(public_path('js/admin/sap/pipelines-ficha.js'));
        $this->assertStringNotContainsString("'Nombre del pipeline'", $ficha);
        $this->assertStringNotContainsString("'Al menos una etapa'", $ficha);
    }

    public function test_fechas_en_dd_mm_aaaa(): void
    {
        $this->assertSame('03/12/2026 10:42', PipelineHistory::dateLabel('2026-12-03 10:42:00'));

        $admin = $this->makeAdmin();
        [$p] = $this->makePipeline('Ventas directas');
        $this->actingAs($admin)->putJson(route('admin.pipelines-v2.update', $p->id), ['name' => 'Ventas B2B'])->assertOk();
        $html = $this->actingAs($admin)->get(route('admin.pipelines-v2.show', ['pipeline' => $p->id, 'tab' => 'historial']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#pvf-tl__who">\d{2}/\d{2}/\d{4} \d{2}:\d{2} · #', $html);
        $this->assertDoesNotMatchRegularExpression('#\d{2} (ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic) \d{4}#', $html);
    }
}
