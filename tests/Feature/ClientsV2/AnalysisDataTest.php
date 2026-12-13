<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Customer;
use App\Services\Customers\ClientWaterAnalysisData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Pestaña «Análisis químico» de Clientes v2: datos (reporte diario + monitoreo) y el partial. */
class AnalysisDataTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    private function param(string $code): object
    {
        return DB::table('water_analysis_parameters')->where('code', $code)->first();
    }

    /** Reporte diario del portal (A). $values = ['hardness' => 90, …]. */
    private function report(Customer $c, string $date, array $values, ?int $memberId = null): int
    {
        $id = DB::table('water_analysis_reports')->insertGetId([
            'customer_id' => $c->id, 'report_date' => $date, 'recorded_by_member_id' => $memberId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($values as $code => $v) {
            DB::table('water_analysis_results')->insert([
                'report_id' => $id, 'parameter_id' => $this->param($code)->id, 'value' => $v, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function program(Customer $c): int
    {
        return DB::table('monitoring_programs')->insertGetId([
            'customer_id' => $c->id, 'name' => 'Programa', 'start_date' => '2026-01-01', 'weeks' => 52, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function item(int $program, string $name, ?string $unit, ?float $min = null, ?float $max = null): int
    {
        return DB::table('monitoring_program_items')->insertGetId([
            'program_id' => $program, 'kind' => 'parameter', 'name' => $name, 'unit' => $unit, 'limit_min' => $min, 'limit_max' => $max,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function equipment(Customer $c, string $type): int
    {
        return DB::table('monitoring_equipment')->insertGetId([
            'customer_id' => $c->id, 'name' => 'Equipo ' . $type, 'type' => $type, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function reading(int $program, int $item, string $date, float $value, ?int $equipment = null, ?int $userId = null): void
    {
        DB::table('monitoring_entries')->insert([
            'program_id' => $program, 'item_id' => $item, 'equipment_id' => $equipment, 'entry_type' => 'reading',
            'entry_date' => $date, 'value' => $value, 'recorded_by_user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function rec(array $data, string $date, ?string $src = null): array
    {
        foreach ($data['records'] as $r) {
            if ($r['d'] === $date && ($src === null || $r['src'] === $src)) {
                return array_merge($r, ['v' => (array) $r['v'], 'r' => (array) $r['r'], 's' => (array) $r['s']]);
            }
        }
        $this->fail("Sin registro $date");
    }

    public function test_sin_registros_da_conteo_cero_y_tabla_vacia(): void
    {
        $data = ClientWaterAnalysisData::forCustomer($this->makeCustomer());
        $this->assertSame(0, $data['count']);
        $this->assertSame([], $data['records']);
        $this->assertSame('Últimos registros', $data['table']['title']);
        $this->assertSame([], $data['table']['rows']);
    }

    public function test_solo_reporte_diario_usa_rango_global_y_nombre_del_usuario_del_portal(): void
    {
        $c = $this->makeCustomer(['first_name' => 'Gabriela', 'last_name' => 'Ortiz']);
        $member = DB::table('customer_portal_users')->insertGetId([
            'customer_id' => $c->id, 'first_name' => 'Saúl', 'last_name' => 'Herrera', 'email' => 'saul@example.com', 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->report($c, '2026-11-01', ['hardness' => 100, 'ph' => 11.0], $member);
        $this->report($c, '2026-12-01', ['hardness' => 130]);

        $data = ClientWaterAnalysisData::forCustomer($c);

        $this->assertSame(2, $data['count']);
        $this->assertSame(['p_hardness', 'p_ph'], array_column($data['vars'], 'k'));
        $dur = $data['vars'][0];
        $this->assertSame([80.0, 120.0], [$dur['lo'], $dur['hi']]);
        $this->assertTrue($dur['trend']);

        $nov = $this->rec($data, '2026-11-01');
        $this->assertSame('Reporte diario (portal)', $nov['tipo']);
        $this->assertSame('Saúl H.', $nov['tec']);
        $this->assertTrue($nov['main']);
        $this->assertSame([80.0, 120.0], $nov['r']['p_hardness']);
        $this->assertSame('ok', $nov['s']['p_hardness']);

        $dic = $this->rec($data, '2026-12-01');
        $this->assertSame('Gabriela O.', $dic['tec']);     // titular
        $this->assertSame('out', $dic['st']);

        // Tabla: más reciente primero, FECHA · variables con unidad · REGISTRÓ.
        $t = $data['table'];
        $this->assertSame(['FECHA', 'DUREZA (ppm CaCO₃)', 'PH', 'REGISTRÓ'], array_column($t['columns'], 'label'));
        $this->assertSame('01 dic 2026', $t['rows'][0]['cells'][0]['v']);
        $this->assertSame('130', $t['rows'][0]['cells'][1]['v']);
        $this->assertSame('', $t['rows'][0]['cells'][2]['v']);
        $this->assertSame('Agua de caldera', $t['meta']);
        $this->assertNotFalse(json_encode($data));
    }

    public function test_solo_monitoreo_con_rango_propio_tipo_de_equipo_y_variable_propia(): void
    {
        $c = $this->makeCustomer();
        $u = $this->makeAdmin();
        $p = $this->program($c);
        $cal = $this->equipment($c, 'caldera');
        $torre = $this->equipment($c, 'torre_enfriamiento');
        $sul = $this->item($p, 'Sulfitos', 'ppm', 20, 40);
        $clo = $this->item($p, 'Cloruros', 'ppm');          // sin rango
        $this->reading($p, $sul, '2026-12-05', 39.5, $cal, $u->id);
        $this->reading($p, $clo, '2026-12-05', 180, $cal, $u->id);
        $this->reading($p, $sul, '2026-12-05', 10, $torre);

        $data = ClientWaterAnalysisData::forCustomer($c);

        $this->assertSame(2, $data['count']);
        $keys = array_column($data['vars'], 'k');
        $this->assertSame(['m_cloruros_ppm', 'm_sulfitos_ppm'], $keys);
        $vars = array_column($data['vars'], null, 'k');
        $this->assertSame([20.0, 40.0], [$vars['m_sulfitos_ppm']['lo'], $vars['m_sulfitos_ppm']['hi']]);
        $this->assertFalse($vars['m_cloruros_ppm']['trend']);

        $recs = array_values(array_filter($data['records'], fn ($r) => $r['tipo'] === 'Caldera'));
        $this->assertCount(1, $recs);
        $calR = $recs[0];
        $this->assertTrue($calR['main']);
        $this->assertSame('Mariana R.', $calR['tec']);
        $this->assertSame('warn', ((array) $calR['s'])['m_sulfitos_ppm']);   // 39.5 ≥ 40 − 1 (5 % de 20)
        $this->assertSame('none', ((array) $calR['s'])['m_cloruros_ppm']);  // sin rango: no cuenta como fuera
        $this->assertSame('warn', $calR['st']);

        $torreR = array_values(array_filter($data['records'], fn ($r) => $r['tipo'] === 'Torre de enfriamiento'))[0];
        $this->assertFalse($torreR['main']);
        $this->assertSame('out', $torreR['st']);
        $this->assertCount(1, $data['table']['rows']);   // la tabla es solo de caldera
    }

    public function test_reporte_y_monitoreo_se_unen_en_la_misma_variable_y_el_rango_del_registro_manda(): void
    {
        $c = $this->makeCustomer();
        $p = $this->program($c);
        $cal = $this->equipment($c, 'caldera');
        $durOwn = $this->item($p, 'dureza', 'ppm', 0, 2);     // rango propio del programa
        $phNoRange = $this->item($p, 'PH', null);              // sin rango propio → global del parámetro
        $tds = $this->item($p, 'TDS', 'ppm');                  // alias del parámetro «(STD/TDS)»
        $this->reading($p, $durOwn, '2026-12-05', 1.5, $cal);
        $this->reading($p, $phNoRange, '2026-12-05', 12, $cal);
        $this->reading($p, $tds, '2026-12-05', 2000, $cal);
        $this->report($c, '2026-12-04', ['hardness' => 100, 'ph' => 11]);

        $data = ClientWaterAnalysisData::forCustomer($c);

        $this->assertSame(['p_hardness', 'p_ph', 'p_tds'], array_column($data['vars'], 'k'));
        $b = $this->rec($data, '2026-12-05', 'B');
        $this->assertSame([0.0, 2.0], $b['r']['p_hardness']);
        $this->assertSame('ok', $b['s']['p_hardness']);         // 1.5 con su rango 0–2 (el global 80–120 lo daría fuera)
        $this->assertSame([10.5, 11.5], $b['r']['p_ph']);
        $this->assertSame('out', $b['s']['p_ph']);
        $this->assertSame([1500.0, 2500.0], $b['r']['p_tds']);
        $a = $this->rec($data, '2026-12-04', 'A');
        $this->assertSame([80.0, 120.0], $a['r']['p_hardness']);
        $this->assertSame(2, count($data['table']['rows']));
    }

    public function test_regla_de_estado_igual_al_diseno(): void
    {
        $e = fn ($v, $lo, $hi) => ClientWaterAnalysisData::edge($v, $lo, $hi);
        // out fuera de [lo, hi]
        $this->assertSame('out', $e(-0.1, 0, 2));
        $this->assertSame('out', $e(2.1, 0, 2));
        // warn dentro del 5 % cerca de hi
        $this->assertSame('warn', $e(1.9, 0, 2));
        $this->assertSame('warn', $e(2.0, 0, 2));
        // cerca de lo solo cuenta si lo > 0
        $this->assertSame('ok', $e(0.0, 0, 2));
        $this->assertSame('warn', $e(20.5, 20, 40));
        $this->assertSame('ok', $e(21.5, 20, 40));
        $this->assertSame('ok', $e(1.0, 0, 2));
        // sin rango
        $this->assertSame('none', $e(5, null, null));
        // un solo límite: fuera si lo rebasa, sin alerta
        $this->assertSame('out', $e(5, null, 4));
        $this->assertSame('ok', $e(3.9, null, 4));
    }

    public function test_peor_estado_del_registro(): void
    {
        $c = $this->makeCustomer();
        $this->report($c, '2026-12-01', ['hardness' => 100, 'ph' => 11.45]);      // ok + warn
        $this->report($c, '2026-12-02', ['hardness' => 119, 'ph' => 12]);         // warn + out
        $this->report($c, '2026-12-03', ['hardness' => 100, 'ph' => 11]);         // ok + ok

        $data = ClientWaterAnalysisData::forCustomer($c);
        $this->assertSame('warn', $this->rec($data, '2026-12-01')['st']);
        $this->assertSame('out', $this->rec($data, '2026-12-02')['st']);
        $this->assertSame('ok', $this->rec($data, '2026-12-03')['st']);
    }

    public function test_ventana_de_12_meses_desde_el_ultimo_registro(): void
    {
        $c = $this->makeCustomer();
        $this->report($c, '2025-12-05', ['hardness' => 100]);   // = corte: fuera (d > corte)
        $this->report($c, '2025-12-06', ['hardness' => 100]);
        $this->report($c, '2026-12-05', ['hardness' => 100]);

        $data = ClientWaterAnalysisData::forCustomer($c);
        $this->assertSame('2025-12-05', $data['cut']);
        $this->assertSame(['2025-12-06', '2026-12-05'], array_column($data['records'], 'd'));
        $this->assertSame('2026-03-31', ClientWaterAnalysisData::cut('2026-06-31', 3));
        $this->assertSame('2025-12-15', ClientWaterAnalysisData::cut('2026-03-15', 3));
    }

    public function test_sin_muestras_de_caldera_usa_todas(): void
    {
        $c = $this->makeCustomer();
        $p = $this->program($c);
        $torre = $this->equipment($c, 'torre_enfriamiento');
        $this->reading($p, $this->item($p, 'pH', null), '2026-12-05', 8, $torre);

        $data = ClientWaterAnalysisData::forCustomer($c);
        $this->assertSame('Todas las muestras', $data['mainLabel']);
        $this->assertSame('Todas las muestras', $data['table']['meta']);
        $this->assertTrue($data['records'][0]['main']);
    }

    public function test_el_partial_pinta_graficas_y_tabla(): void
    {
        $c = $this->makeCustomer();
        $this->report($c, '2026-12-01', ['hardness' => 100, 'ph' => 11]);
        $analysis = ClientWaterAnalysisData::forCustomer($c);

        $html = Blade::render("@include('admin.clients-v2.ficha._tab_analisis', ['analysis' => \$analysis, 'customer' => \$customer])", ['analysis' => $analysis, 'customer' => $c]);

        $this->assertStringContainsString('Gráficas del análisis químico', $html);
        $this->assertStringContainsString('data-aq-view="trend"', $html);
        $this->assertStringContainsString('Distribución', $html);
        $this->assertStringContainsString('data-aq-per="6m" aria-pressed="true"', $html);
        $this->assertStringContainsString('data-analysis="', $html);
        $this->assertStringContainsString('Últimos registros', $html);
        $this->assertStringContainsString('01 dic 2026', $html);
        $this->assertStringContainsString('Los registros llegan desde los reportes de servicio y el monitoreo.', $html);
        $this->assertStringNotContainsString('Sin registros todavía.', $html);
        // El JSON del atributo se puede leer de vuelta.
        preg_match('/data-analysis="([^"]*)"/', $html, $m);
        $json = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
        $this->assertSame('p_hardness', $json['vars'][0]['k']);
        $this->assertCount(1, $json['records']);
    }

    public function test_el_partial_sin_datos_muestra_estado_vacio(): void
    {
        $c = $this->makeCustomer();
        $html = Blade::render("@include('admin.clients-v2.ficha._tab_analisis', ['analysis' => \$analysis, 'customer' => \$customer])", ['analysis' => ClientWaterAnalysisData::forCustomer($c), 'customer' => $c]);
        $this->assertStringNotContainsString('data-cl-aq-chart', $html);
        $this->assertStringContainsString('Sin registros todavía.', $html);
        $this->assertStringContainsString('Los registros llegan desde los reportes de servicio y el monitoreo.', $html);

        $html2 = Blade::render("@include('admin.clients-v2.ficha._tab_analisis', ['analysis' => [], 'customer' => \$customer])", ['customer' => $c]);
        $this->assertStringContainsString('Sin registros todavía.', $html2);
    }
}
