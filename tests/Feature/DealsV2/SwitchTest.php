<?php

namespace Tests\Feature\DealsV2;

use App\Models\Setting;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Interruptor de Negocios v2 / Pipelines v2, redirecciones de las clásicas y navegación. */
class SwitchTest extends TestCase
{
    use RefreshDatabase;
    use DealsV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('ui.sap_deals', '0');
        Setting::set('ui.sap_deals_default', '0');
        $this->resetSettingCache();
        AdminNav::flush();
    }

    public function test_apagado_las_rutas_nuevas_dan_404_y_las_clasicas_siguen(): void
    {
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->actingAs($admin)->get(route('admin.deals-v2.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.pipelines-v2.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.deals.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.deals.show', $deal))->assertOk();
    }

    public function test_encendido_sin_el_modulo_deals_v2_da_404(): void
    {
        $this->enableDealsV2();
        $user = $this->userWith([['deals', 'view'], ['pipeline', 'view']]);

        $this->actingAs($user)->get(route('admin.deals-v2.index'))->assertNotFound();
        $this->actingAs($user)->get(route('admin.pipelines-v2.index'))->assertNotFound();
    }

    public function test_pipelines_v2_exige_el_permiso_pipeline(): void
    {
        $this->enableDealsV2();
        $user = $this->userWith([['deals', 'view'], ['deals-v2', 'view']]);

        $this->actingAs($user)->get(route('admin.deals-v2.index'))->assertOk();
        // Sin el permiso de datos `pipeline` el middleware de permisos no lo deja pasar (redirige, como en todo el panel).
        $this->assertNotSame(200, $this->actingAs($user)->get(route('admin.pipelines-v2.index'))->getStatusCode());
    }

    public function test_predeterminada_redirige_las_clasicas_y_clasica_1_se_queda(): void
    {
        $this->enableDealsV2(true);
        $admin = $this->makeAdmin();
        [$p, $s] = $this->makePipeline();
        $deal = $this->makeDeal($p, $s[0]);

        $this->actingAs($admin)->get(route('admin.deals.index'))->assertRedirect(route('admin.deals-v2.index'));
        $this->actingAs($admin)->get(route('admin.deals.show', $deal))->assertRedirect(route('admin.deals-v2.show', $deal));
        $this->actingAs($admin)->get(route('admin.deals.edit', $deal))->assertRedirect(route('admin.deals-v2.edit', $deal));
        $this->actingAs($admin)->get(route('admin.deals.create'))->assertRedirect(route('admin.deals-v2.create'));
        $this->actingAs($admin)->get(route('admin.pipelines.index'))->assertRedirect(route('admin.pipelines-v2.index'));

        // El JSON del drawer clásico nunca se redirige.
        $this->actingAs($admin)->getJson(route('admin.deals.show', $deal))->assertOk()->assertJsonPath('id', $deal->id);

        $this->actingAs($admin)->get(route('admin.deals.index', ['clasica' => 1]))->assertOk();
        $this->actingAs($admin)->get(route('admin.deals.index'))->assertOk();
    }

    public function test_la_navegacion_apunta_a_v2_con_el_interruptor(): void
    {
        $admin = $this->makeAdmin();
        $find = function (string $key) use ($admin) {
            AdminNav::flush();
            foreach (app(AdminNav::class)->tree($admin) as $sec) {
                foreach ($sec['modules'] as $m) {
                    if ($m['key'] === $key) {
                        return $m;
                    }
                }
            }

            return null;
        };

        $this->assertSame(route('admin.deals.index'), $find('ventas.deals')['url']);
        $this->assertSame(route('admin.pipelines.index'), $find('ventas.pipelines')['url']);

        $this->enableDealsV2();
        $this->assertSame(route('admin.deals-v2.index'), $find('ventas.deals')['url']);
        $this->assertSame(route('admin.pipelines-v2.index'), $find('ventas.pipelines')['url']);
        $this->assertContains('ventas.deals.trash', array_column($find('ventas.deals')['actions'], 'key'));
    }
}
