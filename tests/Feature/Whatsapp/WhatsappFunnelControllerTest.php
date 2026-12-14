<?php

namespace Tests\Feature\Whatsapp;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cubre la Fase 13 del plan (Embudo de Venta): el endpoint moveStage nunca
 * toca el Deal vinculado a una conversación (son dos tableros de etapas
 * independientes que solo comparten Customer/contacto de fondo), y el botón
 * "Crear negocio" reutiliza el flujo normal de alta de Deals (DealService)
 * y liga whatsapp_conversations.deal_id de vuelta.
 */
class WhatsappFunnelControllerTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $role = Role::create([
            'name_role' => 'Administrador',
            'name_role_es' => 'Administrador',
        ]);

        return User::create([
            'first_name' => 'Admin',
            'last_name' => 'Test',
            'position' => 'Administrador',
            'phone' => '5555555555',
            'email' => 'admin-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'status' => 'active',
            'rfc' => 'XAXX010101000',
            'role_id' => $role->id,
        ]);
    }

    private function whatsappPipelineWithStages(): array
    {
        $pipeline = Pipeline::create([
            'name' => 'Embudo de Venta WhatsApp',
            'channel' => Pipeline::CHANNEL_WHATSAPP,
            'is_active' => true,
        ]);

        $stageA = PipelineStage::create([
            'pipeline_id' => $pipeline->id,
            'name' => 'Nuevo contacto',
            'slug' => 'nuevo-contacto',
            'order' => 0,
        ]);

        $stageB = PipelineStage::create([
            'pipeline_id' => $pipeline->id,
            'name' => 'En conversación',
            'slug' => 'en-conversacion',
            'order' => 1,
        ]);

        return [$pipeline, $stageA, $stageB];
    }

    private function dealsPipelineWithStage(): array
    {
        $pipeline = Pipeline::create([
            'name' => 'Ventas',
            'channel' => Pipeline::CHANNEL_DEALS,
            'is_active' => true,
        ]);

        $stage = PipelineStage::create([
            'pipeline_id' => $pipeline->id,
            'name' => 'Prospecto',
            'slug' => 'prospecto',
            'order' => 0,
        ]);

        return [$pipeline, $stage];
    }

    private function makeAccount(): WhatsappAccount
    {
        return WhatsappAccount::create([
            'name' => 'Cuenta de prueba',
            'phone_number' => '+52 55 1234 5678',
            'phone_number_id' => '1234567890',
            'provider' => 'meta_cloud_api',
            'is_active' => true,
            'encrypted_access_token' => WhatsappAccount::encryptAccessToken('fake-token'),
        ]);
    }

    public function test_index_renders_the_kanban_board_for_the_whatsapp_pipeline(): void
    {
        $admin = $this->adminUser();
        [$waPipeline, $stageA, $stageB] = $this->whatsappPipelineWithStages();
        $account = $this->makeAccount();

        WhatsappConversation::create([
            'account_id' => $account->id,
            'pipeline_id' => $waPipeline->id,
            'pipeline_stage_id' => $stageA->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 2,
        ]);

        $response = $this->actingAs($admin)->get('/admin/embudo-de-venta');

        $response->assertOk();
        $response->assertSee('Embudo de Venta');
        $response->assertSee($stageA->name);
        $response->assertSee($stageB->name);
    }

    public function test_move_stage_updates_the_conversation_but_never_touches_a_linked_deal(): void
    {
        $admin = $this->adminUser();
        [$waPipeline, $stageA, $stageB] = $this->whatsappPipelineWithStages();
        [$dealPipeline, $dealStage] = $this->dealsPipelineWithStage();
        $account = $this->makeAccount();

        $deal = Deal::create([
            'pipeline_id' => $dealPipeline->id,
            'pipeline_stage_id' => $dealStage->id,
            'name' => 'Negocio vinculado',
            'status' => 'open',
        ]);

        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'pipeline_id' => $waPipeline->id,
            'pipeline_stage_id' => $stageA->id,
            'deal_id' => $deal->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        $response = $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/mover-etapa",
            ['to_stage_id' => $stageB->id]
        );

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $conversation->refresh();
        $deal->refresh();

        // La conversación sí se movió...
        $this->assertSame($stageB->id, $conversation->pipeline_stage_id);

        // ...pero el Deal vinculado se quedó exactamente en su etapa
        // original — son dos tableros independientes.
        $this->assertSame($dealStage->id, $deal->pipeline_stage_id);
    }

    public function test_move_stage_does_not_affect_deals_unrelated_to_the_conversation(): void
    {
        $admin = $this->adminUser();
        [$waPipeline, $stageA, $stageB] = $this->whatsappPipelineWithStages();
        [$dealPipeline, $dealStage] = $this->dealsPipelineWithStage();
        $account = $this->makeAccount();

        // Conversación SIN deal_id — confirma que moveStage tampoco crea o
        // toca ningún Deal cuando no hay vínculo.
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'pipeline_id' => $waPipeline->id,
            'pipeline_stage_id' => $stageA->id,
            'contact_phone' => '5215512345679',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        $dealCountBefore = Deal::count();

        $response = $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/mover-etapa",
            ['to_stage_id' => $stageB->id]
        );

        $response->assertOk();
        $this->assertSame($dealCountBefore, Deal::count());
        $this->assertNull($conversation->fresh()->deal_id);
    }

    public function test_create_deal_creates_a_real_deal_and_links_it_back_to_the_conversation(): void
    {
        $admin = $this->adminUser();
        [$waPipeline, $stageA] = $this->whatsappPipelineWithStages();
        [$dealPipeline, $dealStage] = $this->dealsPipelineWithStage();
        $account = $this->makeAccount();

        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'pipeline_id' => $waPipeline->id,
            'pipeline_stage_id' => $stageA->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        $response = $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/crear-negocio",
            [
                'pipeline_id' => $dealPipeline->id,
                'name' => 'Negocio desde WhatsApp',
                'amount' => 5000,
            ]
        );

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $conversation->refresh();
        $this->assertNotNull($conversation->deal_id);

        $deal = Deal::find($conversation->deal_id);
        $this->assertNotNull($deal);
        $this->assertSame('Negocio desde WhatsApp', $deal->name);
        $this->assertSame($dealPipeline->id, $deal->pipeline_id);
        // create() sin pipeline_stage_id explícito usa la primera etapa
        // del pipeline (mismo comportamiento que DealController::store()).
        $this->assertSame($dealStage->id, $deal->pipeline_stage_id);
        $this->assertSame('whatsapp', $deal->source);
        $this->assertSame($conversation->contact_phone, $deal->contact_snapshot_phone);

        $this->assertDatabaseHas('whatsapp_conversations', [
            'id' => $conversation->id,
            'deal_id' => $deal->id,
        ]);
    }

    public function test_create_deal_rejects_a_conversation_that_already_has_a_linked_deal(): void
    {
        $admin = $this->adminUser();
        [$waPipeline, $stageA] = $this->whatsappPipelineWithStages();
        [$dealPipeline, $dealStage] = $this->dealsPipelineWithStage();
        $account = $this->makeAccount();

        $existingDeal = Deal::create([
            'pipeline_id' => $dealPipeline->id,
            'pipeline_stage_id' => $dealStage->id,
            'name' => 'Ya existente',
            'status' => 'open',
        ]);

        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'pipeline_id' => $waPipeline->id,
            'pipeline_stage_id' => $stageA->id,
            'deal_id' => $existingDeal->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        $dealCountBefore = Deal::count();

        $response = $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/crear-negocio",
            [
                'pipeline_id' => $dealPipeline->id,
                'name' => 'Duplicado',
            ]
        );

        $response->assertStatus(422);
        $this->assertSame($dealCountBefore, Deal::count());
    }

    // ------------------------------------------------------------------
    // Resolución de servicio según connection_type (baileys_qr vs
    // meta_cloud_api) -- ver WhatsappFunnelController::resolveService().
    // ------------------------------------------------------------------

    private function makeQrAccount(array $overrides = []): WhatsappAccount
    {
        return WhatsappAccount::create(array_merge([
            'name' => 'Cuenta QR de prueba',
            'phone_number' => '+52 55 9876 5432',
            'connection_type' => 'baileys_qr',
            'session_id' => 'session-funnel-test',
            'session_status' => 'connected',
            'is_active' => true,
        ], $overrides));
    }

    public function test_send_message_for_baileys_qr_account_uses_the_qr_service_not_meta(): void
    {
        Config::set('services.whatsapp_qr.url', 'https://qr.example.test');
        Config::set('services.whatsapp_qr.secret', 'qr-shared-secret');

        $admin = $this->adminUser();
        $account = $this->makeQrAccount();

        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'qr.example.test/*' => Http::response(['success' => true, 'id' => 'baileys-1'], 200),
        ]);

        $response = $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/mensajes",
            ['type' => 'text', 'text' => 'Hola desde el embudo']
        );

        $response->assertOk();
        $response->assertJsonPath('success', true);

        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://qr.example.test/sessions/{$account->session_id}/send"
                && ! str_contains($request->url(), 'graph.facebook.com');
        });

        $this->assertDatabaseHas('whatsapp_messages', [
            'conversation_id' => $conversation->id,
            'content' => 'Hola desde el embudo',
            'sender_type' => WhatsappMessage::SENDER_AGENT,
        ]);
    }

    public function test_send_message_for_baileys_qr_account_allows_free_text_outside_any_window(): void
    {
        // A diferencia de Meta, Baileys/QR no tiene ventana de 24h -- el
        // envío de texto libre nunca debe ser rechazado con 422 por esta
        // regla, aunque no exista ningún mensaje entrante previo.
        Config::set('services.whatsapp_qr.url', 'https://qr.example.test');
        Config::set('services.whatsapp_qr.secret', 'qr-shared-secret');

        $admin = $this->adminUser();
        $account = $this->makeQrAccount();

        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        Http::fake([
            'qr.example.test/*' => Http::response(['success' => true, 'id' => 'baileys-2'], 200),
        ]);

        $response = $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/mensajes",
            ['type' => 'text', 'text' => 'Texto libre sin ventana']
        );

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_send_message_for_meta_cloud_api_account_is_unchanged(): void
    {
        // Regresión: una cuenta meta_cloud_api (comportamiento normal, sin
        // connection_type explícito) debe seguir usando WhatsappService
        // (graph.facebook.com), nunca el servicio de QR.
        $admin = $this->adminUser();
        $account = $this->makeAccount();
        // connection_type no se pasa explícitamente al crear -- Eloquent no
        // recarga el default de columna de la BD en la instancia en
        // memoria devuelta por create(), así que se verifica vía fresh().
        $this->assertSame('meta_cloud_api', $account->fresh()->connection_type);

        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        WhatsappMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => WhatsappMessage::SENDER_CONTACT,
            'message_type' => 'text',
            'content' => 'Hola',
            'sent_at' => now()->subHours(1),
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.FUNNEL1']],
            ], 200),
        ]);

        $response = $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/mensajes",
            ['type' => 'text', 'text' => 'Hola vía Meta']
        );

        $response->assertOk();
        $response->assertJsonPath('success', true);

        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://graph.facebook.com/v19.0/{$account->phone_number_id}/messages";
        });
    }

    public function test_send_message_for_qr_account_sends_an_attached_file_with_caption(): void
    {
        Config::set('services.whatsapp_qr.url', 'https://qr.example.test');
        Config::set('services.whatsapp_qr.secret', 'qr-shared-secret');
        $base = sys_get_temp_dir().'/wf-media-'.uniqid();
        config(['uploads.base_path' => $base]);

        $admin = $this->adminUser();
        $account = $this->makeQrAccount();
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'qr.example.test/*' => Http::response(['success' => true, 'id' => 'baileys-media-1'], 200),
        ]);

        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('cotizacion.pdf', '%PDF-1.4 prueba');

        $response = $this->actingAs($admin)->post(
            "/admin/embudo-de-venta/{$conversation->id}/mensajes",
            ['type' => 'text', 'text' => 'Te comparto la cotización', 'file' => $file],
            ['Accept' => 'application/json']
        );

        $response->assertOk()->assertJsonPath('success', true);

        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://qr.example.test/sessions/{$account->session_id}/send-media"
                && $request['filename'] === 'cotizacion.pdf'
                && $request['caption'] === 'Te comparto la cotización'
                && base64_decode($request['data']) === '%PDF-1.4 prueba';
        });
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/send'));

        $this->assertDatabaseHas('whatsapp_messages', [
            'conversation_id' => $conversation->id,
            'external_message_id' => 'baileys-media-1',
            'message_type' => 'document',
        ]);

        \Illuminate\Support\Facades\File::deleteDirectory($base);
    }

    public function test_send_message_requires_text_or_file_and_rejects_files_on_meta(): void
    {
        $admin = $this->adminUser();
        $qr = $this->makeQrAccount();
        $qrConversation = WhatsappConversation::create([
            'account_id' => $qr->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        Http::preventStrayRequests();
        Http::fake();

        $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$qrConversation->id}/mensajes",
            ['type' => 'text', 'text' => '   ']
        )->assertStatus(422)->assertJsonPath('message', 'Escribe un mensaje o adjunta un archivo.');

        $meta = $this->makeAccount();
        $metaConversation = WhatsappConversation::create([
            'account_id' => $meta->id,
            'contact_phone' => '5215512340000',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);
        WhatsappMessage::create([
            'conversation_id' => $metaConversation->id,
            'sender_type' => WhatsappMessage::SENDER_CONTACT,
            'message_type' => 'text',
            'content' => 'Hola',
            'sent_at' => now()->subHour(),
        ]);

        $this->actingAs($admin)->post(
            "/admin/embudo-de-venta/{$metaConversation->id}/mensajes",
            ['type' => 'text', 'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('a.txt', 'hola')],
            ['Accept' => 'application/json']
        )->assertStatus(422);

        Http::assertNothingSent();
        $this->assertSame(1, WhatsappMessage::count());
    }

    public function test_chat_modal_renders_the_attach_button(): void
    {
        [$pipeline] = $this->whatsappPipelineWithStages();
        $this->actingAs($this->adminUser())->get('/admin/embudo-de-venta')
            ->assertOk()
            ->assertSee('id="wfChatAttachBtn"', false)
            ->assertSee('id="wfChatFileInput"', false);
    }

    public function test_new_chat_for_baileys_qr_account_sends_plain_text_not_a_forced_template(): void
    {
        Config::set('services.whatsapp_qr.url', 'https://qr.example.test');
        Config::set('services.whatsapp_qr.secret', 'qr-shared-secret');

        $admin = $this->adminUser();
        [$waPipeline, $stageA] = $this->whatsappPipelineWithStages();
        $account = $this->makeQrAccount();

        Http::preventStrayRequests();
        Http::fake([
            'qr.example.test/*' => Http::response(['success' => true, 'id' => 'baileys-newchat'], 200),
        ]);

        $response = $this->actingAs($admin)->postJson('/admin/embudo-de-venta/nuevo-chat', [
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'pipeline_stage_id' => $stageA->id,
            'template_name' => 'Hola, te contactamos por WhatsApp',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        // Se envía como texto plano al endpoint /send del microservicio de
        // QR -- nunca se construye un payload de plantilla de Meta.
        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://qr.example.test/sessions/{$account->session_id}/send"
                && $request['text'] === 'Hola, te contactamos por WhatsApp';
        });

        $this->assertDatabaseHas('whatsapp_messages', [
            'message_type' => 'text',
            'is_template' => false,
            'content' => 'Hola, te contactamos por WhatsApp',
        ]);
    }

    public function test_new_chat_for_meta_cloud_api_account_still_sends_a_template(): void
    {
        // Regresión: newChat sobre una cuenta meta_cloud_api debe seguir
        // forzando una plantilla aprobada, nunca texto libre.
        $admin = $this->adminUser();
        [$waPipeline, $stageA] = $this->whatsappPipelineWithStages();
        $account = $this->makeAccount();

        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.NEWCHAT1']],
            ], 200),
        ]);

        $response = $this->actingAs($admin)->postJson('/admin/embudo-de-venta/nuevo-chat', [
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'pipeline_stage_id' => $stageA->id,
            'template_name' => 'bienvenida',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://graph.facebook.com/v19.0/{$account->phone_number_id}/messages"
                && $request['type'] === 'template'
                && $request['template']['name'] === 'bienvenida';
        });

        $this->assertDatabaseHas('whatsapp_messages', [
            'message_type' => 'template',
            'is_template' => true,
            'template_name' => 'bienvenida',
        ]);
    }

    public function test_send_message_for_qr_account_rejects_templates_and_disconnected_sessions(): void
    {
        Config::set('services.whatsapp_qr.url', 'https://qr.example.test');
        Config::set('services.whatsapp_qr.secret', 'qr-shared-secret');
        Http::fake();

        $admin = $this->adminUser();
        $account = $this->makeQrAccount();
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        $this->actingAs($admin)->postJson("/admin/embudo-de-venta/{$conversation->id}/mensajes", [
            'type' => 'template', 'template_name' => 'bienvenida',
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'plantillas'));

        $account->update(['session_status' => 'disconnected']);

        $this->actingAs($admin)->postJson("/admin/embudo-de-venta/{$conversation->id}/mensajes", [
            'type' => 'text', 'text' => 'Hola',
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Integraciones > WhatsApp QR'));

        // Se intenta retomar la sesión (status/start), pero el mensaje nunca se envía.
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/send'));
        $this->assertSame(0, $conversation->messages()->count());
    }

    public function test_send_message_for_qr_account_rejected_by_the_service_is_not_kept(): void
    {
        Config::set('services.whatsapp_qr.url', 'https://qr.example.test');
        Config::set('services.whatsapp_qr.secret', 'qr-shared-secret');
        Http::fake(['qr.example.test/*' => Http::response(['success' => false, 'error' => 'not connected'], 200)]);

        $admin = $this->adminUser();
        $account = $this->makeQrAccount();
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        $this->actingAs($admin)->postJson("/admin/embudo-de-venta/{$conversation->id}/mensajes", [
            'type' => 'text', 'text' => 'Hola',
        ])->assertStatus(422);

        $this->assertSame(0, $conversation->messages()->count());
    }

    public function test_messages_endpoint_flags_qr_conversations_without_window_or_templates(): void
    {
        $admin = $this->adminUser();
        $account = $this->makeQrAccount();
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 3,
        ]);

        $this->actingAs($admin)->getJson("/admin/embudo-de-venta/{$conversation->id}/mensajes")
            ->assertOk()
            ->assertJsonPath('is_qr', true)
            ->assertJsonPath('supports_templates', false)
            ->assertJsonPath('within_window', true)
            ->assertJsonPath('templates', [])
            ->assertJsonPath('channel_label', 'WhatsApp QR');

        $this->assertSame(0, $conversation->fresh()->unread_count);
    }

    public function test_from_deal_opens_the_existing_qr_conversation_of_that_phone(): void
    {
        $admin = $this->adminUser();
        [$waPipeline] = $this->whatsappPipelineWithStages();
        [$dealPipeline, $dealStage] = $this->dealsPipelineWithStage();
        $account = $this->makeQrAccount();

        // El contacto escribió por QR antes de existir como cliente: la conversación no tiene customer_id.
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id,
            'contact_phone' => '5215512345678',
            'status' => 'open',
            'started_at' => now(),
            'unread_count' => 0,
        ]);

        $deal = Deal::create([
            'pipeline_id' => $dealPipeline->id,
            'pipeline_stage_id' => $dealStage->id,
            'name' => 'Negocio QR',
            'status' => 'open',
            'contact_snapshot_phone' => '5215512345678',
        ]);

        $this->actingAs($admin)->postJson(route('admin.whatsapp-funnel.from-deal', $deal))
            ->assertOk()
            ->assertJsonPath('conversation_id', $conversation->id);

        $conversation->refresh();
        $this->assertSame($deal->id, $conversation->deal_id);
        $this->assertSame($waPipeline->id, $conversation->pipeline_id);
        $this->assertSame(1, WhatsappConversation::count());
    }

    public function test_index_renders_with_a_qr_account_and_marks_it_for_the_new_chat_modal(): void
    {
        $admin = $this->adminUser();
        $this->whatsappPipelineWithStages();
        $this->makeQrAccount();

        $this->actingAs($admin)->get('/admin/embudo-de-venta')
            ->assertOk()
            ->assertSee('WhatsApp conectado')
            ->assertSee('"is_qr":true', false)
            ->assertSee('wfNewChatTextGroup', false);
    }
    // ------------------------------------------------------------------
    // Clip > «Cotización del cliente» (solo WhatsApp QR).
    // ------------------------------------------------------------------

    private function customerWithQuote(string $email, string $number, ?User $by = null, array $quote = []): array
    {
        $customer = Customer::create([
            'first_name' => 'Ana', 'last_name' => 'Torres', 'email' => $email, 'company' => 'Empresa', 'phone' => '5512345678',
            'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
        ]);
        $q = Quote::create(array_merge([
            'quote_number' => $number, 'created_by_user_id' => $by?->id, 'customer_id' => $customer->id, 'status' => 'sent',
            'guest_name' => 'Ana Torres', 'currency' => 'MXN', 'subtotal' => 1000, 'discount_total' => 0, 'tax_rate' => 16, 'tax_total' => 160, 'total' => 1160,
        ], $quote));

        return [$customer, $q];
    }

    public function test_send_message_sends_the_quote_pdf_of_the_lead_customer(): void
    {
        Config::set('services.whatsapp_qr.url', 'https://qr.example.test');
        Config::set('services.whatsapp_qr.secret', 'qr-shared-secret');
        $base = sys_get_temp_dir().'/wf-media-'.uniqid();
        config(['uploads.base_path' => $base]);

        $admin = $this->adminUser();
        $account = $this->makeQrAccount();
        [$customer, $quote] = $this->customerWithQuote('ana@empresa.com', 'COT-2026-0001', $admin);
        // La conversación no tiene cliente: se toma el del lead ligado a ella.
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id, 'contact_phone' => '5215512345678', 'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);
        Lead::create(['source' => 'whatsapp', 'status' => 'nuevo', 'contact_name' => 'Ana', 'customer_id' => $customer->id,
            'whatsapp_conversation_id' => $conversation->id, 'last_activity_at' => now()]);

        Http::preventStrayRequests();
        Http::fake(['qr.example.test/*' => Http::response(['success' => true, 'id' => 'baileys-cot-1'], 200)]);

        $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/mensajes",
            ['type' => 'text', 'text' => 'Te comparto tu cotización', 'quote_id' => $quote->id]
        )->assertOk()->assertJsonPath('success', true);

        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://qr.example.test/sessions/{$account->session_id}/send-media"
                && $request['filename'] === 'COT-2026-0001.pdf'
                && $request['mimetype'] === 'application/pdf'
                && $request['caption'] === 'Te comparto tu cotización'
                && str_starts_with(base64_decode($request['data']), '%PDF');
        });
        $this->assertDatabaseHas('whatsapp_messages', [
            'conversation_id' => $conversation->id, 'external_message_id' => 'baileys-cot-1', 'message_type' => 'document',
        ]);

        \Illuminate\Support\Facades\File::deleteDirectory($base);
    }

    public function test_send_message_rejects_a_quote_of_another_customer(): void
    {
        $admin = $this->adminUser();
        $account = $this->makeQrAccount();
        [$mine] = $this->customerWithQuote('mio@empresa.com', 'COT-MIA', $admin);
        [, $foreign] = $this->customerWithQuote('otro@empresa.com', 'COT-OTRO', $admin);
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id, 'customer_id' => $mine->id, 'contact_phone' => '5215512345678', 'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);

        Http::preventStrayRequests();
        Http::fake();

        $this->actingAs($admin)->postJson(
            "/admin/embudo-de-venta/{$conversation->id}/mensajes",
            ['type' => 'text', 'text' => 'Hola', 'quote_id' => $foreign->id]
        )->assertStatus(422)->assertJsonPath('message', 'La cotización seleccionada no pertenece al cliente de esta conversación.');

        Http::assertNothingSent();
        $this->assertSame(0, WhatsappMessage::count());
    }

    public function test_messages_endpoint_lists_the_customer_quotes_deal_linked_first(): void
    {
        $admin = $this->adminUser();
        $account = $this->makeQrAccount();
        [$customer, $linked] = $this->customerWithQuote('ana@empresa.com', 'COT-2026-0001', $admin, ['status' => 'accepted']);
        $recent = Quote::create([
            'quote_number' => 'COT-2026-0002', 'created_by_user_id' => $admin->id, 'customer_id' => $customer->id, 'status' => 'draft',
            'guest_name' => 'Ana Torres', 'currency' => 'MXN', 'subtotal' => 10, 'discount_total' => 0, 'tax_rate' => 16, 'tax_total' => 1.6, 'total' => 11.6,
        ]);
        $this->customerWithQuote('otro@empresa.com', 'COT-AJENA', $admin);
        [$dealPipeline, $dealStage] = $this->dealsPipelineWithStage();
        $deal = Deal::create(['pipeline_id' => $dealPipeline->id, 'pipeline_stage_id' => $dealStage->id, 'name' => 'Caldera norte', 'status' => 'open', 'customer_id' => $customer->id]);
        $deal->quotes()->attach($linked->id);
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id, 'customer_id' => $customer->id, 'contact_phone' => '5215512345678', 'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);

        $res = $this->actingAs($admin)->getJson("/admin/embudo-de-venta/{$conversation->id}/mensajes")->assertOk();

        $res->assertJsonPath('quotes_customer_id', $customer->id)
            ->assertJsonCount(2, 'customer_quotes')
            ->assertJsonPath('customer_quotes.0.id', $linked->id)
            ->assertJsonPath('customer_quotes.0.file_name', 'COT-2026-0001.pdf')
            ->assertJsonPath('customer_quotes.0.deal_label', $deal->fresh()->folio.' · Caldera norte')
            ->assertJsonPath('customer_quotes.0.status_label', Quote::statusLabel('accepted'))
            ->assertJsonPath('customer_quotes.0.total_label', '$1,160.00 MXN')
            ->assertJsonPath('customer_quotes.1.id', $recent->id)
            ->assertJsonPath('customer_quotes.1.deal_label', null);

        // En la API oficial (Meta) no se ofrece: los archivos solo salen por QR.
        $meta = $this->makeAccount();
        $metaConv = WhatsappConversation::create([
            'account_id' => $meta->id, 'customer_id' => $customer->id, 'contact_phone' => '5215512340000', 'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);
        $this->actingAs($admin)->getJson("/admin/embudo-de-venta/{$metaConv->id}/mensajes")->assertOk()->assertJsonPath('customer_quotes', []);
    }

    public function test_chat_modal_renders_the_attach_menu(): void
    {
        $this->whatsappPipelineWithStages();
        $this->actingAs($this->adminUser())->get('/admin/embudo-de-venta')
            ->assertOk()
            ->assertSee('id="wfChatAttMenu"', false)
            ->assertSee('Archivo de tu equipo')
            ->assertSee('Cotización del cliente');
    }
}
