<?php

namespace Tests\Feature\ProductsV2;

use App\Models\ProductLock;
use App\Models\SystemLog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/** Productos v2, fase 6: bloqueo completo de edición de la ficha. */
class LockTest extends TestCase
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

    public function test_entrar_a_editar_toma_el_bloqueo_y_otro_usuario_queda_en_solo_ver(): void
    {
        $p = $this->product();
        $mariana = $this->editor('Mariana', 'Reyes');
        $jorge = $this->editor('Jorge', 'Luna');

        $this->actingAs($mariana)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar', 'tab' => 'precio']))
            ->assertOk()->assertSee('data-mode="editar"', false);
        $lock = ProductLock::find($p->id);
        $this->assertNotNull($lock);
        $this->assertSame($mariana->id, (int) $lock->user_id);
        $this->assertSame('precio', $lock->tab);

        $this->actingAs($jorge)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))
            ->assertOk()
            ->assertSee('data-mode="ver"', false)
            ->assertSee('Este producto está en edición')
            ->assertSee('Mariana Reyes está editando este producto desde las')
            ->assertSee('Precio e inventario')
            ->assertSee('Avisarme cuando termine')
            ->assertSee('Solo ver')
            ->assertDontSee('Tomar el control');   // no es administrador

        // Abrir en Ver (página de objeto SAP) muestra el aviso, sin diálogo.
        $this->actingAs($jorge)->get(route('admin.products-v2.show', $p->id))
            ->assertOk()->assertViewIs('admin.products-v2.ver.show')
            ->assertSee('Mariana Reyes está editando este producto')->assertDontSee('id="sapfLockDialog"', false);
    }

    public function test_guardar_con_bloqueo_de_otro_responde_423_pero_la_app_movil_no_se_bloquea(): void
    {
        $p = $this->product();
        $mariana = $this->editor('Mariana', 'Reyes');
        $jorge = $this->editor('Jorge', 'Luna');
        ProductLock::acquire($p->id, $mariana->id, 'informacion');

        $this->actingAs($jorge)->postJson(route('admin.products.update', $p->id), $this->fichaPayload($p, ['name' => 'Otro nombre']))
            ->assertStatus(423)->assertJsonPath('lock.by', 'Mariana Reyes');
        $this->assertSame('Bomba centrífuga 20 HP', $p->fresh()->name);

        // Quien tiene el bloqueo sí guarda.
        $this->actingAs($mariana)->postJson(route('admin.products.update', $p->id), $this->fichaPayload($p, ['name' => 'Bomba 25 HP']))
            ->assertOk();
        $this->assertSame('Bomba 25 HP', $p->fresh()->name);

        // La app móvil llama a update con una sub-petición /movil/panel: nunca se bloquea.
        $p = $p->fresh();
        $sub = \Illuminate\Http\Request::create('/movil/panel', 'POST', $this->fichaPayload($p, ['name' => 'Desde la app', 'expected_updated_at' => null]), [], [], ['HTTP_ACCEPT' => 'application/json']);
        $sub->setUserResolver(fn () => $jorge);
        $this->actingAs($jorge);
        $res = app()->call([app(\App\Http\Controllers\Backend\ProductController::class), 'update'], ['request' => $sub, 'id' => (string) $p->id]);
        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame('Desde la app', $p->fresh()->name);
    }

    public function test_el_bloqueo_vence_sin_latido_o_sin_actividad(): void
    {
        $p = $this->product();
        $mariana = $this->editor('Mariana', 'Reyes');
        $jorge = $this->editor('Jorge', 'Luna');
        ProductLock::acquire($p->id, $mariana->id);

        ProductLock::whereKey($p->id)->update(['heartbeat_at' => Carbon::now()->subSeconds(ProductLock::HEARTBEAT_TTL + 5)]);
        $this->assertNull(ProductLock::heldByOther($p->id, $jorge->id));

        ProductLock::whereKey($p->id)->update(['heartbeat_at' => Carbon::now(), 'activity_at' => Carbon::now()->subMinutes(31)]);
        $this->assertNull(ProductLock::heldByOther($p->id, $jorge->id));

        // Libre: Jorge entra y lo toma.
        $this->actingAs($jorge)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))->assertSee('data-mode="editar"', false);
        $this->assertSame($jorge->id, (int) ProductLock::find($p->id)->user_id);
    }

    public function test_latido_estatus_y_soltar(): void
    {
        $p = $this->product();
        $mariana = $this->editor('Mariana', 'Reyes');
        $jorge = $this->editor('Jorge', 'Luna');

        $this->actingAs($mariana)->postJson(route('admin.products-v2.lock.acquire', $p->id), ['tab' => 'organizacion'])->assertOk()->assertJson(['ok' => true]);
        $this->actingAs($mariana)->postJson(route('admin.products-v2.lock.heartbeat', $p->id), ['tab' => 'precio', 'active' => true])
            ->assertOk()->assertJson(['owned' => true]);
        $this->assertSame('precio', ProductLock::find($p->id)->tab);

        $this->actingAs($jorge)->getJson(route('admin.products-v2.lock.status', $p->id))
            ->assertOk()->assertJson(['locked' => true, 'by' => 'Mariana Reyes', 'tab' => 'Precio e inventario']);
        $this->actingAs($jorge)->postJson(route('admin.products-v2.lock.acquire', $p->id))->assertStatus(423);
        $this->actingAs($jorge)->postJson(route('admin.products-v2.lock.heartbeat', $p->id))->assertStatus(423)->assertJson(['owned' => false]);

        // Soltar solo suelta el propio.
        $this->actingAs($jorge)->postJson(route('admin.products-v2.lock.release', $p->id))->assertOk();
        $this->assertNotNull(ProductLock::find($p->id));
        $this->actingAs($mariana)->postJson(route('admin.products-v2.lock.release', $p->id))->assertOk();
        $this->assertNull(ProductLock::find($p->id));
        $this->actingAs($jorge)->getJson(route('admin.products-v2.lock.status', $p->id))->assertOk()->assertJson(['locked' => false]);
    }

    public function test_solo_un_administrador_toma_el_control_y_queda_en_bitacora(): void
    {
        $p = $this->product();
        $mariana = $this->editor('Mariana', 'Reyes');
        $jorge = $this->editor('Jorge', 'Luna');
        $admin = $this->admin('Laura', 'Admin');
        ProductLock::acquire($p->id, $mariana->id);

        $this->actingAs($jorge)->postJson(route('admin.products-v2.lock.takeover', $p->id))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.products-v2.show', ['id' => $p->id, 'modo' => 'editar']))->assertSee('Tomar el control');
        $this->actingAs($admin)->postJson(route('admin.products-v2.lock.takeover', $p->id))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame($admin->id, (int) ProductLock::find($p->id)->user_id);
        $this->assertTrue(SystemLog::where('entity_type', 'product')->where('entity_id', $p->id)->where('action', 'lock_taken_over')->exists());

        // Mariana se entera en su siguiente latido.
        $this->actingAs($mariana)->postJson(route('admin.products-v2.lock.heartbeat', $p->id))->assertStatus(423)->assertJson(['owned' => false, 'by' => 'Laura Admin']);
    }
}
