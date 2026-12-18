<?php

namespace Tests\Feature\FunnelV2;

use App\Models\Setting;
use App\Support\SapFunnelUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /admin/embudo-de-venta clásico: con el Embudo v2 encendido lleva al tablero v2 (y su Configuración a la v2). */
class PreferClassicTest extends TestCase
{
    use RefreshDatabase;
    use FunnelV2Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->resetSettingCache();
    }

    public function test_tablero_clasico_lleva_al_v2_con_los_mismos_parametros(): void
    {
        $this->enableFunnelV2();
        $funnel = $this->makeFunnel();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.whatsapp-funnel.index', ['pipeline_id' => $funnel->id, 'open_conversation' => 7]))
            ->assertRedirect(route('admin.funnel-v2.index', ['pipeline_id' => $funnel->id, 'open_conversation' => 7]));
    }

    public function test_configuracion_clasica_lleva_a_la_v2_si_esta_encendida(): void
    {
        $this->enableFunnelV2();
        Setting::set(SapFunnelUi::SETTINGS_SETTING_KEY, '1');
        $this->resetSettingCache();

        $this->actingAs($this->makeAdmin())->get(route('admin.whatsapp-funnel.settings'))
            ->assertRedirect(route('admin.funnel-v2.settings.edit'));
    }

    public function test_sin_v2_clasica_embed_o_json_se_queda_en_la_clasica(): void
    {
        $this->makeFunnel();
        $admin = $this->makeAdmin();

        // Interruptor apagado: el clásico responde.
        $this->enableFunnelV2(false);
        $this->actingAs($admin)->get(route('admin.whatsapp-funnel.index'))->assertOk();

        $this->enableFunnelV2();
        $this->actingAs($admin)->get(route('admin.whatsapp-funnel.index', ['embed' => 1]))->assertOk();
        $this->actingAs($admin)->get(route('admin.whatsapp-funnel.index', ['clasica' => 1]))->assertOk();
        // ?clasica=1 se recuerda en la sesión.
        $this->actingAs($admin)->get(route('admin.whatsapp-funnel.index'))->assertOk();
    }
}
