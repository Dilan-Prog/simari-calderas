<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Componentes Blade de la capa SAP: <x-sap.page>, <x-sap.f4-field>, <x-sap.tabs>.
 */
class SapComponentsTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string $roleName, array $permissions): User
    {
        $role = Role::create(['name_role' => $roleName, 'name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->attach($perm->id);
        }

        return User::create([
            'first_name' => 'Mariana', 'last_name' => 'Ramírez', 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private const PAGE = <<<'BLADE'
<x-sap.page title="Productos" :breadcrumb="$crumbs" :actions="$actions" back="/admin/productos-v2" classic-url="/admin/productos" status="Listo" mode="ver">
    <p>Contenido de prueba</p>
</x-sap.page>
BLADE;

    private function pageData(): array
    {
        return [
            'crumbs' => [
                ['label' => 'Ecommerce', 'url' => '/admin/directorios'],
                ['label' => 'Productos', 'url' => '/admin/productos-v2'],
                ['label' => 'Bombas', 'url' => '/x'],
                ['label' => 'Bomba centrífuga 3 HP', 'url' => null],
            ],
            'actions' => [
                ['id' => 'back', 'label' => 'Atrás', 'shortcut' => 'Alt+←', 'group' => 0],
                ['id' => 'create', 'label' => 'Crear', 'shortcut' => 'Ctrl+N', 'group' => 1, 'primary' => true],
                ['id' => 'edit', 'label' => 'Editar', 'group' => 1, 'enabled' => 'one'],
                ['id' => 'delete', 'label' => 'Eliminar', 'group' => 2, 'enabled' => 'any', 'permission' => ['products', 'delete'], 'danger' => true],
                ['id' => 'export', 'label' => 'Exportar', 'group' => 3, 'menu' => [['xlsx', 'Excel'], ['csv', 'CSV']]],
            ],
        ];
    }

    public function test_pagina_pinta_barra_de_acciones_ruta_y_barra_de_estado(): void
    {
        $this->actingAs($this->userWith('Administrador', []));
        $html = (string) $this->blade(self::PAGE, $this->pageData());

        $this->assertStringContainsString('data-sap-action="create"', $html);
        $this->assertStringContainsString('data-sap-shortcut="Ctrl+N"', $html);
        // Diseño aprobado: el botón naranja relleno es solo Guardar; Crear va sin relleno aunque traiga «primary».
        $this->assertMatchesRegularExpression('/class="sap-btn"\s+data-sap-action="create"/', $html);
        // Barra estándar y Ver | Editar segmentado (la ficha está en modo ver: «Ver» marcado).
        $this->assertStringContainsString('data-stb-bar', $html);
        $this->assertMatchesRegularExpression('/role="radiogroup"[^>]*>\s*<button[^>]*aria-checked="true"/s', $html);
        $this->assertStringContainsString('data-sap-action="delete"', $html);
        $this->assertMatchesRegularExpression('/data-sap-action="edit"[^>]*data-sap-enabled="one"[^>]*disabled/s', $html);
        $this->assertStringContainsString('data-sap-menu="[[&quot;xlsx&quot;,&quot;Excel&quot;]', $html);
        // Ruta con más de 3 niveles: el intermedio se recorta con «…» y el último va sin enlace.
        $this->assertStringContainsString('title="Productos › Bombas"', $html);
        $this->assertStringContainsString('aria-current="page" title="Bomba centrífuga 3 HP"', $html);
        $this->assertStringContainsString('data-sap-statusbar', $html);
        $this->assertStringContainsString('data-sap-initial-status="Listo"', $html);
        $this->assertStringNotContainsString('Volver a la vista clásica', $html);
        $this->assertStringContainsString('Contenido de prueba', $html);
        $this->assertStringContainsString('Mariana Ramírez', $html);
    }

    public function test_sin_permiso_el_boton_no_aparece(): void
    {
        $this->actingAs($this->userWith('Vendedor', [['products', 'view']]));
        $html = (string) $this->blade(self::PAGE, $this->pageData());

        $this->assertStringNotContainsString('data-sap-action="delete"', $html);
        $this->assertStringContainsString('data-sap-action="create"', $html);
    }

    public function test_campo_f4_simple_y_multiple(): void
    {
        Setting::set('ui.sap_products', '1');
        $this->actingAs($this->userWith('Administrador', []));
        $html = (string) $this->blade(
            '<x-sap.f4-field name="brand_id" label="Marca" entity="brands" value="7" display="Grundfos" required />' .
            '<x-sap.f4-field name="tags" label="Etiquetas" entity="tags" multi :display="$tags" :max-chips="2" />',
            ['tags' => [['id' => 'a', 'label' => 'Agua'], ['id' => 'b', 'label' => 'Bombas'], ['id' => 'c', 'label' => 'Calor']]]
        );

        $this->assertStringContainsString('name="brand_id" value="7"', $html);
        $this->assertStringContainsString('value="Grundfos"', $html);
        $this->assertStringContainsString('data-url="' . route('admin.products-v2.f4', 'brands') . '"', $html);
        $this->assertStringContainsString('name="tags[]" value="c"', $html);
        $this->assertStringContainsString('+1', $html);
        $this->assertStringContainsString('sap-label__req', $html);
    }

    public function test_pestanas_respetan_tab_de_la_url(): void
    {
        $tabs = [['key' => 'informacion', 'label' => 'Información básica'], ['key' => 'precio', 'label' => 'Precio e inventario', 'badge' => ['type' => 'error', 'value' => 2]]];
        $this->get('/?tab=precio'); // fija la petición actual con ?tab=
        request()->query->set('tab', 'precio');
        $html = (string) $this->blade('<x-sap.tabs :tabs="$tabs" active="informacion" page-key="ficha" />', ['tabs' => $tabs]);

        $this->assertStringContainsString('data-active="precio"', $html);
        $this->assertMatchesRegularExpression('/data-sap-tab="precio"\s+aria-selected="true"/', $html);
        $this->assertStringContainsString('data-type="error"', $html);
        $this->assertStringContainsString('data-page-key="ficha"', $html);
    }
}
