<?php

namespace Tests\Feature\DealsV2;

use App\Models\Quote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Negocios v2 · fechas con la capa SAP compartida: toda fecha mostrada se lee DD/MM/AAAA (SapDate / SAP.date) y todo
 * campo de fecha es el campo SAP con calendario (data-sap-date → sap-datepicker.js; envía aaaa-mm-dd).
 */
class DatesTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    /** El interruptor ui.sap_deals vive en la caché estática de Setting: no dejarlo encendido para la clase siguiente. */
    protected function tearDown(): void
    {
        $this->resetSettingCache();
        parent::tearDown();
    }

    private const OLD_MONTHS = '/\b\d{1,2} (ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic) \d{4}\b/';

    public function test_ficha_ver_muestra_fechas_dd_mm_aaaa(): void
    {
        $this->enableDealsV2();
        $this->actingAs($admin = $this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[1], ['expected_close_date' => '2027-01-15']);
        $q = Quote::create([
            'quote_number' => 'COT-2026-0418', 'status' => 'sent', 'created_by_user_id' => $admin->id,
            'guest_name' => 'Carlos', 'guest_email' => 'carlos@example.com', 'total' => 1000, 'currency' => 'MXN',
        ]);
        $q->forceFill(['created_at' => '2026-12-02 10:00:00'])->save();
        $deal->quotes()->attach($q->id);
        $this->postJson('/admin/negocios-v2/' . $deal->id . '/tareas', ['title' => 'Visita técnica', 'due_date' => '2027-02-12', 'due_time' => '16:00'])->assertCreated();

        $html = $this->get('/admin/negocios-v2/' . $deal->id)->assertOk()->getContent();

        $this->assertStringContainsString('Cierre estimado <b id="dv2fHClose">15/01/2027</b>', $html);
        $this->assertMatchesRegularExpression('/id="fld-close"[^>]*value="15\/01\/2027"/', $html); // campo de solo lectura
        $this->assertStringContainsString('12/02/2027 16:00', $html); // tarea: «fecha · responsable»
        $this->assertStringContainsString('02/12/2026', $html); // cotización ligada
        $this->assertMatchesRegularExpression('/\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}/', $html); // actividad
        $this->assertDoesNotMatchRegularExpression(self::OLD_MONTHS, strip_tags($html));
    }

    public function test_crear_y_editar_usan_el_campo_de_fecha_sap(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0], ['expected_close_date' => '2027-01-15']);

        foreach (['/admin/negocios-v2/crear', '/admin/negocios-v2/' . $deal->id . '/editar'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<input id="fld-close" name="expected_close_date"[^>]*type="date"[^>]*data-sap-date data-title="Fecha estimada de cierre"/s', $html, $url);
            $this->assertStringContainsString('js/admin/sap/sap-datepicker.js', $html, $url);
        }
        // Editar: el value oculto sigue en aaaa-mm-dd (el controlador no cambia).
        $this->assertMatchesRegularExpression('/name="expected_close_date"[^>]*value="2027-01-15"/s', $html);
        $this->putJson('/admin/negocios-v2/' . $deal->id, [
            'pipeline_id' => $p->id, 'name' => 'Caldera', 'company_snapshot' => 'X', 'expected_close_date' => '2027-03-31',
        ])->assertOk();
        $this->assertSame('2027-03-31', $deal->fresh()->expected_close_date->toDateString());
    }

    public function test_vista_general_y_dialogo_de_tarea_marcan_sus_fechas_y_el_js_formatea_con_sap_date(): void
    {
        $this->enableDealsV2();
        $this->actingAs($this->makeAdmin());
        [$p] = $this->makePipeline();

        $html = $this->get('/admin/negocios-v2?pipeline_id=' . $p->id)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-fl="from" data-sap-date data-title="Cierre desde"/', $html);
        $this->assertMatchesRegularExpression('/data-fl="to" data-sap-date data-title="Cierre hasta"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input type="date"(?![^>]*data-sap-date)/', $html);

        $js = fn ($f) => file_get_contents(public_path('js/admin/sap/' . $f));
        $this->assertStringContainsString('id="dv2tDate" aria-label="Fecha de vencimiento" data-sap-date', $js('deals-task.js'));
        $this->assertStringContainsString('SAP.date.check(wrap)', $js('deals-task.js'));
        $this->assertStringContainsString('SAP.date.check(form)', $js('deals-ficha.js'));
        foreach (['deals-ficha.js', 'deals-trash.js'] as $f) {
            $this->assertStringNotContainsString("'ene', 'feb'", $js($f), $f . ' ya no arma «02 dic 2026»');
        }
        foreach (['deals-list.js', 'deals-ficha.js', 'deals-trash.js'] as $f) {
            $this->assertStringContainsString('SAP.date.format', $js($f), $f);
        }
    }

    public function test_exportar_escribe_fechas_dd_mm_aaaa(): void
    {
        $this->enableDealsV2();
        [$p, $s] = $this->makePipeline();
        $this->makeDeal($p, $s[0], ['expected_close_date' => '2027-01-15']);

        $res = $this->actingAs($this->makeAdmin())->post(route('admin.deals-v2.export'), [
            'scope' => 'todos', 'format' => 'csv', 'columns' => ['folio', 'expected_close_date', 'created_at'],
        ])->assertOk();

        $csv = file_get_contents($res->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('15/01/2027', $csv);
        $this->assertStringContainsString(now()->format('d/m/Y'), $csv);
    }
}
