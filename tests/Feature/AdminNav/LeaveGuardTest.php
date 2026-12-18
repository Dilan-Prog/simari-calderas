<?php

namespace Tests\Feature\AdminNav;

use Tests\TestCase;

/**
 * Salir con cambios sin guardar usa el modal de la app, no el aviso nativo del navegador:
 * sap-shell intercepta los enlaces que sacan de la pantalla, sap-nav (Directorios, buscador, recientes) y
 * la barra estándar pasan por SAP.navigate / SAP.confirmLeave. Sin entorno de JS en el proyecto, se revisa el código.
 */
class LeaveGuardTest extends TestCase
{
    private function js(string $file): string
    {
        return file_get_contents(public_path('js/admin/sap/' . $file));
    }

    public function test_el_shell_intercepta_enlaces_y_ofrece_el_modal_propio(): void
    {
        $js = $this->js('sap-shell.js');
        $this->assertStringContainsString('SAP.confirmLeave = function', $js);
        $this->assertStringContainsString("label: 'Seguir editando'", $js);
        $this->assertStringContainsString("label: 'Salir sin guardar', primary: true, danger: true", $js);
        $this->assertStringContainsString("e.target.closest('a[href]')", $js);
        $this->assertStringContainsString('SAP.isLeavingLink', $js);
        $this->assertStringContainsString('onLeave: function', $js);
        // Confirmar la salida apaga «sucio» antes de navegar: el beforeunload nativo ya no se dispara.
        $this->assertMatchesRegularExpression('/SAP\.dirty\.set\(false\); go0\(\);/', $js);
        // F5 / Ctrl+R con cambios sin guardar: el diálogo propio, no el aviso del navegador.
        $this->assertStringContainsString('navigate(window.location.href, { reload: true })', $js);
        // beforeunload sigue como respaldo para cerrar pestaña / recargar.
        $this->assertStringContainsString("addEventListener('beforeunload'", $js);
    }

    public function test_directorios_y_la_barra_no_navegan_directo(): void
    {
        $nav = $this->js('sap-nav.js');
        $this->assertStringContainsString('window.SAP.navigate(url)', $nav);
        $this->assertDoesNotMatchRegularExpression('/closeAll\(\);\s*window\.location\.href/', $nav);

        $stb = $this->js('sap-stb.js');
        $this->assertStringContainsString('SAP.confirmLeave(custom)', $stb);
    }
}
