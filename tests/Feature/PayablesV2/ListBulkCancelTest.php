<?php

namespace Tests\Feature\PayablesV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lote «Cancelar»: solo documentos sin pagos aplicados. */
class ListBulkCancelTest extends TestCase
{
    use RefreshDatabase;
    use ListPayablesHelpers;

    public function test_cancela_solo_sin_pagos_aplicados(): void
    {
        $this->enablePayablesV2();
        $s = $this->supplier();
        $free = $this->payable($s, ['number' => 'CXP-2026-0101']);
        $paid = $this->payable($s, ['number' => 'CXP-2026-0102', 'total' => 2000, 'paid_amount' => 500, 'status' => 'parcial']);
        $this->applyPayment($paid, 500);
        $already = $this->payable($s, ['number' => 'CXP-2026-0103', 'status' => 'cancelada', 'balance' => 0]);

        $res = $this->actingAs($this->adminUser())->postJson(route('admin.payables-v2.bulk.cancel'), ['ids' => [$free->id, $paid->id, $already->id]])
            ->assertOk()->json();

        $this->assertSame([$free->id], $res['cancelled']);
        $this->assertEqualsCanonicalizing(['CXP-2026-0102', 'CXP-2026-0103'], array_column($res['skipped'], 'number'));
        $this->assertStringContainsString('solo se cancelan documentos sin pagos aplicados', $res['message']);
        $this->assertSame('cancelada', $free->fresh()->status);
        $this->assertSame(0.0, (float) $free->fresh()->balance);
        $this->assertSame('parcial', $paid->fresh()->status);
    }

    public function test_valida_ids(): void
    {
        $this->enablePayablesV2();
        $this->actingAs($this->adminUser())->postJson(route('admin.payables-v2.bulk.cancel'), [])->assertStatus(422);
    }
}
