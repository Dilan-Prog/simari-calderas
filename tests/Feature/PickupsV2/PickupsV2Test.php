<?php

namespace Tests\Feature\PickupsV2;

use App\Models\Pickup;
use App\Models\PickupStatusLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Feature\ShipmentsV2\LogisticsV2Helpers;
use Tests\TestCase;

/** Recolecciones v2 (Logistica-pickups.dc.html): hoja, filtros, lote, ficha, evidencia, estatus y eliminar. */
class PickupsV2Test extends TestCase
{
    use RefreshDatabase;
    use LogisticsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_listado_datos_filtros_y_kpis(): void
    {
        $u = $this->admin('Carlos');
        $a = $this->pickup($u, ['driver_user_id' => $u->id]);
        $b = $this->pickup($u, ['type' => 'pedidos', 'scheduled_date' => today()->addMonths(2)->toDateString(), 'address' => 'Av. Juárez 1']);

        $this->actingAs($u)->get(route('admin.pickups-v2.index'))->assertOk()->assertSee('Índice de recolecciones')->assertSee('Nueva recolección');

        $d = $this->getJson(route('admin.pickups-v2.data'))->assertOk()->json();
        $this->assertSame(2, $d['total']);
        $row = collect($d['rows'])->firstWhere('id', $a->id);
        $this->assertMatchesRegularExpression('/^REC-\d{4}-\d{4}$/', $row['number']);
        $this->assertSame('Material', $row['type_label']);
        $this->assertStringContainsString('10 saco · Resina catiónica 10 sacos', $row['what']);
        $this->assertSame('Pendiente', $row['evidence_label']);
        $this->assertSame('Programada', $row['status_label']);
        $this->assertSame('Carlos Test', $row['crew']);
        $this->assertContains('mobile', array_column($row['menu'], 'id'));

        $ids = fn ($q) => collect($this->getJson(route('admin.pickups-v2.data', $q))->json('rows'))->pluck('id')->all();
        $this->assertSame([$a->id], $ids(['d' => 'hoy']));
        $this->assertSame([$b->id], $ids(['drv' => 'none']));
        $this->assertSame([$b->id], $ids(['type' => 'pedidos']));
        $this->assertSame([$b->id], $ids(['q' => 'juárez']));
        $this->assertSame('2', collect($d['kpis'])->firstWhere('key', 'programadas')['value']);
    }

    public function test_lote_asignar_chofer_y_cambiar_estatus(): void
    {
        $u = $this->admin();
        $a = $this->pickup($u);
        $b = $this->pickup($u);
        app(\App\Services\PickupService::class)->changeStatus($b, 'cancelada', null, $u->id);

        $r = $this->actingAs($u)->postJson(route('admin.pickups-v2.bulk'), ['action' => 'driver', 'ids' => [$a->id, $b->id], 'driver_user_id' => $u->id])->assertOk()->json();
        $this->assertSame([$a->id], $r['done']);
        $this->assertSame($u->id, $a->fresh()->driver_user_id);
        $this->assertNull($b->fresh()->driver_user_id);

        $this->postJson(route('admin.pickups-v2.status'), ['ids' => [$a->id], 'status' => 'incidencia'])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->postJson(route('admin.pickups-v2.status'), ['ids' => [$a->id], 'status' => 'en_ruta'])->assertOk();
        $this->assertSame('en_ruta', $a->fresh()->status);
        $this->postJson(route('admin.pickups-v2.status'), ['ids' => [$b->id], 'status' => 'en_ruta'])->assertStatus(422);
    }

    public function test_crear_y_editar_con_validacion_del_diseno(): void
    {
        $u = $this->admin();
        $order = $this->salesOrder($u, 'REQ-2026-0500');
        $this->actingAs($u)->get(route('admin.pickups-v2.create'))->assertOk()->assertSee('Nueva recolección')->assertSee('Cargar partidas pendientes');

        $this->postJson(route('admin.pickups-v2.store'), ['type' => '', 'address' => '', 'scheduled_date' => '', 'contact_phone' => '123', 'time_window' => '9-13'])
            ->assertStatus(422)->assertJsonValidationErrors(['type', 'address', 'scheduled_date', 'contact_phone', 'time_window']);

        $res = $this->postJson(route('admin.pickups-v2.store'), [
            'type' => 'pedidos', 'customer_id' => $order->customer_id, 'address' => 'Calle 5', 'scheduled_date' => '20/12/2026', 'time_window' => '9:00-13:00',
            'contact_phone' => '442 215 8890', 'driver_user_id' => $u->id,
            'items' => [['description' => 'Caldera 10HP', 'quantity' => '1', 'unit' => 'pza', 'sales_order_id' => $order->id], ['description' => '', 'quantity' => '']],
        ])->assertOk()->json();
        $p = Pickup::findOrFail($res['id']);
        $this->assertSame('2026-12-20', $p->scheduled_date->toDateString());
        $this->assertSame('9:00 - 13:00', $p->time_window);
        $this->assertSame(1, $p->items()->count());
        $this->assertSame(1, PickupStatusLog::where('pickup_id', $p->id)->count());

        $this->get(route('admin.pickups-v2.show', $p->id))->assertOk()->assertSee($p->number)->assertSee('Caldera 10HP')->assertSee('Fotos de evidencia');
        $this->get(route('admin.pickups-v2.edit', $p->id))->assertOk();

        $this->putJson(route('admin.pickups-v2.update', $p->id), ['type' => 'material', 'address' => 'Otra', 'scheduled_date' => '2026-12-21', 'items' => []])->assertOk();
        $this->assertSame('material', $p->fresh()->type);
        $this->assertSame(0, $p->items()->count());

        app(\App\Services\PickupService::class)->changeStatus($p->fresh(), 'cancelada', null, $u->id);
        $this->get(route('admin.pickups-v2.edit', $p->id))->assertRedirect(route('admin.pickups-v2.show', $p->id));
        $this->putJson(route('admin.pickups-v2.update', $p->id), ['type' => 'material', 'address' => 'x', 'scheduled_date' => '2026-12-21'])->assertStatus(422);
    }

    public function test_evidencia_subir_y_quitar(): void
    {
        $u = $this->admin();
        $p = $this->pickup($u);
        $this->actingAs($u)->post(route('admin.pickups-v2.evidences.store', $p->id), ['photo' => UploadedFile::fake()->image('ev.jpg', 400, 300), 'caption' => 'Carga lista'], ['Accept' => 'application/json'])
            ->assertOk();
        $ev = $p->evidences()->firstOrFail();
        $this->assertSame('Carga lista', $ev->caption);
        $this->getJson(route('admin.pickups-v2.data'))->assertJsonPath('rows.0.evidence_label', '1 foto');
        $this->deleteJson(route('admin.pickups-v2.evidences.destroy', [$p->id, $ev->id]))->assertOk();
        $this->assertSame(0, $p->evidences()->count());
        File::deleteDirectory(public_path("uploads/pickups/{$p->id}"));
        File::deleteDirectory(storage_path("app/public/pickups/{$p->id}"));
    }

    public function test_eliminar_reglas_y_alternativa_cancelar(): void
    {
        $u = $this->admin();
        $ok = $this->pickup($u);
        $bad = $this->pickup($u);
        app(\App\Services\PickupService::class)->changeStatus($bad, 'en_ruta', null, $u->id);

        $d = $this->actingAs($u)->postJson(route('admin.pickups-v2.dependencies'), ['ids' => [$bad->id]])->assertOk()->json();
        $this->assertNotEmpty($d['items'][0]['blockers']);
        $this->assertSame('Cambiar estatus a Cancelada', $d['alternative']['label']);
        $this->postJson($d['alternative']['url'], $d['alternative']['body'])->assertOk();
        $this->assertSame('cancelada', $bad->fresh()->status);

        $d = $this->postJson(route('admin.pickups-v2.dependencies'), ['ids' => [$ok->id]])->json();
        $this->assertSame([], $d['items'][0]['blockers']);
        $this->assertStringContainsString('1 partida', $d['items'][0]['warnings'][0]);

        $r = $this->deleteJson(route('admin.pickups-v2.destroy'), ['ids' => [$ok->id, $bad->id]])->assertOk()->json();
        $this->assertEqualsCanonicalizing([$ok->id, $bad->id], $r['deleted']);
        $this->assertSame(0, Pickup::count());

        $c = $this->pickup($u);
        app(\App\Services\PickupService::class)->changeStatus($c, 'recolectada', null, $u->id);
        $this->deleteJson(route('admin.pickups-v2.destroy'), ['ids' => [$c->id]])->assertStatus(422);
    }

    public function test_permisos(): void
    {
        $p = $this->pickup($this->admin());
        $viewer = $this->userWith(['pickups' => ['view']]);
        $this->actingAs($viewer)->get(route('admin.pickups-v2.index'))->assertOk();
        $this->get(route('admin.pickups-v2.show', $p->id))->assertOk();
        $this->postJson(route('admin.pickups-v2.bulk'), ['action' => 'driver', 'ids' => [$p->id]])->assertForbidden();
        $this->deleteJson(route('admin.pickups-v2.destroy'), ['ids' => [$p->id]])->assertForbidden();
        $this->assertSame(['view', 'route'], array_column($this->getJson(route('admin.pickups-v2.data'))->json('rows.0.menu'), 'id'));
    }
}
