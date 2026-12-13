<?php

namespace Tests\Feature\ProductsV2;

use App\Models\ProductDraft;
use App\Models\ProductLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2, fase 6: borrador como versión aparte (no toca lo publicado hasta publicarlo). */
class DraftTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;
    use Ficha6Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        $this->enableSap();
    }

    /** Lo que manda la ficha al guardar el borrador: pares [nombre, valor] de FormData. */
    private function entries(array $payload): array
    {
        $out = [];
        foreach ($payload as $k => $v) {
            if (in_array($k, ['_method', 'expected_updated_at'], true)) {
                continue;
            }
            if (is_array($v)) {
                foreach ($v as $item) {
                    $out[] = [$k . '[]', (string) $item];
                }
            } else {
                $out[] = [$k, (string) $v];
            }
        }

        return $out;
    }

    public function test_guardar_borrador_no_toca_lo_publicado_y_se_ve_en_la_pestana(): void
    {
        $p = $this->product();
        $user = $this->editor();

        $res = $this->actingAs($user)->postJson(route('admin.products-v2.draft.store', $p->id), [
            'entries' => $this->entries($this->fichaPayload($p, ['name' => 'Bomba 30 HP', 'price' => '12000.00', 'spec_key' => ['Potencia'], 'spec_value' => ['30 HP']])),
            'state' => ['fields' => [['name', 'Bomba 30 HP', 0]]],
            'base_updated_at' => $p->updated_at->toIso8601String(),
        ]);
        $res->assertOk()->assertJsonPath('ok', true);
        $labels = collect($res->json('draft.rows'))->pluck('label')->all();
        $this->assertContains('Nombre', $labels);
        $this->assertContains('Precio de venta', $labels);
        $this->assertContains('Especificaciones', $labels);
        $this->assertNotContains('SKU', $labels);

        $fresh = $p->fresh();
        $this->assertSame('Bomba centrífuga 20 HP', $fresh->name);
        $this->assertEquals(9500, (float) $fresh->price);

        $this->actingAs($user)->get(route('admin.products-v2.show', ['id' => $p->id, 'tab' => 'borrador']))
            ->assertOk()
            ->assertSee('Cambios en borrador · ' . count($labels) . ' campos')
            ->assertSee('Bomba 30 HP')
            ->assertSee('Publicar cambios')
            ->assertSee('Descartar borrador');

        // Otro usuario no ve el borrador ajeno.
        $this->actingAs($this->editor('Jorge', 'Luna'))->get(route('admin.products-v2.show', ['id' => $p->id, 'tab' => 'borrador']))
            ->assertOk()->assertSee('Sin cambios en borrador')->assertDontSee('Bomba 30 HP');
    }

    public function test_publicar_borrador_aplica_los_cambios_y_lo_borra(): void
    {
        $p = $this->product();
        $user = $this->editor();
        $this->actingAs($user)->postJson(route('admin.products-v2.draft.store', $p->id), [
            'entries' => $this->entries($this->fichaPayload($p, ['name' => 'Bomba 30 HP', 'price' => '12000.00'])),
            'base_updated_at' => $p->updated_at->toIso8601String(),
        ])->assertOk();

        $this->actingAs($user)->postJson(route('admin.products-v2.draft.publish', $p->id))
            ->assertOk()->assertJsonPath('ok', true);

        $fresh = $p->fresh();
        $this->assertSame('Bomba 30 HP', $fresh->name);
        $this->assertEquals(12000, (float) $fresh->price);
        $this->assertSame(0, ProductDraft::count());
    }

    public function test_publicar_si_lo_publicado_cambio_despues_responde_409_y_no_pisa(): void
    {
        $p = $this->product();
        $user = $this->editor();
        $this->actingAs($user)->postJson(route('admin.products-v2.draft.store', $p->id), [
            'entries' => $this->entries($this->fichaPayload($p, ['name' => 'Desde el borrador'])),
            'base_updated_at' => $p->updated_at->toIso8601String(),
        ])->assertOk();

        // Otro usuario guarda después.
        $this->travel(5)->seconds();
        $p->forceFill(['name' => 'Cambio de otro'])->save();

        $this->actingAs($user)->get(route('admin.products-v2.show', ['id' => $p->id, 'tab' => 'borrador']))
            ->assertSee('Lo publicado cambió después de que guardaste este borrador');

        $this->actingAs($user)->postJson(route('admin.products-v2.draft.publish', $p->id))->assertStatus(409);
        $this->assertSame('Cambio de otro', $p->fresh()->name);
        $this->assertSame(1, ProductDraft::count());
    }

    public function test_publicar_con_bloqueo_de_otro_responde_423_y_validacion_422(): void
    {
        $p = $this->product();
        $user = $this->editor();
        $other = $this->editor('Jorge', 'Luna');

        $this->actingAs($user)->postJson(route('admin.products-v2.draft.store', $p->id), [
            'entries' => $this->entries($this->fichaPayload($p, ['name' => ''])),
            'base_updated_at' => $p->updated_at->toIso8601String(),
        ])->assertOk();
        $this->actingAs($user)->postJson(route('admin.products-v2.draft.publish', $p->id))
            ->assertStatus(422)->assertJsonStructure(['errors' => ['name']]);

        $this->actingAs($user)->postJson(route('admin.products-v2.draft.store', $p->id), [
            'entries' => $this->entries($this->fichaPayload($p, ['name' => 'Bien'])),
            'base_updated_at' => $p->updated_at->toIso8601String(),
        ])->assertOk();
        ProductLock::acquire($p->id, $other->id);
        $this->actingAs($user)->postJson(route('admin.products-v2.draft.publish', $p->id))->assertStatus(423);
        $this->assertSame('Bomba centrífuga 20 HP', $p->fresh()->name);
    }

    public function test_descartar_borrador_y_editar_ofrece_continuar(): void
    {
        $p = $this->product();
        $user = $this->editor();
        $this->actingAs($user)->postJson(route('admin.products-v2.draft.store', $p->id), [
            'entries' => $this->entries($this->fichaPayload($p, ['name' => 'Bomba 30 HP'])),
            'state' => ['fields' => [['name', 'Bomba 30 HP', 0]]],
        ])->assertOk();

        // Al entrar a Editar, la ficha recibe el borrador (con su estado) para ofrecer «Continuar / Descartar».
        $html = $this->actingAs($user)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))
            ->assertOk()->assertSee('Guardar borrador')->getContent();
        $this->assertStringContainsString('"state":{"fields":[["name","Bomba 30 HP",0]]}', $html);

        $this->actingAs($user)->deleteJson(route('admin.products-v2.draft.destroy', $p->id))->assertOk();
        $this->assertSame(0, ProductDraft::count());
    }

    public function test_crear_sigue_guardando_como_borrador_inactivo(): void
    {
        $this->actingAs($this->editor())->get(route('admin.products-v2.create'))
            ->assertOk()->assertSee('Guardar como borrador')->assertSee('No aparece: se guarda inactivo.');
    }
}
