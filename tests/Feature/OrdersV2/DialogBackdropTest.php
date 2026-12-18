<?php

namespace Tests\Feature\OrdersV2;

use Tests\TestCase;

/**
 * Los diálogos de captura de Requisiciones no se cierran con un clic fuera: al aparecer un aviso de validación el
 * diálogo crece y el botón «Crear entrega» baja; el clic de reintento caía en el fondo, cerraba el diálogo y la
 * entrega no se guardaba (sin mensaje). Se cierran con Cancelar, × o Esc.
 */
class DialogBackdropTest extends TestCase
{
    public function test_dialogos_de_captura_no_se_cierran_con_clic_fuera(): void
    {
        $cases = [
            'orders-ver.js' => ["title: 'Crear entrega (parcial)'", "title: 'Rechazar requisición'", "title: 'Cambiar estado'"],
            'orders-list.js' => [": 'Cancelar requisición',"],
            'orders-actions.js' => ["title: 'Crear envío'", "title: 'Crear recolección'", "title: 'Generar cuenta por cobrar'"],
        ];
        foreach ($cases as $file => $titles) {
            $js = file_get_contents(public_path('js/admin/sap/' . $file));
            foreach ($titles as $title) {
                $at = strpos($js, $title);
                $this->assertNotFalse($at, "$file: $title");
                $open = strrpos(substr($js, 0, $at), 'SAP.dialog.open({');
                $this->assertNotFalse($open, "$file: $title");
                $this->assertStringContainsString('closeOnBackdrop: false', substr($js, $open, $at - $open), "$file: «{$title}» se cierra con clic fuera");
            }
        }
    }
}
