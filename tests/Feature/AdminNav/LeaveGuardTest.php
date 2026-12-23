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

    /** La Bandeja de leads y sus submódulos abren en ventana desde cualquier pantalla; los demás módulos, solo desde un documento. */
    public function test_la_bandeja_de_leads_abre_siempre_en_ventana(): void
    {
        $nav = $this->js('sap-nav.js');
        $this->assertSame(1, preg_match('~var ALWAYS_WINDOW = /(.+)/;~', $nav, $m));
        foreach (['ventas.leads-inbox', 'ventas.leads-inbox.create', 'ventas.leads-inbox.entrada.view', 'ventas.leads-inbox.correo.edit', 'ventas.leads-inbox.quick-replies'] as $key) {
            $this->assertMatchesRegularExpression('/' . $m[1] . '/', $key);
        }
        foreach (['ventas.products', 'ventas.quotes.view', 'marketing.pool-calculator-leads'] as $key) {
            $this->assertDoesNotMatchRegularExpression('/' . $m[1] . '/', $key);
        }
        $this->assertStringContainsString('inDocument() || ALWAYS_WINDOW.test(key', $nav);
        // Dentro de la ventana la bandeja navega en la misma ventana; solo la Ficha del lead del Embudo sale a pantalla completa.
        $this->assertStringContainsString("!window.frameElement.hasAttribute('data-sap-embed-frame')", $this->js('leads-inbox.js'));
        $this->assertStringContainsString('if (leavesFrame()) window.top.location.href = url;', $this->js('leads-inbox.js'));
    }

    /** En Inicio no hay nada detrás: la bandeja abre a pantalla completa. «Elegir registro» comparte el lienzo, pero no es Inicio. */
    public function test_desde_inicio_vacio_abre_a_pantalla_completa(): void
    {
        $nav = $this->js('sap-nav.js');
        $this->assertStringContainsString("querySelector('main.sapnav-home:not(.sap-pick)')", $nav);
        $this->assertStringContainsString('onEmptyHome() || !(inDocument()', $nav);
        $this->assertStringContainsString('<main class="sapnav-home"', file_get_contents(resource_path('views/admin/nav/home.blade.php')));
        $this->assertStringContainsString('<main class="sapnav-home sap-pick"', file_get_contents(resource_path('views/admin/nav/pick.blade.php')));
    }

    public function test_cerrar_la_ventana_con_cambios_pregunta_primero(): void
    {
        $nav = $this->js('sap-nav.js');
        $this->assertStringContainsString('beforeClose: mayClose', $nav);
        $this->assertStringContainsString("{ label: 'Cerrar', primary: true, onClick: mayClose }", $nav);
        $shell = $this->js('sap-shell.js');
        foreach (["tryClose('x')", "tryClose('backdrop')", "tryClose('esc')"] as $way) {
            $this->assertStringContainsString($way, $shell);
        }
    }
}
