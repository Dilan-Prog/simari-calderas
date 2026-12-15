<?php

namespace Tests\Feature\PaymentsV2;

use Tests\TestCase;

/** Todo <select> de Pagos v2 (vistas y JS) abre la ayuda F4 (data-f4); las fechas usan el calendario SAP. */
class F4SelectsTest extends TestCase
{
    public function test_no_plain_selects_and_sap_dates(): void
    {
        $files = array_merge(
            glob(resource_path('views/admin/payments-v2/{,ficha/}*.blade.php'), GLOB_BRACE) ?: [],
            [resource_path('views/admin/payables-v2/ficha/_field.blade.php')],
            [public_path('js/admin/sap/payments-list.js'), public_path('js/admin/sap/payments-delete.js'), public_path('js/admin/sap/payments-ficha.js')],
        );
        $plain = [];
        foreach ($files as $file) {
            $this->assertFileExists($file);
            preg_match_all('/<select\b[^>]*>/i', file_get_contents($file), $m);
            foreach ($m[0] as $tag) {
                if (! preg_match('/\sdata-f4(\s|>|=)/', $tag)) {
                    $plain[] = basename($file) . ': ' . $tag;
                }
            }
        }
        $this->assertSame([], $plain, 'Selects sin ayuda F4');
        $ficha = file_get_contents(resource_path('views/admin/payments-v2/ficha/show.blade.php'));
        $this->assertStringContainsString("'fid' => 'payment_date', 'label' => 'Fecha de pago', 'type' => 'date'", $ficha);
        $this->assertStringContainsString('data-sap-date', file_get_contents(resource_path('views/admin/payables-v2/ficha/_field.blade.php')));
    }
}
