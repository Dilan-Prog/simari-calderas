<?php

namespace Tests\Feature\DealsV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Negocios v2 · huecos contra el diseño (VentasCRM-deals.dc.html, ficha en modo ver y Crear):
 * barra de la ficha en modo ver (Copiar, Guardar/Descartar grises, Buscar, «Más» con Exportar e Imprimir,
 * Vista previa, Flujo de documentos), «Copiar» → Crear con «(copia)», «+ Nueva cotización» siempre visible
 * y ningún «pedido» visible (se llama Requisición).
 */
class FichaDesignGapsTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    /** El interruptor ui.sap_deals vive en la caché estática de Setting: no dejarlo encendido para la clase siguiente. */
    protected function tearDown(): void
    {
        $this->resetSettingCache();
        parent::tearDown();
    }

    public function test_ver_trae_la_barra_del_diseno(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[1]);

        $html = $this->get('/admin/negocios-v2/' . $deal->id)->assertOk()->getContent();

        foreach (['create', 'edit', 'copy', 'save', 'discard', 'undo', 'redo', 'quote', 'task', 'won', 'lost', 'delete', 'search', 'refresh', 'more', 'preview', 'flow'] as $id) {
            $this->assertStringContainsString('data-sap-action="' . $id . '"', $html, "Falta la acción «{$id}» en Ver");
        }
        // Orden del diseño: Crear · Ver|Editar · Copiar · Guardar · Descartar … Eliminar · Buscar · Actualizar · Más · Vista previa · Flujo.
        $pos = fn ($id) => strpos($html, 'data-sap-action="' . $id . '"');
        $this->assertStringContainsString('Modo actual: ver', $html); // Ver|Editar, con Ver marcado
        $order = ['create', 'edit', 'copy', 'save', 'discard', 'undo', 'redo', 'delete', 'search', 'refresh', 'more', 'preview', 'flow'];
        for ($i = 1; $i < count($order); $i++) {
            $this->assertLessThan($pos($order[$i]), $pos($order[$i - 1]), $order[$i - 1] . ' debe ir antes que ' . $order[$i]);
        }
        $this->assertStringContainsString('/admin/negocios-v2/crear?copiar=' . $deal->id, $html);
        $this->assertStringContainsString('Exportar a Excel (.xlsx)', $html);
        $this->assertStringContainsString('Exportar a CSV', $html);
        $this->assertStringContainsString('Flujo de documentos: no aplica en Negocios (es para cotizaciones, requisiciones…)', $html);
        $this->assertStringContainsString('deal=' . $deal->id, $html); // Vista previa → tarjeta en el Kanban
        $this->assertStringContainsString('data-dv2-export', $html); // panel «Exportar negocios» para el menú Más
        $this->assertDoesNotMatchRegularExpression('/\bpedidos?\b/i', $this->pageText($html));
    }

    public function test_copiar_abre_crear_con_copia_abierta_en_la_primera_etapa(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[4], [
            'name' => 'Planta purificadora', 'amount' => 74250, 'source' => 'Sitio web', 'lost_reason' => 'Precio',
            'company_snapshot' => 'Purificadora Agua Clara', 'notes' => 'Nota interna',
        ]);

        $res = $this->get('/admin/negocios-v2/crear?copiar=' . $deal->id)->assertOk();

        $res->assertSee('Planta purificadora (copia)')
            ->assertSee('Purificadora Agua Clara')
            ->assertSee('Sitio web')
            ->assertSee('Nota interna')
            ->assertSee('Borrador sin guardar');
        $html = $res->getContent();
        $this->assertStringContainsString('"copyOf":' . json_encode($deal->folio . ' · Planta purificadora'), $html);
        // Estado Abierto y primera etapa abierta (no la de pérdida), sin motivo.
        $this->assertMatchesRegularExpression('/name="pipeline_stage_id"[^>]*value="' . $s[0]->id . '"|value="' . $s[0]->id . '"[^>]*name="pipeline_stage_id"/', $html);
        $this->assertMatchesRegularExpression('/name="status"[^>]*value="open"|value="open"[^>]*name="status"/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="lost_reason"[^>]*value="Precio"|value="Precio"[^>]*name="lost_reason"/', $html);
    }

    public function test_copiar_requiere_permiso_de_crear_y_un_id_inexistente_abre_crear_vacio(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->actingAs($this->userWith([['deals', 'view'], ['deals-v2', 'view']]));
        $this->get('/admin/negocios-v2/' . $deal->id)->assertOk()->assertDontSee('data-sap-action="copy"', false);
        $this->getJson('/admin/negocios-v2/crear?copiar=' . $deal->id)->assertForbidden();

        $this->actingAs($this->makeAdmin());
        $this->get('/admin/negocios-v2/crear?copiar=999999')->assertOk()->assertDontSee('(copia)');
    }

    public function test_crear_muestra_nueva_cotizacion_aunque_no_haya_negocio(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        $this->makePipeline();

        $html = $this->get('/admin/negocios-v2/crear')->assertOk()->getContent();

        $this->assertStringContainsString('data-mt-event="dv2-quote-unsaved"', $html);
        $this->assertStringContainsString('+ Nueva cotización', $html);
        $this->assertDoesNotMatchRegularExpression('/\bpedidos?\b/i', $this->pageText($html));
    }

    public function test_vista_general_sin_textos_de_pedido(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $this->makeDeal($p, $s[0]);

        $html = $this->get('/admin/negocios-v2?pipeline_id=' . $p->id)->assertOk()->getContent();
        // Solo el contenido de Negocios (el menú lateral compartido queda fuera de este alcance).
        $start = strpos($html, 'data-deals-list');
        $this->assertNotFalse($start);
        $this->assertDoesNotMatchRegularExpression('/\bpedidos?\b/i', strip_tags(substr($html, $start)));
    }

    /** Texto visible de la pantalla de Negocios (sin el menú lateral compartido, fuera de este alcance). */
    private function pageText(string $html): string
    {
        $start = strpos($html, 'data-sap-page');
        $this->assertNotFalse($start);

        return strip_tags(preg_replace('#<script\b.*?</script>#si', '', substr($html, $start)));
    }
}
