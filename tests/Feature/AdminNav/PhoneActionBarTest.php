<?php

namespace Tests\Feature\AdminNav;

use Tests\TestCase;

/**
 * Barra de acciones en celular (diseño aprobado «Barra SAP y Ficha»): a 640 px o menos solo quedan Crear,
 * Editar y Buscar (y Guardar al editar); el resto va al menú «Más» que arma sap-shell a partir de los
 * data-sap-action de la barra, en todas las pantallas v2 sin tocar cada módulo. Los mensajes de la barra
 * de estado salen como aviso. Sin entorno de JS en el proyecto, se revisa el código compartido.
 */
class PhoneActionBarTest extends TestCase
{
    private function asset(string $path): string
    {
        return file_get_contents(public_path($path));
    }

    private function phoneBlock(): string
    {
        $css = $this->asset('css/admin/sap/sap.css');
        $this->assertSame(1, preg_match('~/\* Celular: barra de acciones.*?\n@media \(max-width: 640px\) \{(.*?)\n\}~s', $css, $m), 'Falta el bloque de celular de la barra de acciones');

        return $m[1];
    }

    public function test_en_celular_solo_quedan_crear_editar_buscar_y_guardar(): void
    {
        $block = $this->phoneBlock();
        foreach (['create', 'edit', 'search', 'save'] as $id) {
            $this->assertStringContainsString(':not([data-sap-action="' . $id . '"])', $block);
        }
        $this->assertStringContainsString('[data-sap-action="save"]:disabled { display: none; }', $block);
        $this->assertStringContainsString('.sap-actionbar .sap-more { display: inline-flex;', $block);
        $this->assertStringContainsString('.sap-statusbar { display: none; }', $block);
        // Fuera del bloque «Más» está oculto: a 1440 px la barra no cambia.
        $this->assertStringContainsString(".sap-actionbar .sap-more { display: none; }\n", $this->asset('css/admin/sap/sap.css'));
    }

    public function test_el_shell_arma_mas_desde_la_barra_y_manda_el_estado_a_aviso(): void
    {
        $js = $this->asset('js/admin/sap/sap-shell.js');
        $this->assertStringContainsString("matchMedia('(max-width: 640px)')", $js);
        $this->assertStringContainsString('function mountMore()', $js);
        $this->assertStringContainsString("bar.querySelectorAll('[data-sap-action]')", $js);   // genérico: por ids de acción
        $this->assertStringContainsString("b.closest('[hidden]')", $js);                         // lo oculto a propósito no aparece
        $this->assertStringContainsString("runAction(b.getAttribute('data-sap-action'), it[0])", $js); // submenús aplanados
        $this->assertMatchesRegularExpression('~isPhone\(\) && message && message !== bar\.getAttribute\(\'data-hint\'\).*SAP\.toast\(message~s', $js);
        $this->assertMatchesRegularExpression('~function init\(\) \{\s*mountMore\(\);~', $js);
    }
}
