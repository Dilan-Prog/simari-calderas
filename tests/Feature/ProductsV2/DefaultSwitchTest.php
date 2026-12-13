<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesCatalogFixtures;
use Tests\TestCase;

/** Fase 7: `ui.sap_products_default` lleva las pantallas clásicas a la vista nueva, con salida a la clásica. */
class DefaultSwitchTest extends TestCase
{
    use RefreshDatabase;
    use CreatesCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
    }

    private function admin(): User
    {
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function settings(string $ui, string $default): void
    {
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => $ui]);
        Setting::updateOrCreate(['key' => SapUi::DEFAULT_KEY], ['value' => $default]);
        $this->resetSettingCache();
    }

    public function test_sin_el_ajuste_la_clasica_no_redirige(): void
    {
        $this->settings('1', '0');
        $this->actingAs($this->admin())->get(route('admin.products.index'))->assertOk();
    }

    public function test_con_el_ajuste_redirige_listado_crear_y_editar(): void
    {
        $this->settings('1', '1');
        $product = $this->makeProduct();
        $this->actingAs($this->admin());

        $this->get(route('admin.products.index', ['q' => 'x']))->assertRedirect(route('admin.products-v2.index', ['q' => 'x']));
        $this->get(route('admin.products.create'))->assertRedirect(route('admin.products-v2.create'));
        $this->get(route('admin.products.edit', $product->id))
            ->assertRedirect(route('admin.products-v2.show', ['id' => $product->id, 'modo' => 'editar']));
    }

    public function test_clasica_1_se_queda_en_la_clasica_hasta_abrir_la_nueva(): void
    {
        $this->settings('1', '1');
        $this->actingAs($this->admin());

        $this->get(route('admin.products.index', ['clasica' => 1]))->assertOk();
        $this->get(route('admin.products.index'))->assertOk();

        $this->get(route('admin.products-v2.index'))->assertOk();
        $this->get(route('admin.products.index'))->assertRedirect();
    }

    public function test_si_la_vista_nueva_esta_apagada_no_redirige_aunque_este_el_ajuste(): void
    {
        $this->settings('0', '1');
        $this->actingAs($this->admin())->get(route('admin.products.index'))->assertOk();
    }

    private function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
    }
}
