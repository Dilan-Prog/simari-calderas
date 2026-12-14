<?php

namespace Tests\Feature\Sap;

use Tests\TestCase;

/**
 * La hoja compartida (sap-grid.js): el editor en celda de las columnas de lista (enum) trae la lupa F4
 * de la capa SAP (SAP.f4.open con lista fija), con F4 / Alt+↓, sin quitar la escritura con autocompletado.
 */
class SapGridF4Test extends TestCase
{
    private function js(): string
    {
        return file_get_contents(public_path('js/admin/sap/sap-grid.js'));
    }

    public function test_editor_de_lista_abre_la_ayuda_f4_compartida(): void
    {
        $js = $this->js();
        $this->assertStringContainsString('Grid.prototype.openEnumHelp = function', $js);
        $this->assertMatchesRegularExpression('/SAP\.f4\.open\(\{\s*title:/', $js);
        $this->assertStringContainsString("lupa.className = 'sap-grid__lupa'", $js);
        // Teclas: F4 y Alt+↓ en la celda activa y dentro del editor.
        $this->assertStringContainsString("case 'F4': e.preventDefault(); this.openEditor(a, null, true); return;", $js);
        $this->assertStringContainsString("ev.key === 'F4' || (ev.altKey && ev.key === 'ArrowDown')", $js);
        // Mientras la ayuda está abierta, perder el foco no aplica el valor.
        $this->assertStringContainsString('!self.editor.f4Open) self.commitEditor(true)', $js);
    }

    public function test_compatible_sin_la_capa_f4_y_con_la_escritura_de_siempre(): void
    {
        $js = $this->js();
        // Sin SAP.f4 la hoja sigue funcionando con el input + datalist de antes.
        $this->assertStringContainsString("col.type === 'enum' && window.SAP && SAP.f4 && SAP.f4.open", $js);
        $this->assertStringContainsString("input.setAttribute('list', listId);", $js);
        // openEditor sigue aceptando (cell, initial); el tercer argumento es opcional.
        $this->assertStringContainsString('Grid.prototype.openEditor = function (cell, initial, help)', $js);
    }

    public function test_las_pantallas_con_hoja_cargan_la_capa_f4(): void
    {
        $page = file_get_contents(resource_path('views/components/sap/page.blade.php'));
        $this->assertStringContainsString('js/admin/sap/sap-f4.js', $page);
    }
}
