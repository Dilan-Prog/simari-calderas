<?php

namespace Tests\Feature\PayablesV2;

use Tests\TestCase;

/** Todo <select> del listado de Cuentas por pagar v2 (vista, panel y diálogos del JS) abre la ayuda F4 (data-f4). */
class ListF4SelectsTest extends TestCase
{
    public function test_no_plain_selects_in_payables_v2_list(): void
    {
        $files = array_merge(
            [resource_path('views/admin/payables-v2/index.blade.php')],
            glob(resource_path('views/admin/payables-v2/{list,partials}/*.blade.php'), GLOB_BRACE) ?: [],
            [public_path('js/admin/sap/payables-list.js'), public_path('js/admin/sap/payables-delete.js')],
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
    }
}
