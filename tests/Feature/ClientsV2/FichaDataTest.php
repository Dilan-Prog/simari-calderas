<?php

namespace Tests\Feature\ClientsV2;

use App\Models\Quote;
use App\Services\Customers\ClientFichaData;
use App\Support\ActivityContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ClientFichaData: contenido de las pestañas relacionadas, Cobranza, Historial y permisos. */
class FichaDataTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enableClientsV2();
    }

    private function quote($c, string $status, float $total, array $over = []): Quote
    {
        $admin = $this->makeAdmin();

        return Quote::create(array_merge([
            'quote_number' => 'COT-T-' . uniqid(), 'status' => $status, 'created_by_user_id' => $admin->id,
            'customer_id' => $c->id, 'guest_name' => $c->company, 'total' => $total, 'currency' => 'MXN',
        ], $over));
    }

    public function test_encabezado_y_cotizaciones(): void
    {
        $c = $this->makeCustomer();
        $this->quote($c, 'accepted', 1000);
        $this->quote($c, 'draft', 300);
        $this->quote($this->makeCustomer(), 'accepted', 9999);

        $d = app(ClientFichaData::class)->build($c, $this->makeAdmin());
        $this->assertSame('CLIENTE · PERSONA MORAL', $d['header']['eyebrow']);
        $this->assertSame(2, $d['counts']['cotizaciones']);
        $this->assertSame(2, $d['tabs']['cotizaciones']['count']);
        $this->assertCount(2, $d['tabs']['cotizaciones']['tables'][0]['rows']);
        $ventas = collect($d['header']['numbers'])->firstWhere(0, 'VENTAS');
        $this->assertSame('$1,000.00', $ventas[1]);
        $this->assertSame('+ Nueva cotización', $d['tabs']['cotizaciones']['tables'][0]['action']['label'] ?? null);
    }

    public function test_cobranza_separa_cargos_pagos_y_saldo(): void
    {
        $c = $this->makeCustomer();
        $this->makeReceivable($c, ['total' => 1160, 'balance' => 1160]);
        $this->makeReceivable($c, ['total' => 500, 'balance' => 200]);
        $this->makePayment($c, ['amount' => 300]);

        $t = app(ClientFichaData::class)->build($c, $this->makeAdmin())['tabs']['cobranza'];
        $ids = array_column($t['tables'], 'id');
        $this->assertContains('cobranza-cargos', $ids);
        $this->assertContains('cobranza-pagos', $ids);
        $this->assertCount(2, $t['tables'][array_search('cobranza-cargos', $ids)]['rows']);
        $this->assertCount(1, $t['tables'][array_search('cobranza-pagos', $ids)]['rows']);
        $summary = collect($t['summary'])->keyBy(0);
        $this->assertSame('$1,360.00', $summary['Saldo pendiente'][1]);
        $this->assertSame('$300.00', $summary['Pagado en ' . now()->year][1]);
        $this->assertSame('30', $summary['Días de crédito'][1]);
    }

    public function test_contactos_y_portal(): void
    {
        $c = $this->makeCustomer();
        $c->contacts()->create(['name' => 'Luis Pérez', 'position' => 'Compras', 'is_primary' => false, 'sort_order' => 1]);
        $d = app(ClientFichaData::class)->build($c, $this->makeAdmin());
        $this->assertSame(2, $d['counts']['contactos']);
        $this->assertCount(2, $d['tabs']['contactos']['contacts']);
        $this->assertTrue(collect($d['tabs']['contactos']['contacts'])->contains('is_primary', true));
        $this->assertSame('portal-usuarios', $d['tabs']['portal']['tables'][0]['id']);
        $this->assertFalse($d['tabs']['portal']['access']['enabled']);
    }

    public function test_historial_desde_la_bitacora(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $c = ActivityContext::run('ficha', fn () => $this->makeCustomer());
        ActivityContext::run('ficha', fn () => $c->update(['status' => 'suspended']));

        $items = app(ClientFichaData::class)->build($c->fresh(), $admin)['tabs']['historial']['items'];
        $this->assertNotEmpty($items);
        $whats = array_column($items, 2);
        $this->assertContains('Creó el cliente', $whats);
        $this->assertTrue(collect($whats)->contains(fn ($w) => str_starts_with($w, 'Cambió el estado')), implode(' | ', $whats));
    }

    public function test_pestanas_se_filtran_por_permiso(): void
    {
        $c = $this->makeCustomer();
        $this->quote($c, 'accepted', 1000);
        $this->makeReceivable($c);
        $u = $this->userWith([['clients', 'view'], ['clients-v2', 'view'], ['quotes', 'view']]);

        $d = app(ClientFichaData::class)->build($c, $u);
        $this->assertFalse($d['tabs']['cotizaciones']['denied']);
        $this->assertTrue($d['tabs']['cobranza']['denied']);
        $this->assertTrue($d['tabs']['historial']['denied']);
        $this->assertTrue($d['tabs']['negocios']['denied']);

        $this->actingAs($u)->get(route('admin.clients-v2.show', ['customer' => $c->id, 'tab' => 'cobranza']))
            ->assertOk()->assertSee('Tu rol no tiene permiso para ver esta información.');
    }
}
