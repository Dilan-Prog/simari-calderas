<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\Permission;
use App\Models\Products;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\SapUi;

/** Ayudas compartidas por las pruebas de la fase 6 de la ficha (bloqueo, borrador, plantillas). */
trait Ficha6Helpers
{
    protected function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
    }

    protected function enableSap(): void
    {
        Setting::updateOrCreate(['key' => SapUi::SETTING_KEY], ['value' => '1']);
        $this->resetSettingCache();
    }

    protected function userWithRole(string $roleName, array $permissions = [], string $first = 'Ana', string $last = 'López'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return User::create([
            'first_name' => $first, 'last_name' => $last, 'position' => $roleName, 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -10)), 'role_id' => $role->id,
        ]);
    }

    protected function admin(string $first = 'Ana', string $last = 'Ruiz'): User
    {
        return $this->userWithRole('Administrador', [], $first, $last);
    }

    protected function editor(string $first = 'Mariana', string $last = 'Reyes'): User
    {
        return $this->userWithRole('Catálogo', [['products', 'view'], ['products', 'edit'], ['products', 'create'], ['products-v2', 'view']], $first, $last);
    }

    protected function product(array $overrides = []): Products
    {
        $brand = Brand::create(['name' => 'Siemens', 'slug' => 'siemens-' . uniqid(), 'is_active' => true]);

        return $this->makeProduct(array_merge(['name' => 'Bomba centrífuga 20 HP', 'brand_id' => $brand->id, 'price' => 9500, 'cost' => 6000], $overrides))->fresh();
    }

    /** Lo que manda products-ficha.js a update (mismos nombres de la vista clásica). */
    protected function fichaPayload(Products $p, array $overrides = []): array
    {
        return array_merge([
            'name' => $p->name, 'sku' => $p->sku, 'slug' => $p->slug, 'brand_id' => $p->brand_id, 'category_id' => $p->category_id,
            'additional_categories_present' => '1', 'availability' => 'available',
            'price' => '9500.00', 'cost' => '6000.00', 'currency' => 'MXN', 'price_includes_tax' => '1',
            'stock' => '5', 'stock_unit' => 'pieza', 'tags' => '',
            'is_active' => '1', 'publish_on_website' => '1', 'show_in_merchant_center' => '1', 'is_featured' => '0',
            'is_new' => '0', 'is_recommended' => '0', 'accepts_msi' => '0', 'is_canonical' => '1', 'redirect_old_slug' => '1',
            'expected_updated_at' => $p->updated_at->toIso8601String(),
            '_method' => 'PUT',
        ], $overrides);
    }
}
