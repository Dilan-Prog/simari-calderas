<?php

namespace Tests\Feature\ClientsV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** Piezas compartidas de la capa SAP que agregó Clientes v2: tabla compacta, exportar tabla, F4 con url propia. */
class SharedSapPiecesTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    public function test_la_tabla_compacta_pinta_folio_como_enlace_chip_y_total_de_dinero(): void
    {
        $html = Blade::render('<x-sap.mini-table :table="$t" />', ['t' => [
            'id' => 'cot', 'title' => 'Cotizaciones', 'meta' => '2 en total',
            'columns' => [['label' => 'FECHA', 'type' => 'date'], ['label' => 'FOLIO'], ['label' => 'ESTADO'], ['label' => 'MONTO', 'right' => true, 'type' => 'money']],
            'rows' => [
                ['cells' => [['v' => '02 dic 2026', 'sort' => '2026-12-02'], ['v' => 'COT-2026-0418', 'mono' => true], ['v' => 'Enviada', 'chip' => 'info'], ['v' => '$1,000.00', 'n' => 1000]], 'url' => '/admin/cotizaciones/1'],
                ['cells' => ['01 dic 2026', ['v' => 'COT-2026-0417', 'mono' => true], ['v' => 'Aceptada', 'chip' => 'ok'], ['v' => '$500.50', 'n' => 500.5]], 'url' => null],
            ],
        ]]);

        $this->assertStringContainsString('<a class="sap-mt__a" href="/admin/cotizaciones/1"', $html);
        $this->assertStringContainsString('Enviada', $html);
        $this->assertStringContainsString('2 registros', $html);
        $this->assertStringContainsString('Monto total: <b class="sap-mt__num">$1,500.50</b>', $html);
        $this->assertStringContainsString('data-sort="2026-12-02"', $html);
    }

    public function test_sin_filas_dice_sin_registros_todavia(): void
    {
        $html = Blade::render('<x-sap.mini-table :table="$t" />', ['t' => ['id' => 'x', 'title' => 'Pagos', 'columns' => [['label' => 'FOLIO']], 'rows' => []]]);
        $this->assertStringContainsString('Sin registros todavía.', $html);
        $this->assertStringNotContainsString('data-mt="xlsx"', $html);
    }

    public function test_exportar_tabla_devuelve_xlsx(): void
    {
        $res = $this->actingAs($this->makeAdmin())->post(route('admin.sap.table-export'), [
            'title' => 'Cotizaciones', 'payload' => json_encode(['columns' => ['Folio', 'Monto'], 'rows' => [['COT-1', '$10.00']]]),
        ]);
        $res->assertOk();
        $this->assertStringContainsString('cotizaciones_', $res->headers->get('content-disposition'));
    }

    public function test_el_campo_f4_acepta_una_url_propia(): void
    {
        $html = Blade::render('<x-sap.f4-field name="tipo" label="Tipo de persona" entity="tipo" url="/admin/clientes-v2/f4/tipo" />');
        $this->assertStringContainsString('data-url="/admin/clientes-v2/f4/tipo"', $html);
    }

    public function test_f4_selects_solo_se_enciende_donde_la_pagina_lo_pide(): void
    {
        \App\Models\Setting::set(\App\Support\SapClientsUi::SETTING_KEY, '1');
        $this->actingAs($this->makeAdmin())->get(route('admin.clients-v2.index'))
            ->assertOk()->assertSee('<meta name="sap-f4-selects" content="1">', false);

        // Sin la opción, x-sap.page no pide lupa en los <select> (los demás módulos no cambian).
        $html = \Illuminate\Support\Facades\Blade::render('<x-sap.page title="X">contenido</x-sap.page>@stack(\'styles\')');
        $this->assertStringNotContainsString('sap-f4-selects', $html);
        $html = \Illuminate\Support\Facades\Blade::render('<x-sap.page :f4-selects="true" title="X">contenido</x-sap.page>@stack(\'styles\')');
        $this->assertStringContainsString('<meta name="sap-f4-selects" content="1">', $html);
    }
}
