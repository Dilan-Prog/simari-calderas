<?php

namespace Tests\Feature\PayablesV2;

use App\Models\DocumentLink;
use App\Models\Payable;
use App\Services\FinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cuentas por pagar v2 · Ficha (Crear / Ver / Editar / Cancelar) con los mensajes de M.validate del diseño. */
class FichaTest extends TestCase
{
    use RefreshDatabase, PayablesV2FichaHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePayablesV2();
    }

    public function test_switch_off_gives_404(): void
    {
        \App\Models\Setting::set('ui.sap_payables', '0');
        $this->enablePayablesV2Off();
        $this->actingAs($this->admin())->get(route('admin.payables-v2.create'))->assertNotFound();
    }

    private function enablePayablesV2Off(): void
    {
        $ref = new \ReflectionClass(\App\Models\Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_create_screen_has_tabs_fields_f4_and_dates(): void
    {
        $s = $this->supplier();
        $html = $this->actingAs($this->admin())->get(route('admin.payables-v2.create', ['supplier_id' => $s->id]))->assertOk()->getContent();

        $this->assertStringContainsString('CUENTA POR PAGAR · FIN3 · PROCURE-TO-PAY', $html);
        $this->assertStringContainsString('Nueva cuenta por pagar', $html);
        foreach (['Resumen', 'Pagos aplicados', 'Antigüedad', 'Estado de cuenta', 'Flujo de documentos', 'Programación de pago', 'Factura del proveedor', 'Archivos', 'Historial'] as $t) {
            $this->assertStringContainsString('<span class="sap-tab__label">' . $t . '</span>', $html, $t);
        }
        $this->assertStringContainsString('data-type="soon"', $html);
        $this->assertStringContainsString('Proveedor y origen', $html);
        $this->assertStringContainsString('Fechas e importes', $html);
        $this->assertStringContainsString('Saldo del documento', $html);
        $this->assertStringContainsString('name="issue_date"', $html);
        $this->assertStringContainsString('data-sap-date', $html);
        // Proveedor prellenado y días de crédito de sus condiciones («Crédito 45 días»).
        $this->assertMatchesRegularExpression('/<option value="' . $s->id . '"\s+selected/', $html);
        $this->assertStringContainsString('value="45"', $html);
        // Todo <select> de la ficha abre F4.
        preg_match_all('/<select\b[^>]*>/i', $html, $m);
        $this->assertNotEmpty($m[0]);
        foreach ($m[0] as $tag) {
            if (str_contains($tag, 'name="supplier_id"') || str_contains($tag, 'name="purchase_order_id"') || str_contains($tag, 'name="currency"')) {
                $this->assertMatchesRegularExpression('/\sdata-f4(\s|>|=)/', $tag);
            }
        }
        $this->assertStringContainsString('data-attachments-slot="cfdi"', $html);
        $this->assertStringContainsString('data-attachments-slot="files"', $html);
    }

    public function test_no_plain_selects_in_ficha_views_and_js(): void
    {
        $files = array_merge(glob(resource_path('views/admin/payables-v2/ficha/*.blade.php')) ?: [], [public_path('js/admin/sap/payables-ficha.js')]);
        $plain = [];
        foreach ($files as $file) {
            preg_match_all('/<select\b[^>]*>/i', file_get_contents($file), $m);
            foreach ($m[0] as $tag) {
                if (! preg_match('/\sdata-f4(\s|>|=)/', $tag)) {
                    $plain[] = basename($file) . ': ' . $tag;
                }
            }
        }
        $this->assertSame([], $plain);
    }

    public function test_create_prefills_from_purchase_order(): void
    {
        $admin = $this->admin();
        $s = $this->supplier();
        $po = $this->purchaseOrder($s, $admin);
        $html = $this->actingAs($admin)->get(route('admin.payables-v2.create', ['purchase_order_id' => $po->id]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="' . $po->id . '"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/<option value="' . $s->id . '"\s+selected/', $html);
        $this->assertStringContainsString('value="2000.00"', $html);
        $this->assertStringContainsString('value="2320.00"', $html);
        $this->assertStringContainsString('Generada desde la orden de compra OC-2026-0187', $html);
    }

    public function test_store_creates_payable_and_links_purchase_order(): void
    {
        $admin = $this->admin();
        $s = $this->supplier();
        $po = $this->purchaseOrder($s, $admin);

        $r = $this->actingAs($admin)->postJson(route('admin.payables-v2.store'), $this->validInput($s, [
            'purchase_order_id' => $po->id, 'issue_date' => '01/12/2026', 'credit_days' => '15',
            'cfdi_uuid' => 'a1b2c3d4-e5f6-4a7b-8c9d-0e1f2a3b4c5d', 'cfdi_rfc_emisor' => 'ATC010101AB1', 'cfdi_total' => '1,160.00',
        ]))->assertCreated();

        $doc = Payable::findOrFail($r->json('payable.id'));
        $this->assertSame('2026-12-01', $doc->issue_date->toDateString());
        $this->assertSame('2026-12-16', $doc->due_date->toDateString());
        $this->assertSame(1160.0, (float) $doc->total);
        $this->assertSame($po->id, $doc->purchase_order_id);
        $this->assertSame('A1B2C3D4-E5F6-4A7B-8C9D-0E1F2A3B4C5D', $doc->cfdi_uuid);
        $this->assertSame(1160.0, (float) $doc->cfdi_total);
        $this->assertStringContainsString('Cuenta por pagar creada: «' . $doc->number . '»', $r->json('message'));
        $this->assertSame(route('admin.payables-v2.show', $doc->id), $r->json('redirect'));
        $this->assertTrue(DocumentLink::where(['from_type' => 'purchase_order', 'from_id' => $po->id, 'to_type' => 'payable', 'to_id' => $doc->id])->exists());
    }

    public function test_store_validation_messages_match_the_design(): void
    {
        $admin = $this->admin();
        $s = $this->supplier();
        $r = $this->actingAs($admin)->postJson(route('admin.payables-v2.store'), [
            'supplier_id' => '', 'issue_date' => '31/02/2026', 'credit_days' => '4000', 'due_date' => 'mañana',
            'currency' => 'USD', 'exchange_rate' => '', 'subtotal' => '-5', 'supplier_invoice' => str_repeat('x', 61),
            'cfdi_uuid' => '123', 'cfdi_rfc_emisor' => 'XYZ', 'cfdi_total' => '0', 'cfdi_date' => '99/99/2026',
        ])->assertStatus(422);

        $e = $r->json('errors');
        $this->assertSame('Selecciona un proveedor.', $e['supplier_id'][0]);
        $this->assertSame('Fecha de emisión: «31/02/2026» no es una fecha válida DD/MM/AAAA.', $e['issue_date'][0]);
        $this->assertSame('Los días de crédito deben ser un entero entre 0 y 3650.', $e['credit_days'][0]);
        $this->assertSame('Vencimiento: «mañana» no es una fecha válida DD/MM/AAAA.', $e['due_date'][0]);
        $this->assertSame('Captura el tipo de cambio para operar en USD.', $e['exchange_rate'][0]);
        $this->assertSame('El subtotal es obligatorio y no puede ser negativo.', $e['subtotal'][0]);
        $this->assertSame('El total debe ser mayor a cero.', $e['total'][0]);
        $this->assertSame('El folio de factura admite hasta 60 caracteres.', $e['supplier_invoice'][0]);
        $this->assertSame('El folio fiscal (UUID) debe tener 36 caracteres: 8-4-4-4-12.', $e['cfdi_uuid'][0]);
        $this->assertSame('RFC emisor: «XYZ» no tiene el formato de RFC (12 o 13 caracteres).', $e['cfdi_rfc_emisor'][0]);
        $this->assertSame('El total del CFDI debe ser un número mayor a 0.', $e['cfdi_total'][0]);
        $this->assertSame('Fecha de emisión del CFDI: «99/99/2026» no es una fecha válida DD/MM/AAAA.', $e['cfdi_date'][0]);
        $this->assertStringStartsWith('No se guardó: 12 errores en Resumen y Factura del proveedor', $r->json('message'));

        $r = $this->postJson(route('admin.payables-v2.store'), $this->validInput($s, ['issue_date' => '']))->assertStatus(422);
        $this->assertSame('La fecha de emisión es obligatoria (DD/MM/AAAA).', $r->json('errors.issue_date.0'));
        $this->assertSame('No se guardó: 1 error en la pestaña Resumen — La fecha de emisión es obligatoria (DD/MM/AAAA).', $r->json('message'));

        $r = $this->postJson(route('admin.payables-v2.store'), $this->validInput($s, ['issue_date' => '2026-12-10', 'due_date' => '2026-12-01']))->assertStatus(422);
        $this->assertSame('El vencimiento debe ser una fecha igual o posterior a la emisión.', $r->json('errors.due_date.0'));
        $this->assertSame(0, Payable::count());
    }

    public function test_show_renders_header_tabs_and_real_data(): void
    {
        $admin = $this->admin();
        $s = $this->supplier();
        $doc = $this->payable($s, ['supplier_invoice' => 'F-778', 'issue_date' => now()->subDays(40)->toDateString(), 'credit_days' => 30]);
        app(FinanceService::class)->markOverdue();
        $other = $this->payable($s, ['supplier_invoice' => 'F-779']);

        $html = $this->actingAs($admin)->get(route('admin.payables-v2.show', $doc))->assertOk()->getContent();
        $this->assertStringContainsString($doc->number, $html);
        $this->assertStringContainsString('Vencida', $html);
        $this->assertStringContainsString('(vencida hace 10 d)', $html);
        $this->assertStringContainsString('FACTURA PROV.', $html);
        $this->assertStringContainsString('1-30 días', $html);
        $this->assertStringContainsString('Modo ver', $html);
        // Antigüedad: documentos abiertos del proveedor (los dos).
        $this->assertStringContainsString('Documentos abiertos con Aceros y Tuberías del Centro SA de CV', $html);
        $this->assertStringContainsString($other->number, $html);
        // Estado de cuenta y flujo.
        $this->assertStringContainsString('Estado de cuenta · Aceros y Tuberías del Centro SA de CV', $html);
        $this->assertStringContainsString('Cuenta por pagar · vence', $html);
        $this->assertStringContainsString('Esta cuenta por pagar · factura F-778', $html);
        // Historial desde Auditoría.
        $this->assertStringContainsString('Documento creado manualmente', $html);
        // Ver: campos de solo lectura (sin name) y sin formulario de guardado.
        $this->assertStringNotContainsString('name="supplier_id"', $html);
        $this->assertStringContainsString('"mode":"ver"', $html);
    }

    public function test_programacion_tab_is_read_only_proximamente(): void
    {
        $s = $this->supplier();
        $doc = $this->payable($s);
        foreach (['show', 'edit'] as $route) {
            $html = $this->actingAs($this->admin())->get(route('admin.payables-v2.' . $route, $doc))->assertOk()->getContent();
            $a = strpos($html, 'data-sap-tab-panel="programacion"');
            $panel = substr($html, $a, strpos($html, 'data-sap-tab-panel="factura"') - $a);
            $this->assertStringContainsString('Pago programado', $panel);
            $this->assertStringContainsString('Próximamente', $panel);
            $this->assertStringContainsString('Disponible próximamente: programación y autorización de pagos en corridas semanales.', $panel);
            $this->assertDoesNotMatchRegularExpression('/<(input|select|textarea)\b/i', $panel);
        }
    }

    public function test_cfdi_mismatch_warning(): void
    {
        $s = $this->supplier();
        $doc = $this->payable($s);
        $doc->update(['cfdi_total' => 1100]);
        $html = $this->actingAs($this->admin())->get(route('admin.payables-v2.show', $doc))->getContent();
        $this->assertStringContainsString('El total capturado del CFDI ($1,100.00) no coincide con el de la cuenta por pagar ($1,160.00).', $html);

        $doc->update(['cfdi_total' => 1160]);
        $html = $this->get(route('admin.payables-v2.show', $doc))->getContent();
        $this->assertStringNotContainsString('El total capturado del CFDI', $html);
    }

    public function test_update_saves_fields_cfdi_and_relinks_purchase_order(): void
    {
        $admin = $this->admin();
        $s = $this->supplier();
        $po = $this->purchaseOrder($s, $admin);
        $doc = $this->payable($s, ['supplier_invoice' => 'OLD', 'cfdi_uuid' => 'A1B2C3D4-E5F6-4A7B-8C9D-0E1F2A3B4C5D']);

        $this->actingAs($admin)->get(route('admin.payables-v2.edit', $doc))->assertOk()->assertSee('Editando: ' . $doc->number);

        $r = $this->putJson(route('admin.payables-v2.update', $doc), $this->validInput($s, [
            'purchase_order_id' => $po->id, 'supplier_invoice' => '', 'subtotal' => '2000', 'tax_total' => '320', 'credit_days' => '10',
            'cfdi_uuid' => '', 'cfdi_series_folio' => 'B-99', 'cfdi_date' => '05/12/2026', 'cfdi_total' => '2320',
        ]))->assertOk();
        $this->assertStringContainsString('Cuenta por pagar actualizada', $r->json('message'));

        $doc->refresh();
        $this->assertNull($doc->supplier_invoice);
        $this->assertNull($doc->cfdi_uuid);
        $this->assertSame('B-99', $doc->cfdi_series_folio);
        $this->assertSame('2026-12-05', $doc->cfdi_date->toDateString());
        $this->assertSame(2320.0, (float) $doc->total);
        $this->assertSame(2320.0, (float) $doc->balance);
        $this->assertSame(10, $doc->credit_days);
        $this->assertTrue(DocumentLink::where(['from_type' => 'purchase_order', 'from_id' => $po->id, 'to_id' => $doc->id])->exists());

        $html = $this->get(route('admin.payables-v2.show', $doc))->getContent();
        $this->assertStringContainsString('Editó:', $html);
    }

    public function test_update_rules_with_payments(): void
    {
        $admin = $this->admin();
        $s = $this->supplier();
        $other = $this->supplier('Bombas del Bajío');
        $doc = $this->payable($s);
        app(FinanceService::class)->registerPayment(['direction' => 'out', 'supplier_id' => $s->id, 'payment_date' => now()->toDateString(), 'amount' => 500, 'currency' => 'MXN'],
            null, [['id' => $doc->id, 'amount' => 500]]);

        $r = $this->actingAs($admin)->putJson(route('admin.payables-v2.update', $doc), $this->validInput($other, [
            'currency' => 'USD', 'exchange_rate' => '17.5', 'subtotal' => '300', 'tax_total' => '0',
        ]))->assertStatus(422);
        $this->assertSame('No se puede cambiar el proveedor con pagos aplicados.', $r->json('errors.supplier_id.0'));
        $this->assertSame('No se puede cambiar la moneda de un documento con pagos aplicados.', $r->json('errors.currency.0'));
        $this->assertSame('El total no puede ser menor a lo ya pagado ($500.00).', $r->json('errors.total.0'));
    }

    public function test_stale_update_returns_409(): void
    {
        $s = $this->supplier();
        $doc = $this->payable($s);
        $this->actingAs($this->admin())->putJson(route('admin.payables-v2.update', $doc), $this->validInput($s, [
            'expected_updated_at' => now()->subHour()->toIso8601String(),
        ]))->assertStatus(409);
    }

    public function test_cancel_and_blocked_cancel(): void
    {
        $admin = $this->admin();
        $s = $this->supplier();
        $doc = $this->payable($s);
        $this->actingAs($admin)->patchJson(route('admin.payables-v2.cancel', $doc))->assertOk()->assertJsonPath('changed', true);
        $this->assertSame('cancelada', $doc->fresh()->status);
        $this->get(route('admin.payables-v2.edit', $doc))->assertRedirect(route('admin.payables-v2.show', $doc));
        $this->putJson(route('admin.payables-v2.update', $doc), $this->validInput($s))->assertStatus(422)
            ->assertJsonPath('message', 'Un documento cancelado no se puede editar.');
        $this->assertStringContainsString('Canceló el documento', $this->get(route('admin.payables-v2.show', $doc))->getContent());

        $paid = $this->payable($s);
        app(FinanceService::class)->registerPayment(['direction' => 'out', 'supplier_id' => $s->id, 'payment_date' => now()->toDateString(), 'amount' => 100, 'currency' => 'MXN'],
            null, [['id' => $paid->id, 'amount' => 100]]);
        $this->patchJson(route('admin.payables-v2.cancel', $paid))->assertStatus(422)->assertJsonPath('message', 'Primero desaplica los pagos de este documento.');
    }

    public function test_copy_prefills_except_invoice_po_and_cfdi(): void
    {
        $s = $this->supplier();
        $doc = $this->payable($s, ['supplier_invoice' => 'F-1', 'cfdi_uuid' => 'A1B2C3D4-E5F6-4A7B-8C9D-0E1F2A3B4C5D', 'notes' => 'Nota copiada']);
        $html = $this->actingAs($this->admin())->get(route('admin.payables-v2.create', ['copy' => $doc->id]))->assertOk()->getContent();
        $this->assertStringContainsString('Nota copiada', $html);
        $this->assertStringNotContainsString('A1B2C3D4-E5F6', $html);
        $this->assertStringNotContainsString('value="F-1"', $html);
        $this->assertStringContainsString('"copyOf":"' . $doc->number . '"', $html);
    }

    public function test_permissions(): void
    {
        $s = $this->supplier();
        $doc = $this->payable($s);
        $viewer = $this->userWithPerms([['payables', 'view'], ['payables-v2', 'view']]);

        $html = $this->actingAs($viewer)->get(route('admin.payables-v2.show', $doc))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-sap-action="pay"', $html);
        $this->assertStringNotContainsString('data-sap-action="delete"', $html);
        // Sin permiso, las pantallas GET redirigen (middleware permission) y las llamadas JSON dan 403.
        $this->assertContains($this->actingAs($viewer)->get(route('admin.payables-v2.create'))->status(), [302, 403]);
        $this->assertContains($this->actingAs($viewer)->get(route('admin.payables-v2.edit', $doc))->status(), [302, 403]);
        $this->actingAs($viewer)->postJson(route('admin.payables-v2.store'), $this->validInput($s))->assertForbidden();
        $this->actingAs($viewer)->putJson(route('admin.payables-v2.update', $doc), $this->validInput($s))->assertForbidden();
        $this->actingAs($viewer)->patchJson(route('admin.payables-v2.cancel', $doc))->assertForbidden();

        $noV2 = $this->userWithPerms([['payables', 'view']], 'Solo clásica');
        $this->actingAs($noV2)->get(route('admin.payables-v2.show', $doc))->assertNotFound();
    }
}
