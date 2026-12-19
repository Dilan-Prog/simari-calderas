<?php

namespace Tests\Feature\CarriersV2;

use App\Models\Delivery;
use App\Models\Pickup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\ShipmentsV2\LogisticsV2Helpers;
use Tests\TestCase;

/** Paqueterías v2 (Logistica-carriers.dc.html): hoja, filtros, activar/desactivar, ficha, copiar y eliminar. */
class CarriersV2Test extends TestCase
{
    use RefreshDatabase;
    use LogisticsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_listado_datos_y_filtros(): void
    {
        $u = $this->admin();
        $a = $this->carrier('Rápidos QA');
        $b = $this->carrier('Lentos QA', ['tracking_url_template' => null, 'is_active' => false]);
        $this->b2bShipment($u, ['carrier_id' => $a->id]);

        $this->actingAs($u)->get(route('admin.carriers-v2.index'))->assertOk()->assertSee('Índice de paqueterías')->assertSee('Nueva paquetería');

        $rows = collect($this->getJson(route('admin.carriers-v2.data', ['per_page' => 'all']))->assertOk()->json('rows'))->keyBy('id');
        $this->assertSame(1, $rows[$a->id]['ships']);
        $this->assertSame('Con rastreo', $rows[$a->id]['track_label']);
        $this->assertSame('Inactiva', $rows[$b->id]['state_label']);
        $this->assertSame(['view', 'edit', 'copy', 'ships', 'track', 'web', '-', 'toggle', 'delete'], array_column($rows[$a->id]['menu'], 'id'));
        $this->assertSame('https://rastreo.test/?guia=4471992031', collect($rows[$a->id]['menu'])->firstWhere('id', 'track')['url']);

        $ids = fn ($q) => collect($this->getJson(route('admin.carriers-v2.data', $q + ['per_page' => 'all']))->json('rows'))->pluck('id')->all();
        $this->assertContains($b->id, $ids(['track' => 'sin']));
        $this->assertNotContains($a->id, $ids(['track' => 'sin']));
        $this->assertNotContains($b->id, $ids(['est' => 'on']));
        $this->assertSame([$a->id], $ids(['q' => 'rápidos qa']));
    }

    public function test_activar_y_desactivar_en_lote(): void
    {
        $u = $this->admin();
        $a = $this->carrier('Uno QA');
        $b = $this->carrier('Dos QA', ['is_active' => false]);
        $this->actingAs($u)->postJson(route('admin.carriers-v2.bulk'), ['action' => 'deactivate', 'ids' => [$a->id, $b->id]])->assertOk()->assertJsonPath('done', 1);
        $this->assertFalse((bool) $a->fresh()->is_active);
        $this->postJson(route('admin.carriers-v2.bulk'), ['action' => 'activate', 'ids' => [$a->id, $b->id]])->assertOk()->assertJsonPath('done', 2);
        $this->assertTrue((bool) $b->fresh()->is_active);
    }

    public function test_crear_editar_copiar_con_validacion_e_historial(): void
    {
        $u = $this->admin();
        $dhl = $this->carrier('DHL QA', ['code' => 'DHLQA']);
        $this->actingAs($u)->get(route('admin.carriers-v2.create'))->assertOk()->assertSee('Nueva paquetería');
        $this->get(route('admin.carriers-v2.create', ['copy' => $dhl->id]))->assertOk()->assertSee('DHL QA (copia)')->assertSee('DHLQA-COPIA');

        $this->postJson(route('admin.carriers-v2.store'), ['name' => '', 'code' => 'dhlqa', 'initials' => 'ABCD', 'bg_color' => 'rojo', 'tracking_url_template' => 'rastreo.castores.com/?guia=', 'website' => 'www.x.mx'])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'code', 'initials', 'bg_color', 'tracking_url_template', 'website'])
            ->assertJsonFragment(['code' => ['El código «DHLQA» ya lo usa otra paquetería.']]);

        $res = $this->postJson(route('admin.carriers-v2.store'), ['name' => 'Castores QA', 'code' => 'castoresqa', 'initials' => 'ca', 'bg_color' => '#E6F4EA', 'text_color' => '#15803d', 'tracking_url_template' => 'https://castores.test/?guia=', 'is_active' => '1'])
            ->assertOk()->json();
        $c = Delivery::findOrFail($res['id']);
        $this->assertSame('CASTORESQA', $c->code);
        $this->assertSame('CA', $c->initials);
        $this->assertTrue((bool) $c->is_active);

        $this->putJson(route('admin.carriers-v2.update', $c->id), ['name' => 'Castores QA', 'code' => 'CASTORESQA', 'tracking_url_template' => 'https://otro.test/{guia}', 'is_active' => '0'])->assertOk();
        $c->refresh();
        $this->assertFalse((bool) $c->is_active);

        $this->get(route('admin.carriers-v2.show', $c->id))->assertOk()->assertSee('CASTORESQA')->assertSee('https://otro.test/4471992031')
            ->assertSee('Historial de cambios')->assertSee('Creó la paquetería');
        $this->get(route('admin.carriers-v2.edit', $c->id))->assertOk();
    }

    public function test_eliminar_bloquea_con_envios_confirma_con_codigo_y_alternativa(): void
    {
        $u = $this->admin();
        $used = $this->carrier('Usada QA');
        $this->b2bShipment($u, ['carrier_id' => $used->id]);
        $free = $this->carrier('Libre QA');
        $p = $this->pickup($u, ['carrier_id' => $free->id]);

        $d = $this->actingAs($u)->postJson(route('admin.carriers-v2.dependencies'), ['ids' => [$used->id]])->assertOk()->json();
        $this->assertSame(['1 envío usa esta paquetería'], $d['items'][0]['blockers']);
        $this->assertSame('USADAQA', $d['confirm']);
        $this->assertSame('Desactivar en su lugar', $d['alternative']['label']);
        $this->deleteJson(route('admin.carriers-v2.destroy'), ['ids' => [$used->id], 'confirm' => 'USADAQA'])->assertStatus(422);
        $this->postJson($d['alternative']['url'], $d['alternative']['body'])->assertOk();
        $this->assertFalse((bool) $used->fresh()->is_active);

        $d = $this->postJson(route('admin.carriers-v2.dependencies'), ['ids' => [$free->id]])->json();
        $this->assertSame([], $d['items'][0]['blockers']);
        $this->assertSame(['1 recolección queda sin paquetería'], $d['items'][0]['warnings']);
        $this->deleteJson(route('admin.carriers-v2.destroy'), ['ids' => [$free->id], 'confirm' => 'otro'])->assertStatus(422);
        $this->deleteJson(route('admin.carriers-v2.destroy'), ['ids' => [$free->id], 'confirm' => 'libreqa'])->assertOk()->assertJsonPath('deleted', [$free->id]);
        $this->assertNull(Delivery::find($free->id));
        $this->assertNull(Pickup::find($p->id)->carrier_id);
    }

    public function test_permisos(): void
    {
        $c = $this->carrier('Perm QA');
        $viewer = $this->userWith(['carriers' => ['view']]);
        $this->actingAs($viewer)->get(route('admin.carriers-v2.index'))->assertOk();
        $this->get(route('admin.carriers-v2.show', $c->id))->assertOk();
        $this->postJson(route('admin.carriers-v2.bulk'), ['action' => 'deactivate', 'ids' => [$c->id]])->assertForbidden();
        $this->putJson(route('admin.carriers-v2.update', $c->id), ['name' => 'x', 'code' => 'x'])->assertForbidden();
        $this->deleteJson(route('admin.carriers-v2.destroy'), ['ids' => [$c->id]])->assertForbidden();
    }
}
