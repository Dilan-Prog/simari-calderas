<?php

namespace Tests\Feature\PayablesV2;

use App\Models\Payable;
use App\Services\Erp\DocumentFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Diálogo Eliminar: dependencias (pagos bloquean; OC y saldo avisan) y borrado definitivo sin pagos aplicados. */
class DeleteDialogTest extends TestCase
{
    use RefreshDatabase;
    use ListPayablesHelpers;

    public function test_dependencias_bloqueos_y_avisos(): void
    {
        $this->enablePayablesV2();
        $s = $this->supplier();
        $po = $this->purchaseOrder($s, 'OC-2026-0179');
        $paid = $this->payable($s, ['number' => 'CXP-2026-0088', 'total' => 215760, 'paid_amount' => 100000, 'status' => 'parcial', 'purchase_order_id' => $po->id]);
        $this->applyPayment($paid, 100000, 'conciliado');
        $free = $this->payable($s, ['number' => 'CXP-2026-0093']);

        $items = collect($this->actingAs($this->adminUser())->postJson(route('admin.payables-v2.delete.dependencies'), ['ids' => [$paid->id, $free->id]])
            ->assertOk()->json('items'))->keyBy('label');

        $p = $items['CXP-2026-0088'];
        $this->assertFalse($p['can_delete']);
        $this->assertFalse($p['can_cancel']);
        $this->assertStringContainsString('1 pago aplicado', $p['blockers'][0]['label']);
        $this->assertStringContainsString('$100,000.00', $p['blockers'][0]['label']);
        $this->assertStringContainsString('está conciliado', $p['blockers'][1]['label']);
        $warn = array_column($p['warnings'], 'label');
        $this->assertStringContainsString('orden de compra OC-2026-0179', $warn[0]);
        $this->assertStringContainsString('Saldo de $115,760.00', $warn[1]);

        $f = $items['CXP-2026-0093'];
        $this->assertTrue($f['can_delete']);
        $this->assertTrue($f['can_cancel']);
        $this->assertSame([], $f['blockers']);
    }

    public function test_elimina_solo_sin_pagos_y_desliga_el_flujo(): void
    {
        $this->enablePayablesV2();
        $s = $this->supplier();
        $po = $this->purchaseOrder($s, 'OC-2026-0187');
        $free = $this->payable($s, ['purchase_order_id' => $po->id]);
        $this->assertTrue(DocumentFlow::link($po, $free));
        $paid = $this->payable($s, ['paid_amount' => 100, 'status' => 'parcial']);
        $this->applyPayment($paid, 100);
        $admin = $this->adminUser();

        $res = $this->actingAs($admin)->deleteJson(route('admin.payables-v2.delete.destroy'), ['ids' => [$free->id, $paid->id]])->assertOk()->json();
        $this->assertSame([$free->id], $res['deleted']);
        $this->assertSame($paid->id, $res['blocked'][0]['id']);
        $this->assertNull(Payable::find($free->id));
        $this->assertNotNull(Payable::find($paid->id));
        $this->assertSame(0, \App\Models\DocumentLink::where('to_id', $free->id)->where('to_type', DocumentFlow::typeOf(Payable::class))->count());

        // Solo con pagos aplicados: 422 con el motivo.
        $this->actingAs($admin)->deleteJson(route('admin.payables-v2.delete.destroy'), ['ids' => [$paid->id]])
            ->assertStatus(422)->assertJsonFragment(['deleted' => []]);
    }

    public function test_el_listado_y_el_js_del_dialogo_exponen_la_api_para_la_ficha(): void
    {
        $js = file_get_contents(public_path('js/admin/sap/payables-delete.js'));
        $this->assertStringContainsString('SAP.payablesDelete = { open: open }', $js);
        // Diálogo compartido (sap-finance.js): pagos aplicados bloquean (block:true), OC y saldo avisan.
        $this->assertStringContainsString('SAP.deleteDialog({', $js);
        $this->assertStringContainsString('block: true', $js);
        $this->assertStringNotContainsString('pvd-', $js);
        $this->assertFileDoesNotExist(public_path('css/admin/sap/payables-delete.css'));

        $partial = file_get_contents(resource_path('views/admin/payables-v2/partials/delete-dialog.blade.php'));
        $this->assertStringNotContainsString('payables-delete.css', $partial);
        $this->assertStringContainsString('data-url-destroy', $partial);
    }

    public function test_la_hoja_pinta_la_fila_vencida_con_el_gancho_compartido(): void
    {
        $js = file_get_contents(public_path('js/admin/sap/payables-list.js'));
        $this->assertStringContainsString("rowClass: function (row) { return row.late ? 'sap-row-late' : ''; }", $js);
        $this->assertStringNotContainsString('pv-row--late', $js);
        $this->assertStringNotContainsString('pv-row--late', file_get_contents(public_path('css/admin/sap/payables-list.css')));
        $this->assertStringContainsString('tr.sap-row-late', file_get_contents(public_path('css/admin/sap/sap.css')));

        // El servidor marca late: abierta, con saldo y vencida.
        $this->enablePayablesV2();
        $s = $this->supplier();
        $late = $this->payable($s, ['number' => 'CXP-2026-0201', 'issue_date' => now()->subDays(40)->toDateString(), 'due_date' => now()->subDays(5)->toDateString()]);
        $ok = $this->payable($s, ['number' => 'CXP-2026-0202']);
        $rows = collect($this->actingAs($this->adminUser())->getJson(route('admin.payables-v2.data', ['per_page' => 50]))->assertOk()->json('rows'))->keyBy('number');
        $this->assertTrue($rows['CXP-2026-0201']['late']);
        $this->assertFalse($rows['CXP-2026-0202']['late']);
    }
}
