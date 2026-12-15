<?php

namespace Tests\Feature\DealsV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Negocios v2 — regresiones de la prueba E2E en 8190:
 *  - «Exportar» y «Eliminar» de la Vista general (y «Eliminar definitivamente» de la Papelera) no abrían: sus scripts
 *    se empujan desde parciales, que se dibujan antes que <x-sap.page>, así que cargan antes que sap-shell.js y
 *    salían con window.SAP sin definir. Ahora esperan a DOMContentLoaded.
 *  - Doble clic en la ayuda F4 no elegía: el primer clic redibuja las filas y el navegador no dispara «dblclick».
 */
class ScriptBootTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    private function js(string $file): string
    {
        return file_get_contents(public_path('js/admin/sap/' . $file));
    }

    public function test_export_y_delete_cargan_antes_que_sap_shell_y_esperan_a_que_exista(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();

        $html = $this->get('/admin/negocios-v2?pipeline_id=' . $p->id)->assertOk()->getContent();
        $shell = strpos($html, 'js/admin/sap/sap-shell.js');
        $this->assertNotFalse($shell);
        foreach (['deals-export.js', 'deals-delete.js'] as $f) {
            $at = strpos($html, 'js/admin/sap/' . $f);
            $this->assertNotFalse($at, $f);
            $this->assertLessThan($shell, $at, $f . ' se carga antes que sap-shell.js: por eso debe diferir su arranque');

            $js = $this->js($f);
            $this->assertStringContainsString('function boot()', $js, $f);
            $this->assertStringContainsString("if (window.SAP || document.readyState !== 'loading') boot(); else document.addEventListener('DOMContentLoaded', boot);", $js, $f);
        }
        $this->assertStringContainsString('window.DealsV2.openExport = open;', $this->js('deals-export.js'));
        $this->assertStringContainsString('window.DealsV2.openPurge = openPurge;', $this->js('deals-delete.js'));
    }

    public function test_f4_reconoce_el_doble_clic_aunque_el_primer_clic_redibuje_las_filas(): void
    {
        $js = $this->js('sap-f4.js');
        $this->assertStringContainsString('var again = lastClick && lastClick.i === i && now - lastClick.t < 450;', $js);
        $this->assertStringContainsString("if (again || e.detail >= 2) { lastClick = null; if (choose()) handle.close('select'); return; }", $js);
        // El dblclick nativo se conserva (filas que no se redibujan).
        $this->assertStringContainsString("body.addEventListener('dblclick'", $js);
    }
}
