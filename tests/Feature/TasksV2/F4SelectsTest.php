<?php

namespace Tests\Feature\TasksV2;

use Tests\TestCase;

/**
 * Todo <select> de Negocios, Pipelines y Tareas v2 abre la ayuda F4 (data-sap-f4-select),
 * en las vistas y en los diálogos que arma el JS; la capa carga sap-f4-select.js.
 */
class F4SelectsTest extends TestCase
{
    public function test_no_plain_selects_in_deals_pipelines_and_tasks_v2(): void
    {
        $files = array_merge(
            glob(resource_path('views/admin/{deals-v2,pipelines-v2,tasks-v2}/**/*.blade.php'), GLOB_BRACE) ?: [],
            glob(resource_path('views/admin/{deals-v2,pipelines-v2,tasks-v2}/*.blade.php'), GLOB_BRACE) ?: [],
            glob(public_path('js/admin/sap/{deals,pipelines,tasks}-*.js'), GLOB_BRACE) ?: [],
        );
        $this->assertNotEmpty($files);

        $plain = [];
        foreach ($files as $file) {
            preg_match_all('/<select\b[^>]*>/i', file_get_contents($file), $m);
            foreach ($m[0] as $tag) {
                if (! str_contains($tag, 'data-sap-f4-select')) {
                    $plain[] = basename($file) . ': ' . $tag;
                }
            }
        }
        $this->assertSame([], $plain, 'Selects sin ayuda F4');
    }

    public function test_sap_page_loads_the_select_helper(): void
    {
        $page = file_get_contents(resource_path('views/components/sap/page.blade.php'));
        $this->assertStringContainsString('js/admin/sap/sap-f4-select.js', $page);
        $this->assertFileExists(public_path('js/admin/sap/sap-f4-select.js'));
    }
}
