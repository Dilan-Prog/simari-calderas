<?php

namespace Tests\Feature\ProductsV2;

use App\Models\HomeSection;
use App\Models\ProductDocument;
use App\Models\ProductImage;
use App\Models\ProductSectionAssignment;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/**
 * Brechas de la Ficha frente al diseño «2 · Barra SAP y Ficha»: contadores de pestaña,
 * Imprimir/Vista previa solo ícono en Editar y los ganchos de la galería
 * (selección múltiple, aviso de orden y barra de subida).
 */
class FichaGapsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSettingCache();
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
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

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => 'Administrador', 'phone' => '5555555555',
            'email' => 'admin-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX' . random_int(100000000, 999999999), 'role_id' => $role->id,
        ]);
    }

    private function editUrl(int $id, string $tab = 'informacion'): string
    {
        return route('admin.products-v2.show', ['id' => $id, 'modo' => 'editar', 'tab' => $tab]);
    }

    /** Extrae el contador de una pestaña: el <span data-sap-tab-count> dentro de su botón. */
    private function tabCount(string $html, string $key): ?string
    {
        if (!preg_match('/data-sap-tab="' . preg_quote($key, '/') . '"(.*?)<\/button>/s', $html, $m)) {
            return null;
        }
        if (!preg_match('/<span class="sap-tab__count" data-sap-tab-count\s*(hidden)?\s*>([^<]*)<\/span>/', $m[1], $c)) {
            return null;
        }

        return $c[1] === 'hidden' ? '' : trim($c[2]);
    }

    public function test_pestanas_muestran_contadores_de_imagenes_documentos_y_bloques(): void
    {
        $p = $this->makeProduct();
        ProductImage::create(['product_id' => $p->id, 'image_url' => 'https://cdn.example.test/a.jpg', 'sort_order' => 0]);
        ProductImage::create(['product_id' => $p->id, 'image_url' => 'https://cdn.example.test/b.jpg', 'sort_order' => 1]);
        ProductImage::create(['product_id' => $p->id, 'image_url' => 'https://cdn.example.test/c.jpg', 'sort_order' => 2]);
        ProductDocument::create(['product_id' => $p->id, 'type' => 'ficha', 'path' => 'docs/ficha.pdf', 'original_name' => 'ficha.pdf', 'created_at' => now()]);
        $tpl = HomeSection::create(['type' => 'faq', 'page' => HomeSection::PAGE_PRODUCT_TEMPLATE, 'zone' => HomeSection::ZONE_STACK, 'name' => 'Preguntas', 'sort_order' => 1, 'is_active' => true]);
        $own = HomeSection::create(['type' => 'text', 'page' => HomeSection::PAGE_PRODUCT_CUSTOM, 'zone' => HomeSection::ZONE_SIDEBAR, 'name' => 'Envío', 'sort_order' => 1, 'is_active' => true]);
        ProductSectionAssignment::create(['product_id' => $p->id, 'home_section_id' => $tpl->id, 'sort_order' => 1, 'is_visible' => true]);
        ProductSectionAssignment::create(['product_id' => $p->id, 'home_section_id' => $own->id, 'sort_order' => 2, 'is_visible' => false]);

        $html = $this->actingAs($this->admin())->get($this->editUrl($p->id))->assertOk()->getContent();

        $this->assertSame('3', $this->tabCount($html, 'imagenes'));
        $this->assertSame('1', $this->tabCount($html, 'especificaciones'));
        $this->assertSame('2', $this->tabCount($html, 'bloques'));
        // Las demás pestañas no llevan contador.
        $this->assertNull($this->tabCount($html, 'precio'));
    }

    public function test_contadores_en_cero_quedan_ocultos(): void
    {
        $p = $this->makeProduct();

        $html = $this->actingAs($this->admin())->get($this->editUrl($p->id))->assertOk()->getContent();

        $this->assertSame('', $this->tabCount($html, 'imagenes'));
        $this->assertSame('', $this->tabCount($html, 'especificaciones'));
        $this->assertSame('', $this->tabCount($html, 'bloques'));
    }

    public function test_crear_tambien_muestra_los_contadores_ocultos(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.products-v2.create'))->assertOk()->getContent();

        $this->assertSame('', $this->tabCount($html, 'imagenes'));
        $this->assertSame('', $this->tabCount($html, 'especificaciones'));
    }

    public function test_editar_imprimir_y_vista_previa_son_solo_icono(): void
    {
        $p = $this->makeProduct(['slug' => 'bomba-' . uniqid()]);

        $html = $this->actingAs($this->admin())->get($this->editUrl($p->id))->assertOk()->getContent();

        foreach (['print', 'preview'] as $id) {
            $this->assertMatchesRegularExpression(
                '/<(?:button|a)[^>]*class="[^"]*sap-btn--icon[^"]*"[^>]*data-sap-action="' . $id . '"|<(?:button|a)[^>]*data-sap-action="' . $id . '"[^>]*class="[^"]*sap-btn--icon/s',
                $html,
                "«{$id}» debe ser solo ícono en Editar"
            );
        }
        // Copiar, Eliminar e Historial siguen con texto.
        $this->assertDoesNotMatchRegularExpression('/<(?:button|a)[^>]*data-sap-action="history"[^>]*class="[^"]*sap-btn--icon/s', $html);
    }

    public function test_galeria_trae_seleccion_multiple_aviso_de_orden_y_barra_de_subida(): void
    {
        $p = $this->makeProduct();
        ProductImage::create(['product_id' => $p->id, 'image_url' => 'https://cdn.example.test/a.jpg', 'sort_order' => 0]);

        $res = $this->actingAs($this->admin())->get($this->editUrl($p->id, 'imagenes'))->assertOk();

        $res->assertSee('id="sapfImgSel"', false)
            ->assertSee('data-imgsel="start"', false)->assertSee('Mover al inicio', false)
            ->assertSee('data-imgsel="end"', false)->assertSee('Mover al final', false)
            ->assertSee('data-imgsel="remove"', false)
            ->assertSee('data-imgsel="clear"', false)
            ->assertSee('id="sapfOrderNote"', false)->assertSee('Orden modificado', false)
            ->assertSee('data-order-save', false)
            ->assertSee('id="sapfUploadBar"', false)
            ->assertSee('data-multiselect', false);
    }
}
