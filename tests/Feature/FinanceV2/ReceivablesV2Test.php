<?php

namespace Tests\Feature\FinanceV2;

use App\Models\CollectionActivity;
use App\Models\FinanceAttachment;
use App\Models\FinanceCfdi;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Quote;
use App\Models\Receivable;
use App\Models\Setting;
use App\Services\FinanceService;
use App\Support\AdminNav;
use App\Support\SapReceivablesUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\ClientsV2\ClientsV2Helpers;
use Tests\TestCase;

/** Cuentas por Cobrar v2: interruptor, hoja, ficha (crear/editar), Registrar cobro, gestiones, CFDI y Eliminar. */
class ReceivablesV2Test extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    private string $privDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->privDir = sys_get_temp_dir() . '/cxc-priv-' . uniqid();
        config(['uploads.private_path' => $this->privDir]);
        Setting::set('ui.sap_receivables', '1');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->privDir)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->privDir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($this->privDir);
        }
        parent::tearDown();
    }

    private function rec(array $over = [], $customer = null): Receivable
    {
        $c = $customer ?: $this->makeCustomer();

        return app(FinanceService::class)->createReceivable(array_merge([
            'customer_id' => $c->id, 'issue_date' => now()->toDateString(), 'credit_days' => 30,
            'currency' => 'MXN', 'subtotal' => 1000, 'tax_total' => 160, 'total' => 1160,
        ], $over));
    }

    private function quote($customer, string $status = 'accepted'): Quote
    {
        $q = new Quote();
        $q->forceFill([
            'quote_number' => 'COT-' . random_int(1000, 9999), 'created_by_user_id' => $this->makeAdmin()->id, 'guest_name' => 'Gabriela', 'guest_email' => 'g@example.test', 'guest_company' => 'Lácteos', 'customer_id' => $customer->id, 'status' => $status, 'currency' => 'USD',
            'exchange_rate' => 17.25, 'subtotal' => 2000, 'discount_total' => 100, 'tax_total' => 304, 'total' => 2204, 'accepted_at' => now(),
        ])->save();

        return $q;
    }

    private function url(string $path = ''): string
    {
        return '/admin/cuentas-por-cobrar-v2' . $path;
    }

    // ── Interruptor, menú y hoja ─────────────────────────────────────────

    public function test_interruptor_y_permisos(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get($this->url())->assertOk()->assertSee('Cuentas por cobrar')->assertSee('data-receivables-list', false);

        Setting::set('ui.sap_receivables', '0');
        $this->actingAs($admin)->get($this->url())->assertNotFound();
        Setting::set('ui.sap_receivables', '1');

        $sinV2 = $this->userWith([['receivables', 'view']]);
        $this->assertFalse(SapReceivablesUi::enabled($sinV2));
        $this->actingAs($sinV2)->get($this->url())->assertNotFound();

        $conV2 = $this->userWith([['receivables', 'view'], ['receivables-v2', 'view']], 'Cobranza');
        $this->assertTrue(SapReceivablesUi::enabled($conV2));
        $this->actingAs($conV2)->get($this->url())->assertOk();
    }

    public function test_directorios_pone_cxc_v2_en_finanzas(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        AdminNav::flush();
        $m = app(AdminNav::class)->findModule($admin, 'finanzas.receivables');
        $this->assertNotNull($m);
        $json = json_encode(app(AdminNav::class)->tree($admin), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Finanzas', $json);
        $this->assertStringContainsString(route('admin.receivables-v2.index'), str_replace('\\/', '/', $json));
    }

    public function test_hoja_marca_vencidas_y_suma_del_total(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $late = $this->rec(['issue_date' => now()->subDays(100)->toDateString(), 'credit_days' => 5], $c);
        $ok = $this->rec([], $c);
        $paid = $this->rec(['issue_date' => now()->subDays(100)->toDateString(), 'credit_days' => 5], $c);
        app(FinanceService::class)->registerPayment(['direction' => 'in', 'customer_id' => $c->id, 'amount' => 1160, 'payment_date' => now()->toDateString()], null, [['id' => $paid->id, 'amount' => 1160]]);

        $d = $this->actingAs($admin)->getJson($this->url('/datos'))->assertOk()->json();
        $rows = collect($d['rows'])->keyBy('id');
        $this->assertTrue($rows[$late->id]['late']);
        $this->assertSame('vencida', $rows[$late->id]['status']);
        $this->assertStringContainsString('+90', $rows[$late->id]['age']);
        $this->assertFalse($rows[$ok->id]['late']);
        $this->assertFalse($rows[$paid->id]['late']);
        $this->assertSame('pagada', $rows[$paid->id]['status']);
        $this->assertEquals(3480, $d['totals']['total']);
        $this->assertEquals(2320, $d['totals']['balance']);
        // La vista estándar pone primero las abiertas por vencimiento más antiguo.
        $this->assertSame($late->id, $d['rows'][0]['id']);

        $v = $this->getJson($this->url('/datos?st=vencida'))->json();
        $this->assertSame([$late->id], array_column($v['rows'], 'id'));
        $crit = $this->getJson($this->url('/datos?age=d90p'))->json();
        $this->assertSame([$late->id], array_column($crit['rows'], 'id'));
        $this->assertSame([$paid->id], array_column($this->getJson($this->url('/datos?st=pagada'))->json('rows'), 'id'));
    }

    public function test_hoja_sin_edicion_y_recordatorio_proximamente(): void
    {
        $html = $this->actingAs($this->makeAdmin())->get($this->url())->assertOk()->getContent();
        $this->assertStringContainsString('&quot;canEdit&quot;:false', $html);
        $this->assertStringContainsString('Enviar recordatorio', $html);
        $this->assertStringContainsString('sap-soon', $html);
        $this->assertStringContainsString('receivables-list.js', $html);
        $js = file_get_contents(public_path('js/admin/sap/receivables-list.js'));
        $this->assertStringContainsString("canEdit: false", $js);
        $this->assertStringContainsString("'sap-row-late'", $js);
        $this->assertStringContainsString('SAP.deleteDialog', $js);
    }

    public function test_exporta_xlsx(): void
    {
        $this->rec();
        $this->actingAs($this->makeAdmin())->get($this->url('/exportar'))->assertOk()
            ->assertHeader('content-disposition');
    }

    // ── Crear / Editar ───────────────────────────────────────────────────

    public function test_crear_valida_y_guarda(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get($this->url('/crear'))->assertOk()->assertSee('Cotización de origen')->assertSee('(opcional)')
            ->assertSee('Guarda la cuenta por cobrar para registrar cobros')
            // Encabezado que el JS refresca al capturar fechas/moneda; sin panel lateral el formulario ocupa todo el ancho.
            ->assertSee('data-head-issue', false)->assertSee('data-head-due', false)->assertSee('data-head-currency', false)
            ->assertSee('class="rf-panel rf-panel--one"', false);

        $this->postJson($this->url(), [])->assertStatus(422)->assertJsonValidationErrors(['customer_id', 'issue_date', 'subtotal']);
        $c = $this->makeCustomer();
        $this->postJson($this->url(), ['customer_id' => $c->id, 'issue_date' => '10/12/2026', 'due_date' => '01/12/2026', 'currency' => 'MXN', 'subtotal' => 100])
            ->assertStatus(422)->assertJsonValidationErrors(['due_date']);
        $this->postJson($this->url(), ['customer_id' => $c->id, 'issue_date' => '10/12/2026', 'currency' => 'USD', 'subtotal' => 100])
            ->assertStatus(422)->assertJsonValidationErrors(['exchange_rate']);

        $res = $this->postJson($this->url(), ['customer_id' => $c->id, 'issue_date' => '10/12/2026', 'credit_days' => 15, 'currency' => 'MXN', 'subtotal' => 1000, 'tax_total' => 160])->assertOk();
        $r = Receivable::latest('id')->first();
        $this->assertSame('2026-12-25', $r->due_date->toDateString());
        $this->assertEquals(1160, (float) $r->total);
        $this->assertStringContainsString('/cuentas-por-cobrar-v2/' . $r->id, $res->json('redirect'));
    }

    public function test_cotizacion_de_origen_solo_aceptadas_y_del_cliente(): void
    {
        $admin = $this->makeAdmin();
        $c = $this->makeCustomer();
        $acc = $this->quote($c);
        $draft = $this->quote($c, 'sent');
        $other = $this->quote($this->makeCustomer(['company' => 'Otro SA']));

        $html = $this->actingAs($admin)->get($this->url('/crear'))->getContent();
        $this->assertStringContainsString($acc->quote_number, $html);
        $this->assertStringNotContainsString($draft->quote_number, $html);

        $base = ['customer_id' => $c->id, 'issue_date' => now()->format('d/m/Y'), 'currency' => 'USD', 'exchange_rate' => 17.25, 'subtotal' => 1900, 'tax_total' => 304, 'total' => 2204];
        $this->postJson($this->url(), $base + ['quote_id' => $draft->id])->assertStatus(422)->assertJsonValidationErrors(['quote_id']);
        $this->postJson($this->url(), $base + ['quote_id' => $other->id])->assertStatus(422)->assertJsonValidationErrors(['quote_id']);
        $this->postJson($this->url(), $base + ['quote_id' => $acc->id])->assertOk();
        $r = Receivable::latest('id')->first();
        $this->assertSame('quote', $r->source_type);
        $this->assertSame($acc->id, (int) $r->source_id);
        $this->assertSame('USD', $r->currency);

        // Los datos de prellenado viajan en la configuración de la ficha.
        $q = collect(\App\Services\Finance\ReceivableV2Data::acceptedQuotes())->firstWhere('id', $acc->id);
        $this->assertEquals(1900, $q['subtotal']);
        $this->assertEquals(304, $q['tax_total']);
        $this->assertEquals(2204, $q['total']);
        $this->assertSame('USD', $q['currency']);
    }

    public function test_editar_y_ver(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->rec();
        $this->actingAs($admin)->get($this->url('/' . $r->id))->assertOk()->assertSee($r->number)->assertSee('Cobros aplicados')->assertSee('Factura (CFDI)');
        $this->get($this->url('/' . $r->id . '?modo=editar'))->assertOk()->assertSee('Editando');
        $this->putJson($this->url('/' . $r->id), ['customer_id' => $r->customer_id, 'issue_date' => $r->issue_date->format('d/m/Y'), 'credit_days' => 60, 'currency' => 'MXN', 'subtotal' => 2000, 'tax_total' => 320, 'notes' => 'ok'])->assertOk();
        $r->refresh();
        $this->assertEquals(2320, (float) $r->total);
        $this->assertSame(60, (int) $r->credit_days);
    }

    // ── Registrar cobro ──────────────────────────────────────────────────

    public function test_registrar_cobro_valida_y_actualiza_saldo_y_estatus(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->rec();
        $acct = PaymentMethod::create(['type' => 'transferencia', 'name' => 'BBVA empresa', 'bank_name' => 'BBVA', 'account_number' => '0123456789', 'is_active' => true]);
        $u = $this->url('/' . $r->id . '/cobro');

        $this->actingAs($admin)->postJson($u, [])->assertStatus(422)->assertJsonValidationErrors(['payment_date', 'amount', 'method']);
        $this->postJson($u, ['payment_date' => now()->addDay()->format('d/m/Y'), 'amount' => 10, 'method' => 'spei'])->assertStatus(422)->assertJsonValidationErrors(['payment_date']);
        $this->postJson($u, ['payment_date' => now()->format('d/m/Y'), 'amount' => 0, 'method' => 'spei'])->assertStatus(422)->assertJsonValidationErrors(['amount']);
        $this->postJson($u, ['payment_date' => now()->format('d/m/Y'), 'amount' => 1160.5, 'method' => 'spei'])->assertStatus(422)->assertJsonValidationErrors(['amount']);

        $proof = UploadedFile::fake()->create('spei.pdf', 30, 'application/pdf');
        $this->post($u, ['payment_date' => now()->format('d/m/Y'), 'amount' => 500, 'method' => 'spei', 'payment_method_id' => $acct->id, 'reference' => 'SPEI-778', 'proof' => $proof], ['Accept' => 'application/json'])->assertOk();
        $r->refresh();
        $this->assertEquals(660, (float) $r->balance);
        $this->assertSame('parcial', $r->status);
        $p = Payment::latest('id')->first();
        $this->assertSame('spei', $p->method);
        $this->assertSame($acct->id, (int) $p->payment_method_id);
        $this->assertSame('in', $p->direction);
        $att = FinanceAttachment::for('receivable', $r->id)->first();
        $this->assertNotNull($att);
        $this->assertSame($p->id, (int) $att->payment_id);
        $this->assertFileExists($att->absolutePath());

        $this->postJson($u, ['payment_date' => now()->format('d/m/Y'), 'amount' => 660, 'method' => 'cheque'])->assertOk();
        $r->refresh();
        $this->assertEquals(0, (float) $r->balance);
        $this->assertSame('pagada', $r->status);
        $this->postJson($u, ['payment_date' => now()->format('d/m/Y'), 'amount' => 1, 'method' => 'cheque'])->assertStatus(422);

        $html = $this->get($this->url('/' . $r->id . '?tab=cobros'))->getContent();
        $this->assertStringContainsString('📎 spei.pdf', $html);
        $this->assertStringContainsString('BBVA ·· 6789', $html);
    }

    public function test_sin_permiso_de_editar_no_cobra(): void
    {
        $r = $this->rec();
        $u = $this->userWith([['receivables', 'view'], ['receivables-v2', 'view']], 'Consulta');
        $this->actingAs($u)->postJson($this->url('/' . $r->id . '/cobro'), ['payment_date' => now()->format('d/m/Y'), 'amount' => 10, 'method' => 'spei'])->assertForbidden();
    }

    // ── Cobranza ─────────────────────────────────────────────────────────

    public function test_gestiones_y_siguiente_accion(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->rec();
        $u = $this->url('/' . $r->id . '/gestiones');
        $this->actingAs($admin)->postJson($u, [])->assertStatus(422)->assertJsonValidationErrors(['activity_date', 'type', 'result']);
        $this->postJson($u, ['activity_date' => now()->format('d/m/Y'), 'type' => 'llamada', 'result' => 'Promete pagar', 'promise_date' => now()->addDays(5)->format('d/m/Y'), 'promise_amount' => 2000])
            ->assertStatus(422)->assertJsonValidationErrors(['promise_amount']);
        $this->postJson($u, ['activity_date' => now()->format('d/m/Y'), 'type' => 'llamada', 'contact' => 'Gabriela', 'result' => 'Promete pagar', 'promise_date' => now()->addDays(5)->format('d/m/Y'), 'promise_amount' => 500])->assertOk();
        $g = CollectionActivity::first();
        $this->assertSame('llamada', $g->type);
        $this->assertEquals(500, (float) $g->promise_amount);

        $html = $this->get($this->url('/' . $r->id . '?tab=cobranza'))->getContent();
        $this->assertStringContainsString('Siguiente acción', $html);
        $this->assertStringContainsString('Vigente', $html);
        $this->assertStringContainsString('Recordatorios automáticos', $html);

        $this->putJson($u . '/' . $g->id, ['activity_date' => now()->subDays(10)->format('d/m/Y'), 'type' => 'correo', 'result' => 'Sin respuesta', 'promise_date' => now()->subDays(3)->format('d/m/Y'), 'promise_amount' => 300])->assertOk();
        $this->assertStringContainsString('Incumplida', $this->get($this->url('/' . $r->id))->getContent());
        $this->deleteJson($u . '/' . $g->id)->assertOk();
        $this->assertSame(0, CollectionActivity::count());
    }

    // ── Factura (CFDI) ───────────────────────────────────────────────────

    public function test_cfdi_xml_llena_campos_y_avisa_total(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->rec(['subtotal' => 1000, 'tax_total' => 160, 'total' => 1160]);
        $u = $this->url('/' . $r->id . '/cfdi/archivo');
        $this->actingAs($admin);

        $bad = UploadedFile::fake()->createWithContent('f.xml', '<x/>');
        $this->post($u, ['file' => $bad], ['Accept' => 'application/json'])->assertStatus(422);
        $img = UploadedFile::fake()->create('f.png', 5, 'image/png');
        $this->post($u, ['file' => $img], ['Accept' => 'application/json'])->assertStatus(422);

        $xml = UploadedFile::fake()->createWithContent('factura.xml', FinanceSharedTest::cfdiXml(1200.00, 'PPD'));
        $res = $this->post($u, ['file' => $xml], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotNull($res->json('warn'));
        $c = FinanceCfdi::for('receivable', $r->id);
        $this->assertSame('AB3C1F22-7B44-4D0A-9E1B-500000123456', strtoupper($c->uuid));
        $this->assertSame('PPD', $c->payment_method);
        $this->assertSame('I08', $c->cfdi_use);
        $this->assertEquals(1200, (float) $c->total);
        $this->assertSame('A-0012', $c->seriesFolio());

        // PPD: un REP por cobro, «Pendiente de timbrar» y Timbrar en Próximamente.
        app(FinanceService::class)->registerPayment(['direction' => 'in', 'customer_id' => $r->customer_id, 'amount' => 400, 'payment_date' => now()->toDateString()], null, [['id' => $r->id, 'amount' => 400]]);
        $html = $this->get($this->url('/' . $r->id . '?tab=factura'))->getContent();
        $this->assertStringContainsString('Complementos de pago (REP)', $html);
        $this->assertStringContainsString('Pendiente de timbrar', $html);
        $this->assertStringContainsString('Timbrar REP', $html);
        $this->assertStringContainsString('no coincide', $html);

        $this->postJson($this->url('/' . $r->id . '/cfdi'), ['uuid' => 'no-es-uuid'])->assertStatus(422)->assertJsonValidationErrors(['uuid']);
        $this->postJson($this->url('/' . $r->id . '/cfdi'), ['uuid' => 'ab3c1f22-7b44-4d0a-9e1b-500000123456', 'series_folio' => 'B-77', 'receiver_rfc' => 'TAT0601019K2', 'cfdi_use' => 'G03', 'payment_method' => 'PUE', 'payment_form' => '03', 'total' => 1160])
            ->assertOk()->assertJson(['warn' => null]);
        $c->refresh();
        $this->assertSame('B', $c->series);
        $this->assertSame('77', $c->folio);
        $this->assertSame('PUE', $c->payment_method);

        // Claves SAT numéricas (99, 28, 17): PHP vuelve int las llaves del catálogo; la ficha debe preseleccionarlas igual.
        $this->postJson($this->url('/' . $r->id . '/cfdi'), ['uuid' => 'ab3c1f22-7b44-4d0a-9e1b-500000123456', 'cfdi_use' => 'G03', 'payment_method' => 'PPD', 'payment_form' => '99', 'total' => 1160])->assertOk();
        $html = $this->get($this->url('/' . $r->id . '?tab=factura'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<option value="99"[^>]*selected~', $html);
        $this->assertMatchesRegularExpression('~<option value="PPD"[^>]*selected~', $html);
    }

    // ── Eliminar ─────────────────────────────────────────────────────────

    public function test_eliminar_con_dependencias(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->rec();
        $paid = $this->rec();
        app(FinanceService::class)->registerPayment(['direction' => 'in', 'customer_id' => $paid->customer_id, 'amount' => 100, 'payment_date' => now()->toDateString()], null, [['id' => $paid->id, 'amount' => 100]]);
        CollectionActivity::create(['receivable_id' => $r->id, 'activity_date' => now(), 'type' => 'llamada', 'result' => 'x']);

        $items = $this->actingAs($admin)->postJson($this->url('/eliminar/dependencias'), ['ids' => [$r->id, $paid->id]])->assertOk()->json('items');
        $byId = collect($items)->keyBy('id');
        $this->assertFalse(collect($byId[$r->id]['deps'])->contains('block', true));
        $this->assertTrue(collect($byId[$paid->id]['deps'])->contains('block', true));

        $this->deleteJson($this->url('/' . $paid->id))->assertStatus(422);
        $this->deleteJson($this->url('/' . $r->id))->assertOk();
        $this->assertNull(Receivable::find($r->id));
        $this->assertSame(0, CollectionActivity::count());

        $u = $this->userWith([['receivables', 'view'], ['receivables-v2', 'view']], 'Consulta');
        $this->actingAs($u)->deleteJson($this->url('/' . $paid->id))->assertForbidden();
    }

    public function test_recorrido_en_la_hoja_y_en_la_ficha(): void
    {
        $r = $this->rec();
        $this->actingAs($this->makeAdmin());
        $urls = [$this->url() => 'Seguir en Crear', $this->url('/crear') => 'Nueva cuenta por cobrar', $this->url('/' . $r->id) => 'Cobros aplicados', $this->url('/' . $r->id . '?modo=editar') => 'La cuenta por cobrar'];
        foreach ($urls as $url => $text) {
            $html = $this->get($url)->assertOk()->assertSeeInOrder(['data-sap-tour', 'id="eqNotifBtn"', 'id="sapTourData"', $text], false)->getContent();
            // Cada pestaña de la ficha tiene su paso.
            preg_match_all('/<(?:div|section)[^>]*data-sap-tab-panel="([a-z]+)"/', $html, $panels);
            preg_match('/id="sapTourData">(.*?)<\/script>/s', $html, $m);
            $sels = array_column(json_decode($m[1], true)['steps'], 'sel');
            foreach (array_diff($panels[1], ['resumen']) as $panel) {
                $this->assertContains('[data-sap-tab-panel="' . $panel . '"]', $sels);
            }
        }
    }
}
