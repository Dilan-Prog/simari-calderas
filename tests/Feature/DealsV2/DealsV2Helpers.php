<?php

namespace Tests\Feature\DealsV2;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\Permission;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Utilidades compartidas de las pruebas de Negocios y Pipelines (clásico y v2). */
trait DealsV2Helpers
{
    protected function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
        Cache::flush();
    }

    protected function makeAdmin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->makeUser($role);
    }

    protected function makeUser(Role $role, string $first = 'Mariana', string $last = 'Reyes'): User
    {
        return User::create([
            'first_name' => $first, 'last_name' => $last, 'position' => 'A', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    protected function grant(Role $role, string $module, array $actions): void
    {
        foreach ($actions as $action) {
            $perm = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        Cache::flush();
    }

    /** Usuario con un rol no administrador y los permisos dados: [['deals','view'], …]. */
    protected function userWith(array $permissions, string $roleName = 'Vendedor'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $this->grant($role, $module, [$action]);
        }

        return $this->makeUser($role);
    }

    protected function enableDealsV2(bool $default = false): void
    {
        Setting::set('ui.sap_deals', '1');
        Setting::set('ui.sap_deals_default', $default ? '1' : '0');
        $this->resetSettingCache();
    }

    /**
     * Pipeline de negocios con etapas: [nombre, probabilidad, 'won'|'lost'|null].
     * Devuelve [Pipeline, [PipelineStage...]].
     */
    protected function makePipeline(string $name = 'Ventas directas', array $stages = null, array $attrs = []): array
    {
        $stages = $stages ?? [['Prospecto', 10, null], ['Propuesta', 50, null], ['Negociación', 75, null], ['Venta cerrada', 100, 'won'], ['Venta perdida', 0, 'lost']];
        $pipeline = Pipeline::create(array_merge(['name' => $name, 'is_default' => false, 'is_active' => true, 'channel' => 'deals'], $attrs));
        $out = [];
        foreach ($stages as $i => [$n, $p, $kind]) {
            $out[] = PipelineStage::create([
                'pipeline_id' => $pipeline->id, 'name' => $n, 'slug' => \Illuminate\Support\Str::slug($n) . '-' . $pipeline->id,
                'order' => $i, 'probability' => $p, 'is_won' => $kind === 'won', 'is_lost' => $kind === 'lost',
            ]);
        }

        return [$pipeline, $out];
    }

    protected function makeDeal(Pipeline $pipeline, PipelineStage $stage, array $overrides = [], $movedAt = null): Deal
    {
        $deal = Deal::create(array_merge([
            'pipeline_id' => $pipeline->id, 'pipeline_stage_id' => $stage->id, 'name' => 'Caldera 150 HP',
            'amount' => 100000, 'currency' => 'MXN', 'status' => $stage->is_won ? 'won' : ($stage->is_lost ? 'lost' : 'open'),
        ], $overrides));
        DealStageHistory::create(['deal_id' => $deal->id, 'from_stage_id' => null, 'to_stage_id' => $stage->id, 'moved_at' => $movedAt ?? now()]);

        return $deal;
    }

    protected function makeCustomer(array $attrs = []): Customer
    {
        $c = new Customer();
        $c->forceFill(array_merge([
            'first_name' => 'Gabriela', 'last_name' => 'Ortiz', 'company' => 'Lácteos del Bajío',
            'email' => 'c-' . uniqid() . '@example.com', 'phone' => '477' . random_int(1000000, 9999999),
            'document_type' => 'cfdi', 'source' => 'admin', 'status' => 'active',
        ], $attrs))->save();

        return $c;
    }
}
