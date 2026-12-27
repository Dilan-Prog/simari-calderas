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

/** Bandeja de leads: detectar leads duplicados de la misma bandeja y unificarlos. */
class LeadMergeTest extends TestCase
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

    // ── Detección ───────────────────────────────────────────────────────

    public function test_detecta_duplicado_por_telefono_con_distinto_formato(): void
    {
        $a = $this->lead(['contact_phone' => '(55) 1234-5678', 'phone_normalized' => LeadService::normalizePhone('(55) 1234-5678')]);
        // El otro solo trae WhatsApp, guardado con el formato viejo de móvil (521 + 10 dígitos).
        $b = $this->lead(['source' => 'whatsapp', 'contact_whatsapp' => '+52 1 55 1234 5678', 'whatsapp_normalized' => '+5215512345678']);
        $other = $this->lead(['phone_normalized' => '+525599999999']);

        $this->assertSame([$b->id => ['mismo teléfono']], $this->dups($a));
        $this->assertSame([$a->id => ['mismo teléfono']], $this->dups($b));
        $this->assertSame([], $this->dups($other));

        // Ficha: tarjeta «Posible duplicado» con el motivo y el botón Unificar.
        $html = $this->inbox(['lead' => $a->id])->getContent();
        $this->assertStringContainsString('Posible duplicado', $html);
        $this->assertStringContainsString('mismo teléfono', $html);
        $this->assertStringContainsString(route('admin.leads-inbox.merge.confirm', [$a->id, $b->id]), $html);

        // Chip «Duplicados»: los dos leads, no el tercero.
        $res = $this->inbox(['chip' => 'duplicados']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $res->viewData('leads')->pluck('id')->all());
        $this->assertSame(2, $res->viewData('chipCounts')['duplicados']);
        $this->assertStringContainsString('Duplicados <b>2</b>', $res->getContent());
    }

    public function test_detecta_duplicado_por_correo_sin_importar_mayusculas(): void
    {
        $a = $this->lead(['contact_email' => 'Carlos@Sigma.com']);
        $b = $this->lead(['source' => 'formulario', 'contact_email' => 'carlos@sigma.com']);
        $this->lead(['contact_email' => 'otro@sigma.com']);

        $this->assertSame([$b->id => ['mismo correo']], $this->dups($a));
        $this->assertSame(2, $this->inbox()->viewData('chipCounts')['duplicados']);
    }

    public function test_detecta_duplicado_por_cliente_y_junta_motivos(): void
    {
        $customer = $this->customer();
        $a = $this->lead(['customer_id' => $customer->id, 'contact_email' => 'a@x.com', 'phone_normalized' => '+525511112222']);
        $b = $this->lead(['customer_id' => $customer->id, 'contact_email' => 'A@X.COM', 'phone_normalized' => '+525511112222']);
        $c = $this->lead(['customer_id' => $customer->id]);

        $this->assertSame([
            $b->id => ['mismo teléfono', 'mismo correo', 'mismo cliente'],
            $c->id => ['mismo cliente'],
        ], $this->dups($a));
        $this->assertSame(3, $this->inbox()->viewData('chipCounts')['duplicados']);
    }

    public function test_no_detecta_duplicados_entre_bandejas_distintas(): void
    {
        $customer = $this->customer();
        $mail = $this->lead(['source' => 'correo', 'contact_email' => 'ana@x.com', 'phone_normalized' => '+525512345678', 'customer_id' => $customer->id]);
        $wa = $this->lead(['source' => 'whatsapp', 'contact_email' => 'ana@x.com', 'whatsapp_normalized' => '+525512345678', 'customer_id' => $customer->id]);

        $this->assertSame([], $this->dups($mail));
        $this->assertSame([], $this->dups($wa));
        $this->assertSame(0, $this->inbox(['inbox' => 'entrada'])->viewData('chipCounts')['duplicados']);
        $this->assertSame(0, $this->inbox(['inbox' => 'correo'])->viewData('chipCounts')['duplicados']);
        $this->assertStringNotContainsString('Posible duplicado', $this->inbox(['lead' => $wa->id])->getContent());

        // Tampoco se pueden unificar a mano.
        $this->actingAs($this->admin)->post(route('admin.leads-inbox.merge.store', [$wa->id, $mail->id]), ['keep_id' => $wa->id])
            ->assertRedirect()->assertSessionHas('error');
        $this->assertNull($mail->fresh()->merged_into_id);
        $this->assertNull($wa->fresh()->merged_into_id);
    }

    // ── Unificar ────────────────────────────────────────────────────────

    public function test_unificar_mueve_todo_al_lead_conservado_y_archiva_el_otro(): void
    {
        $keep = $this->lead(['phone_normalized' => '+525512345678', 'contact_name' => 'Ana']);
        $drop = $this->lead(['phone_normalized' => '+525512345678', 'contact_name' => 'Ana Torres']);
        $other = $this->lead(['phone_normalized' => '+525500000000']); // no se toca

        LeadNote::create(['lead_id' => $keep->id, 'user_id' => $this->admin->id, 'body' => 'Nota del conservado']);
        LeadNote::create(['lead_id' => $drop->id, 'user_id' => $this->admin->id, 'body' => 'Nota 1']);
        LeadNote::create(['lead_id' => $drop->id, 'user_id' => $this->admin->id, 'body' => 'Nota 2']);
        LeadNote::create(['lead_id' => $other->id, 'user_id' => $this->admin->id, 'body' => 'Ajena']);
        LeadCall::create(['lead_id' => $drop->id, 'status' => 'perdida', 'started_at' => now()]);
        LeadInboundEmail::create(['lead_id' => $drop->id, 'message_id' => '<in@x>', 'from_email' => 'a@x.com', 'subject' => 'Hola', 'received_at' => now()]);
        LeadOutboundEmail::create(['lead_id' => $drop->id, 'message_id' => '<out@x>', 'from_email' => 'v@eq.com', 'to_email' => 'a@x.com', 'subject' => 'Re: Hola', 'body' => 'x', 'sent_at' => now()]);
        $task = $drop->tasks()->create(['title' => 'Llamar', 'status' => 'open']);
        $deal = $this->deal(['lead_id' => $drop->id]);
        $quote = Quote::create(['quote_number' => 'COT-' . uniqid(), 'status' => 'sent', 'created_by_user_id' => $this->admin->id, 'guest_name' => 'Ana',
            'total' => 1500, 'currency' => 'MXN', 'valid_until' => now()->addDays(15)->toDateString()]);
        $quote->forceFill(['lead_id' => $drop->id])->save();
        $upload = GoogleConversionUpload::create(['lead_id' => $drop->id, 'action' => 'cotizado', 'order_id' => 'x-1', 'conversion_date_time' => now()]);
        $notice = DB::table('admin_notifications')->insertGetId(['user_id' => $this->admin->id, 'type' => 'lead_incoming', 'title' => 'Nuevo lead',
            'url' => '/admin/leads?lead=' . $drop->id, 'subject_type' => 'lead', 'subject_id' => $drop->id, 'created_at' => now(), 'updated_at' => now()]);
        $shared = Tag::create(['name' => 'VIP', 'color' => '#dc2626']);
        $only = Tag::create(['name' => 'Industrial', 'color' => '#2563eb']);
        $keep->tags()->attach($shared->id);
        $drop->tags()->attach([$shared->id, $only->id]);

        $summary = app(LeadMergeService::class)->summary($drop);
        $this->assertSame(['notas' => 2, 'tareas' => 1, 'llamadas' => 1, 'correos' => 2, 'whatsapp' => false, 'negocios' => 1, 'cotizaciones' => 1, 'etiquetas' => 2], $summary);

        $result = app(LeadMergeService::class)->merge($keep, $drop, $this->admin);
        $this->assertSame($keep->id, $result->id);

        $this->assertSame(0, LeadNote::where('lead_id', $drop->id)->count());
        $this->assertSame(4, LeadNote::where('lead_id', $keep->id)->count()); // 1 propia + 2 movidas + la de «Se unificó»
        $this->assertSame(1, LeadNote::where('lead_id', $other->id)->count());
        $this->assertSame($keep->id, LeadCall::where('started_at', '!=', null)->value('lead_id'));
        $this->assertSame($keep->id, LeadInboundEmail::where('message_id', '<in@x>')->value('lead_id'));
        $this->assertSame($keep->id, LeadOutboundEmail::where('message_id', '<out@x>')->value('lead_id'));
        $this->assertSame($keep->id, (int) $task->fresh()->taskable_id);
        $this->assertSame(Lead::class, $task->fresh()->taskable_type);
        $this->assertSame($keep->id, (int) $deal->fresh()->lead_id);
        $this->assertSame($keep->id, (int) $quote->fresh()->lead_id);
        $this->assertSame($keep->id, (int) $upload->fresh()->lead_id);
        $this->assertSame($keep->id, (int) DB::table('admin_notifications')->where('id', $notice)->value('subject_id'));
        $this->assertEqualsCanonicalizing([$shared->id, $only->id], $keep->tags()->pluck('tags.id')->all());
        $this->assertSame(0, DB::table('lead_tag')->where('lead_id', $drop->id)->count());
        $this->assertSame(2, DB::table('lead_tag')->where('lead_id', $keep->id)->count());

        // El otro queda archivado (no se borra).
        $drop->refresh();
        $this->assertSame($keep->id, (int) $drop->merged_into_id);
        $this->assertNotNull($drop->merged_at);
        $this->assertTrue($drop->isMerged());
        $this->assertNull($other->fresh()->merged_into_id);

        $note = LeadNote::where('lead_id', $keep->id)->where('body', 'like', 'Se unificó el lead #' . $drop->id . ' (%')->first();
        $this->assertNotNull($note);
        $this->assertStringContainsString('Ana Torres', $note->body);
        $this->assertStringContainsString('2 notas', $note->body);
        $this->assertSame($this->admin->id, (int) $note->user_id);

        // Ya no hay duplicados.
        $this->assertSame([], $this->dups($keep));
        $this->assertSame([], $this->dups($drop));
    }

    public function test_unificar_completa_datos_vacios_sin_sobreescribir(): void
    {
        $customer = $this->customer();
        $deal = $this->deal();
        $keep = $this->lead(['contact_name' => 'Ana', 'contact_email' => 'ana@x.com', 'phone_normalized' => '+525512345678', 'contact_phone' => '55 1234 5678', 'utm_campaign' => 'propia']);
        $drop = $this->lead([
            'contact_name' => 'Ana Torres', 'contact_email' => 'otra@x.com', 'contact_company' => 'Sigma', 'contact_position' => 'Compras',
            'phone_normalized' => '+525512345678', 'contact_phone' => '5512345678',
            'contact_whatsapp' => '55 9999 0000', 'whatsapp_normalized' => '+525599990000', 'contact_website' => 'https://sigma.mx',
            'customer_id' => $customer->id, 'assigned_to' => $this->admin->id, 'deal_id' => $deal->id,
            'gclid' => 'GCLID-DROP', 'utm_source' => 'google', 'utm_campaign' => 'drop',
            'notes' => 'Quiere caldera de 100 L',
        ]);

        app(LeadMergeService::class)->merge($keep, $drop, $this->admin);
        $keep->refresh();

        // Lo que ya tenía se queda.
        $this->assertSame('Ana', $keep->contact_name);
        $this->assertSame('ana@x.com', $keep->contact_email);
        $this->assertSame('55 1234 5678', $keep->contact_phone);
        $this->assertSame('propia', $keep->utm_campaign);
        $this->assertNull($keep->gclid, 'la atribución del último clic no se mezcla si el conservado ya tenía una');
        // Lo vacío se completa.
        $this->assertSame('Sigma', $keep->contact_company);
        $this->assertSame('Compras', $keep->contact_position);
        $this->assertSame('55 9999 0000', $keep->contact_whatsapp);
        $this->assertSame('+525599990000', $keep->whatsapp_normalized);
        $this->assertSame('https://sigma.mx', $keep->contact_website);
        $this->assertSame($customer->id, (int) $keep->customer_id);
        $this->assertSame($this->admin->id, (int) $keep->assigned_to);
        $this->assertSame($deal->id, (int) $keep->deal_id);
        $this->assertSame('Quiere caldera de 100 L', $keep->notes);
        // El negocio principal heredado (sin deals.lead_id) queda ligado al conservado.
        $this->assertSame($keep->id, (int) $deal->fresh()->lead_id);

        // Sin atribución propia, la del otro llega completa.
        $k2 = $this->lead(['contact_email' => 'z@x.com']);
        $d2 = $this->lead(['contact_email' => 'z@x.com', 'gclid' => 'G2', 'utm_source' => 'google', 'utm_campaign' => 'c2']);
        app(LeadMergeService::class)->merge($k2, $d2);
        $k2->refresh();
        $this->assertSame(['G2', 'google', 'c2'], [$k2->gclid, $k2->utm_source, $k2->utm_campaign]);
    }

    public function test_whatsapp_pasa_al_conservado_o_deja_nota_si_ambos_tienen_chat(): void
    {
        $account = WhatsappAccount::create(['name' => 'QR', 'phone_number' => '+52 55 9876 5432', 'connection_type' => 'baileys_qr', 'is_active' => true]);
        $conv = fn ($phone) => WhatsappConversation::create(['account_id' => $account->id, 'contact_phone' => $phone, 'status' => 'open', 'started_at' => now(), 'unread_count' => 0]);

        // El conservado no tiene chat: se queda con el del otro.
        $c1 = $conv('5215512345678');
        $keep = $this->lead(['phone_normalized' => '+525512345678']);
        $drop = $this->lead(['source' => 'whatsapp', 'whatsapp_normalized' => '+525512345678', 'whatsapp_conversation_id' => $c1->id]);
        $this->assertTrue(app(LeadMergeService::class)->summary($drop)['whatsapp']);
        app(LeadMergeService::class)->merge($keep, $drop);
        $this->assertSame($c1->id, (int) $keep->fresh()->whatsapp_conversation_id);
        $this->assertNull($drop->fresh()->whatsapp_conversation_id);

        // Ambos con chats distintos: el conservado mantiene el suyo y queda una nota.
        $c2 = $conv('5215511110000');
        $c3 = $conv('5215511110001');
        $k = $this->lead(['source' => 'whatsapp', 'contact_email' => 'b@x.com', 'whatsapp_conversation_id' => $c2->id]);
        $d = $this->lead(['source' => 'whatsapp', 'contact_email' => 'b@x.com', 'whatsapp_conversation_id' => $c3->id]);
        app(LeadMergeService::class)->merge($k, $d);
        $this->assertSame($c2->id, (int) $k->fresh()->whatsapp_conversation_id);
        $this->assertSame($c3->id, (int) $d->fresh()->whatsapp_conversation_id);
        $this->assertTrue(LeadNote::where('lead_id', $k->id)->where('body', 'like', '%otro chat de WhatsApp (conversación #' . $c3->id . '%')->exists());
    }

    public function test_el_lead_unificado_sale_de_la_bandeja_conteos_y_embudo(): void
    {
        $wa = Pipeline::create(['name' => 'Ventas x Whatsapp', 'channel' => 'whatsapp', 'is_default' => true, 'is_active' => true]);
        PipelineStage::create(['pipeline_id' => $wa->id, 'name' => 'Prospectos', 'slug' => 'prospectos', 'order' => 0]);

        $keep = $this->lead(['source' => 'formulario', 'contact_name' => 'Conservado Uno', 'contact_email' => 'x@x.com']);
        $drop = $this->lead(['source' => 'llamada', 'contact_name' => 'Archivado Dos', 'contact_email' => 'X@x.com']);

        $before = $this->inbox();
        $this->assertSame(2, $before->viewData('chipCounts')['todos']);
        $this->assertSame(2, $before->viewData('chipCounts')['sin_atender']);
        $board = $this->actingAs($this->admin)->get(route('admin.whatsapp-funnel.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Archivado Dos', $board);

        app(LeadMergeService::class)->merge($keep, $drop, $this->admin);

        $res = $this->inbox(['todos' => 1]);
        $this->assertSame([$keep->id], $res->viewData('leads')->pluck('id')->all());
        $after = $this->inbox();
        $this->assertSame(['todos' => 1, 'whatsapp' => 0, 'llamada' => 0, 'formulario' => 1], $after->viewData('channels'));
        $this->assertSame(['todos' => 1, 'sin_atender' => 1, 'mios' => 0, 'sin_asignar' => 1, 'cerradas' => 0, 'duplicados' => 0], $after->viewData('chipCounts'));
        $this->assertSame(1, $after->viewData('kpis')['sin_atender']);
        $this->assertSame(1, $after->viewData('inboxCounts')['entrada']['abiertos']);
        $this->assertSame([], $this->inbox(['q' => 'Archivado'])->viewData('leads')->pluck('id')->all());
        $this->assertSame(1, \App\Services\Erp\Kpis\LeadsInboxKpi::kpi()['value']);

        $board = $this->actingAs($this->admin)->get(route('admin.whatsapp-funnel.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Conservado Uno', $board);
        $this->assertStringNotContainsString('Archivado Dos', $board);
    }

    public function test_el_chat_que_solo_tiene_un_lead_unificado_sale_del_embudo(): void
    {
        $wa = Pipeline::create(['name' => 'Ventas x Whatsapp', 'channel' => 'whatsapp', 'is_default' => true, 'is_active' => true]);
        $stage = PipelineStage::create(['pipeline_id' => $wa->id, 'name' => 'Prospectos', 'slug' => 'prospectos', 'order' => 0]);
        $account = WhatsappAccount::create(['name' => 'QR', 'phone_number' => '+52 55 9876 5432', 'connection_type' => 'baileys_qr', 'is_active' => true]);
        $mk = fn ($phone) => WhatsappConversation::create(['account_id' => $account->id, 'contact_phone' => $phone, 'status' => 'open', 'started_at' => now(),
            'unread_count' => 0, 'pipeline_id' => $wa->id, 'pipeline_stage_id' => $stage->id, 'last_message_at' => now()]);
        $c1 = $mk('5215511110000');
        $c2 = $mk('5215511110001');
        $keep = $this->lead(['source' => 'whatsapp', 'contact_email' => 'b@x.com', 'whatsapp_conversation_id' => $c1->id]);
        $drop = $this->lead(['source' => 'whatsapp', 'contact_email' => 'b@x.com', 'whatsapp_conversation_id' => $c2->id]);

        $ids = fn () => $this->actingAs($this->admin)->get(route('admin.whatsapp-funnel.index'))->assertOk()
            ->viewData('conversationsByStage')->flatten(1)->pluck('id')->sort()->values()->all();
        $this->assertSame([$c1->id, $c2->id], $ids());

        app(LeadMergeService::class)->merge($keep, $drop);
        $this->assertSame([$c1->id], $ids());
    }

    public function test_abrir_un_lead_unificado_lleva_al_conservado(): void
    {
        $keep = $this->lead(['contact_email' => 'x@x.com']);
        $drop = $this->lead(['contact_email' => 'x@x.com']);
        app(LeadMergeService::class)->merge($keep, $drop);

        $res = $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $drop->id, 'chip' => 'mios']));
        $res->assertRedirect();
        $location = $res->headers->get('Location');
        $this->assertStringContainsString('lead=' . $keep->id, $location);
        $this->assertStringContainsString('chip=mios', $location);
        $res->assertSessionHas('success', 'El lead #' . $drop->id . ' se unificó en el lead #' . $keep->id . '.');

        // Dentro de la Ficha del lead del Embudo (iframe) sigue incrustada.
        $embed = $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $drop->id, 'embed' => 1]));
        $this->assertStringContainsString('embed=1', $embed->headers->get('Location'));

        $this->actingAs($this->admin)->get(route('admin.leads-inbox.show', $drop))->assertRedirect(route('admin.leads-inbox.show', $keep));
        $this->actingAs($this->admin)->get(route('admin.leads-inbox.show', $keep))->assertOk();
    }

    public function test_la_actividad_nueva_del_contacto_llega_al_lead_conservado(): void
    {
        $leads = app(LeadService::class);
        $keep = $leads->capture(['source' => 'formulario', 'phone' => '5512345678', 'name' => 'Ana']);
        $drop = $this->lead(['source' => 'llamada', 'phone_normalized' => '+525512345678', 'contact_phone' => '5512345678']);
        app(LeadMergeService::class)->merge($keep, $drop);

        $call = $leads->recordCall(['phone' => '55 1234 5678', 'status' => 'perdida']);
        $this->assertSame($keep->id, (int) $call->lead_id);
        $call2 = $leads->recordCall(['lead_id' => $drop->id, 'status' => 'contestada']);
        $this->assertSame($keep->id, (int) $call2->lead_id);
        $this->assertSame(2, Lead::count());
    }

    // ── Flujo HTTP: confirmación y unificación ──────────────────────────

    public function test_confirmacion_muestra_resumen_y_propone_conservar_el_que_tiene_cliente(): void
    {
        $customer = $this->customer();
        $old = $this->lead(['contact_email' => 'x@x.com', 'contact_name' => 'Viejo']);
        $old->forceFill(['created_at' => now()->subDays(5)])->save();
        $withCustomer = $this->lead(['contact_email' => 'x@x.com', 'contact_name' => 'Con cliente', 'customer_id' => $customer->id]);
        LeadNote::create(['lead_id' => $old->id, 'user_id' => $this->admin->id, 'body' => 'n1']);
        LeadNote::create(['lead_id' => $old->id, 'user_id' => $this->admin->id, 'body' => 'n2']);

        $res = $this->actingAs($this->admin)->get(route('admin.leads-inbox.merge.confirm', [$old->id, $withCustomer->id]))->assertOk();
        $this->assertSame($withCustomer->id, $res->viewData('keepId'));
        $res->assertSee('Unificar leads duplicados')->assertSee('mismo correo')->assertSee('2 notas');
        $res->assertSee('value="' . $withCustomer->id . '" checked', false);

        // Sin cliente ni negocio en ninguno: el más antiguo.
        $a = $this->lead(['contact_email' => 'y@x.com']);
        $b = $this->lead(['contact_email' => 'y@x.com']);
        $b->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->assertSame($b->id, $this->actingAs($this->admin)->get(route('admin.leads-inbox.merge.confirm', [$a->id, $b->id]))->viewData('keepId'));
    }

    public function test_unificar_por_http_redirige_al_conservado_y_conserva_embed(): void
    {
        $a = $this->lead(['contact_email' => 'x@x.com']);
        $b = $this->lead(['contact_email' => 'x@x.com']);

        $res = $this->actingAs($this->admin)->post(route('admin.leads-inbox.merge.store', [$a->id, $b->id]), ['keep_id' => $b->id, 'embed' => 1, 'from' => 'embudo']);
        $location = $res->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('lead=' . $b->id, $location);
        $this->assertStringContainsString('embed=1', $location);
        $this->assertStringContainsString('from=embudo', $location);
        $res->assertSessionHas('success');
        $this->assertSame($b->id, (int) $a->fresh()->merged_into_id);
        $this->assertNull($b->fresh()->merged_into_id);

        // keep_id tiene que ser uno de los dos.
        $c = $this->lead(['contact_email' => 'z@x.com']);
        $d = $this->lead(['contact_email' => 'z@x.com']);
        $this->actingAs($this->admin)->post(route('admin.leads-inbox.merge.store', [$c->id, $d->id]), ['keep_id' => $a->id])->assertSessionHasErrors('keep_id');
        $this->assertNull($d->fresh()->merged_into_id);
    }

    public function test_rechaza_unificar_consigo_mismo_entre_bandejas_o_ya_unificado(): void
    {
        $merger = app(LeadMergeService::class);
        $a = $this->lead(['contact_email' => 'x@x.com']);
        $b = $this->lead(['contact_email' => 'x@x.com']);
        $c = $this->lead(['contact_email' => 'x@x.com']);
        $mail = $this->lead(['source' => 'correo', 'contact_email' => 'x@x.com']);

        // Consigo mismo.
        $this->assertNotNull($merger->cannotMerge($a, $a));
        $this->actingAs($this->admin)->post(route('admin.leads-inbox.merge.store', [$a->id, $a->id]), ['keep_id' => $a->id])
            ->assertRedirect()->assertSessionHas('error', 'No se puede unificar un lead consigo mismo.');
        $this->assertNull($a->fresh()->merged_into_id);

        // Entre bandejas.
        try {
            $merger->merge($a, $mail);
            $this->fail('No debió unificar leads de bandejas distintas.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('misma bandeja', $e->getMessage());
        }
        $this->actingAs($this->admin)->get(route('admin.leads-inbox.merge.confirm', [$a->id, $mail->id]))->assertRedirect()->assertSessionHas('error');

        // En un lead ya unificado (ni como conservado ni como el que se va).
        $merger->merge($a, $b);
        foreach ([[$c, $b], [$b, $c]] as [$keep, $drop]) {
            $this->actingAs($this->admin)->post(route('admin.leads-inbox.merge.store', [$keep->id, $drop->id]), ['keep_id' => $keep->id])
                ->assertRedirect()->assertSessionHas('error', 'Uno de los dos leads ya se unificó en otro lead.');
        }
        $this->assertNull($c->fresh()->merged_into_id);
        $this->assertSame($a->id, (int) $b->fresh()->merged_into_id);
        $this->assertSame(0, LeadNote::where('lead_id', $c->id)->count());
    }

    public function test_unificar_requiere_permiso_de_edicion(): void
    {
        $a = $this->lead(['contact_email' => 'x@x.com']);
        $b = $this->lead(['contact_email' => 'x@x.com']);
        $viewer = $this->userWith(['leads-inbox:view']);

        // Ve el aviso, pero sin el botón Unificar.
        $html = $this->inbox(['lead' => $a->id], $viewer)->getContent();
        $this->assertStringContainsString('Posible duplicado', $html);
        $this->assertStringNotContainsString(route('admin.leads-inbox.merge.confirm', [$a->id, $b->id]), $html);

        // Sin permiso el middleware manda al tablero (o 403 si se pide JSON).
        $this->actingAs($viewer)->get(route('admin.leads-inbox.merge.confirm', [$a->id, $b->id]))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($viewer)->post(route('admin.leads-inbox.merge.store', [$a->id, $b->id]), ['keep_id' => $a->id])->assertRedirect(route('admin.dashboard'));
        $this->actingAs($viewer)->postJson(route('admin.leads-inbox.merge.store', [$a->id, $b->id]), ['keep_id' => $a->id])->assertForbidden();
        $this->assertNull($b->fresh()->merged_into_id);

        $editor = $this->userWith(['leads-inbox:view', 'leads-inbox:edit']);
        $this->actingAs($editor)->post(route('admin.leads-inbox.merge.store', [$a->id, $b->id]), ['keep_id' => $a->id])->assertRedirect()->assertSessionHas('success');
        $this->assertSame($a->id, (int) $b->fresh()->merged_into_id);
    }

    public function test_unificar_conserva_por_donde_llego(): void
    {
        $clicks = ['fbclid' => ['at' => '2026-12-01T00:00:00-06:00', 'value' => 'x']];
        $drop = ['channel' => 'whatsapp', 'channel_manual' => true, 'first_channel' => 'redes', 'channel_page' => 'https://e.test/x', 'click_ids' => $clicks];
        $merge = app(\App\Services\LeadMergeService::class);

        $kept = $merge->merge($this->lead(), $this->lead($drop))->fresh();
        $this->assertSame(['whatsapp', true, 'redes', 'https://e.test/x', $clicks], [$kept->channel, $kept->channel_manual, $kept->first_channel, $kept->channel_page, $kept->click_ids]);

        $kept = $merge->merge($this->lead(['channel' => 'google_ads']), $this->lead($drop))->fresh();
        $this->assertSame(['google_ads', false], [$kept->channel, $kept->channel_manual]);
    }
}
