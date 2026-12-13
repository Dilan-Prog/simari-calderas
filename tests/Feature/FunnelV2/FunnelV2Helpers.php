<?php

namespace Tests\Feature\FunnelV2;

use App\Models\Lead;
use App\Models\Permission;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Services\LeadService;
use App\Services\WhatsappService;
use App\Support\SapFunnelUi;
use Illuminate\Support\Facades\Cache;

/** Utilidades de las pruebas del Embudo de Venta v2 (vista SAP). */
trait FunnelV2Helpers
{
    /** @var array<string, PipelineStage> */
    protected array $stage = [];
    protected ?Pipeline $pipeline = null;

    protected function resetSettingCache(): void
    {
        $ref = new \ReflectionClass(Setting::class);
        if ($ref->hasProperty('cache')) {
            $prop = $ref->getProperty('cache');
            $prop->setAccessible(true);
            $prop->setValue(null, []);
        }
    }

    protected function makeAdmin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return $this->makeUser($role);
    }

    protected function makeUser(Role $role, array $attrs = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Mariana', 'last_name' => 'R', 'position' => 'Ventas', 'phone' => '5555555555',
            'email' => 'u-' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active',
            'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ], $attrs));
    }

    /** Usuario no administrador con los permisos dados: [['sales-funnel','view'], …]. */
    protected function userWith(array $permissions, string $roleName = 'Vendedor'): User
    {
        $role = Role::firstOrCreate(['name_role' => $roleName], ['name_role_es' => $roleName]);
        foreach ($permissions as [$module, $action]) {
            $perm = Permission::firstOrCreate(['module' => $module, 'action' => $action], ['name' => "$module $action", 'code' => "$module.$action"]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        Cache::flush();

        return $this->makeUser($role);
    }

    protected function enableFunnelV2(bool $on = true): void
    {
        Setting::set(SapFunnelUi::SETTING_KEY, $on ? '1' : '0');
        $this->resetSettingCache();
    }

    /** Embudo de WhatsApp predeterminado con Prospectos (10 %), Calificado (50 %), Ganada y Perdida. */
    protected function makeFunnel(): Pipeline
    {
        $this->pipeline = Pipeline::create(['name' => 'Ventas WhatsApp', 'channel' => 'whatsapp', 'is_default' => true, 'is_active' => true]);
        foreach ([
            'prospectos' => ['Prospectos', 0, false, false, 10], 'calificado' => ['Cliente Calificado', 1, false, false, 50],
            'ganada' => ['Venta Cerrada', 2, true, false, 100], 'perdida' => ['Venta Perdida', 3, false, true, 0],
        ] as $key => [$name, $order, $won, $lost, $prob]) {
            $this->stage[$key] = PipelineStage::create([
                'pipeline_id' => $this->pipeline->id, 'name' => $name, 'slug' => $key, 'order' => $order,
                'is_won' => $won, 'is_lost' => $lost, 'probability' => $prob,
            ]);
        }

        return $this->pipeline;
    }

    protected function metaAccount(): WhatsappAccount
    {
        return WhatsappAccount::firstOrCreate(['phone_number' => '+1 555 000 0000'], ['name' => 'Equiterm', 'connection_type' => 'cloud_api', 'is_active' => true]);
    }

    /** Lead de WhatsApp con su conversación (el cliente escribió y nadie contestó). */
    protected function whatsappLead(string $phone = '5215562230266', string $text = 'Hola, quiero cotizar una caldera'): Lead
    {
        app(WhatsappService::class)->ingestInboundMessage($this->metaAccount(), $phone, ['content' => $text]);

        return Lead::where('source', 'whatsapp')->latest('id')->firstOrFail();
    }

    protected function emailLead(string $email = 'carlos@sigma.com', string $name = 'Carlos Sigma'): Lead
    {
        $r = app(LeadService::class)->captureFromEmail([
            'message_id' => '<' . uniqid() . '@x>', 'email' => $email, 'name' => $name, 'subject' => 'Necesito cotizar una caldera', 'message' => 'Buen día, me interesa',
        ]);

        return Lead::findOrFail($r['lead_id']);
    }
}
