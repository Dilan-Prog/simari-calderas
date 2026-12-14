<?php

namespace Tests\Feature\Crm;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\GoogleConversionUpload;
use App\Models\Lead;
use App\Models\LeadCall;
use App\Models\LeadInboundEmail;
use App\Models\LeadNote;
use App\Models\LeadOutboundEmail;
use App\Models\Permission;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Services\LeadDuplicateService;
use App\Services\LeadMergeService;
use App\Services\LeadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Bandeja de leads: eliminar un lead (spam, pruebas). */
class LeadDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = $this->makeUser($role);
    }

    private function makeUser(Role $role): User
    {
        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)) . random_int(10, 99), 'role_id' => $role->id,
        ]);
    }

    private function userWith(array $perms): User
    {
        Permission::syncFromConfig();
        $role = Role::create(['name_role' => 'Rol ' . uniqid(), 'name_role_es' => 'Rol']);
        $ids = [];
        foreach ($perms as $p) {
            [$m, $a] = explode(':', $p);
            $ids[] = Permission::where('module', $m)->where('action', $a)->value('id');
        }
        $role->permissions()->sync(array_filter($ids));

        return $this->makeUser($role);
    }

    private function lead(array $over = []): Lead
    {
        static $n = 0;
        $n++;

        return Lead::create(array_merge([
            'source' => 'manual', 'status' => 'nuevo', 'contact_name' => 'Lead ' . $n,
            'last_activity_at' => now()->subMinutes(100 - $n),
        ], $over));
    }

    private function customer(): Customer
    {
        return Customer::create([
            'first_name' => 'Carlos', 'last_name' => 'Herrera', 'email' => 'c' . uniqid() . '@sigma.com', 'company' => 'Sigma', 'phone' => '44212' . random_int(10000, 99999),
            'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
        ]);
    }

    private function dups(Lead $lead): array
    {
        return app(LeadDuplicateService::class)->duplicatesOf($lead)
            ->mapWithKeys(fn ($r) => [$r['lead']->id => $r['reasons']])->all();
    }

    private function inbox(array $query = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->get(route('admin.leads-inbox.index', $query))->assertOk();
    }

    private function deal(array $over = []): Deal
    {
        $pipeline = Pipeline::firstOrCreate(['name' => 'Ventas General'], ['channel' => 'deals', 'is_default' => true, 'is_active' => true]);
        $stage = PipelineStage::firstOrCreate(['pipeline_id' => $pipeline->id, 'slug' => 'prospecto'], ['name' => 'Prospecto', 'order' => 0]);

        return Deal::create($over + ['pipeline_id' => $pipeline->id, 'pipeline_stage_id' => $stage->id, 'name' => 'Negocio ' . uniqid(), 'status' => 'open']);
    }


    public function test_eliminar_lead_borra_sus_datos_y_conserva_negocios_y_correos_recibidos(): void
    {
        $lead = $this->lead(['source' => 'correo', 'contact_email' => 'spam@briut.com', 'contact_name' => 'dan@briut']);
        LeadNote::create(['lead_id' => $lead->id, 'body' => 'nota', 'user_id' => $this->admin->id]);
        $task = Task::create(['title' => 'Atender', 'status' => 'open', 'taskable_type' => Lead::class, 'taskable_id' => $lead->id, 'created_by' => $this->admin->id]);
        $deal = $this->deal(['lead_id' => $lead->id]);
        $inbound = LeadInboundEmail::create(['lead_id' => $lead->id, 'message_id' => '<spam-1@x>', 'from_email' => 'spam@briut.com', 'subject' => 'Spam', 'received_at' => now()]);
        $merged = $this->lead(['source' => 'correo', 'contact_email' => 'spam@briut.com']);
        $merged->forceFill(['merged_into_id' => $lead->id, 'merged_at' => now()])->save();
        $other = $this->lead(['source' => 'correo', 'contact_email' => 'otro@x.com']);

        $page = $this->inbox(['inbox' => 'correo', 'lead' => $lead->id]);
        $page->assertSee('action="' . route('admin.leads-inbox.destroy', $lead) . '"', false)->assertSee('title="Eliminar lead"', false);

        $this->actingAs($this->admin)->delete(route('admin.leads-inbox.destroy', $lead), ['inbox' => 'correo'])
            ->assertRedirect(route('admin.leads-inbox.index', ['inbox' => 'correo']))
            ->assertSessionHas('success');

        $this->assertNull(Lead::find($lead->id));
        $this->assertNull(Lead::find($merged->id), 'los leads unificados en este también se borran');
        $this->assertNotNull(Lead::find($other->id));
        $this->assertSame(0, LeadNote::where('lead_id', $lead->id)->count());
        $this->assertNull(Task::find($task->id));
        $this->assertNotNull($deal->fresh(), 'el negocio se conserva');
        $this->assertNull($deal->fresh()->lead_id);
        $this->assertNotNull($inbound->fresh(), 'el correo recibido se conserva para no recrear el lead');
        $this->assertNull($inbound->fresh()->lead_id);

        // El mismo correo ya importado no vuelve a crear el lead.
        app(LeadService::class)->captureFromEmail(['message_id' => '<spam-1@x>', 'email' => 'spam@briut.com', 'name' => 'Spam', 'subject' => 'Spam']);
        $this->assertSame(0, Lead::where('contact_email', 'spam@briut.com')->count());
    }

    public function test_eliminar_lead_de_whatsapp_saca_el_chat_del_embudo_y_desde_el_embudo_recarga(): void
    {
        $account = WhatsappAccount::create(['name' => 'QR', 'phone_number' => '+52 55 0000 0000', 'connection_type' => 'baileys_qr', 'session_id' => 's-del', 'session_status' => 'connected', 'is_active' => true]);
        $conv = WhatsappConversation::create(['account_id' => $account->id, 'contact_phone' => '5215511112222', 'status' => 'open', 'started_at' => now(), 'unread_count' => 0]);
        $lead = $this->lead(['source' => 'whatsapp', 'whatsapp_conversation_id' => $conv->id]);

        $this->actingAs($this->admin)->delete(route('admin.leads-inbox.destroy', $lead), ['embed' => 1])
            ->assertOk()->assertSee('parent.location.reload', false);

        $this->assertNull(Lead::find($lead->id));
        $this->assertSame('closed', $conv->fresh()->status);

        // Si el contacto vuelve a escribir, el chat regresa.
        app(\App\Services\WhatsappService::class)->ingestInboundMessage($account, '5215511112222', ['content' => 'Hola de nuevo']);
        $this->assertSame('open', $conv->fresh()->status);
    }

    public function test_sin_permiso_de_eliminar_no_ve_el_boton_ni_puede_borrar(): void
    {
        $user = $this->userWith(['leads-inbox:view', 'leads-inbox:edit']);
        $lead = $this->lead();

        $this->inbox(['lead' => $lead->id], $user)->assertDontSee('title="Eliminar lead"', false);
        $this->actingAs($user)->delete(route('admin.leads-inbox.destroy', $lead));
        $this->assertNotNull(Lead::find($lead->id));

        $deleter = $this->userWith(['leads-inbox:view', 'leads-inbox:delete']);
        $this->actingAs($deleter)->delete(route('admin.leads-inbox.destroy', $lead))->assertRedirect();
        $this->assertNull(Lead::find($lead->id));
    }
}
