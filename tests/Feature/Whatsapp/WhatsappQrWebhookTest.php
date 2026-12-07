<?php

namespace Tests\Feature\Whatsapp;

use App\Http\Controllers\Public\WhatsappQrWebhookController;
use App\Models\AdminNotification;
use App\Models\Lead;
use App\Models\Role;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Support\LeadLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Webhook público del microservicio de WhatsApp QR (WhatsappQrWebhookController::receive(),
 * POST /whatsapp-qr/webhook) con el contrato de eventos status / message / ack.
 */
class WhatsappQrWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'qr-shared-secret';

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.whatsapp_qr.secret', self::SECRET);
    }

    private function makeAccount(array $overrides = []): WhatsappAccount
    {
        return WhatsappAccount::create(array_merge([
            'name'            => 'Cuenta QR de prueba',
            'phone_number'    => '',
            'connection_type' => 'baileys_qr',
            'session_id'      => 'session-webhook-test',
            'session_status'  => 'connected',
            'is_active'       => true,
        ], $overrides));
    }

    private function hook(array $payload, ?string $secret = self::SECRET)
    {
        $headers = $secret === null ? [] : ['Authorization' => 'Bearer ' . $secret];

        return $this->withHeaders($headers)->postJson('/whatsapp-qr/webhook', array_merge(['session_id' => 'session-webhook-test'], $payload));
    }

    private function inbound(array $overrides = []): array
    {
        return array_merge([
            'event'               => 'message',
            'external_message_id' => 'abc123',
            'timestamp'           => 1737400000,
            'from'                => '5219991234567',
            'from_jid'            => '5219991234567@s.whatsapp.net',
            'from_me'             => false,
            'message_type'        => 'text',
            'body'                => 'Hola',
        ], $overrides);
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'A', 'phone' => '5555555555',
            'email' => 'a-' . uniqid() . '@example.com', 'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    // ── Autenticación ───────────────────────────────────────────────────

    public function test_rechaza_secreto_invalido_o_ausente(): void
    {
        $this->makeAccount();

        $this->hook(['event' => 'status', 'status' => 'connected'], 'wrong-secret')->assertStatus(401);
        $this->hook(['event' => 'status', 'status' => 'connected'], null)->assertStatus(401);
    }

    public function test_sin_secreto_fuera_de_local_y_testing_responde_503(): void
    {
        Config::set('services.whatsapp_qr.secret', null);
        $account = $this->makeAccount(['session_status' => 'qr_pending']);

        foreach (['production', 'staging', 'demo'] as $env) {
            $this->app['env'] = $env;
            $this->hook(['event' => 'status', 'status' => 'connected'], null)->assertStatus(503);
        }

        $this->assertSame('qr_pending', $account->fresh()->session_status);
    }

    public function test_sin_secreto_en_local_o_testing_se_acepta(): void
    {
        Config::set('services.whatsapp_qr.secret', null);
        $account = $this->makeAccount(['session_status' => 'qr_pending']);

        $this->app['env'] = 'testing';
        $this->hook(['event' => 'status', 'status' => 'connected'], null)->assertOk();
        $this->assertSame('connected', $account->fresh()->session_status);

        $this->app['env'] = 'local';
        $this->hook(['event' => 'status', 'status' => 'disconnected'], null)->assertOk();
        $this->assertSame('disconnected', $account->fresh()->session_status);
    }

    public function test_session_id_desconocido_responde_200_sin_hacer_nada(): void
    {
        $this->hook($this->inbound(['session_id' => 'no-such-session']))
            ->assertOk()->assertJson(['received' => true]);

        $this->assertDatabaseCount('whatsapp_conversations', 0);
        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    // ── status ──────────────────────────────────────────────────────────

    public function test_status_actualiza_estado_y_telefono(): void
    {
        $account = $this->makeAccount(['session_status' => 'qr_pending']);

        $this->hook(['event' => 'status', 'status' => 'connected', 'phone' => '+52 1 444 123 4567', 'name' => 'Equiterm'])->assertOk();

        $account->refresh();
        $this->assertSame('connected', $account->session_status);
        $this->assertSame('5214441234567', $account->phone_number);
    }

    public function test_desconexion_avisa_al_personal_una_sola_vez(): void
    {
        $admin = $this->admin();
        $account = $this->makeAccount();

        $this->hook(['event' => 'status', 'status' => 'disconnected'])->assertOk();
        $this->hook(['event' => 'status', 'status' => 'disconnected'])->assertOk();

        $notes = AdminNotification::where('user_id', $admin->id)->where('type', 'whatsapp_session')->get();
        $this->assertCount(1, $notes);
        $this->assertSame('whatsapp_account', $notes[0]->subject_type);
        $this->assertSame($account->id, (int) $notes[0]->subject_id);
        $this->assertStringContainsString('desconectado', $notes[0]->title);

        $this->hook(['event' => 'status', 'status' => 'logged_out'])->assertOk();
        $this->assertSame(2, AdminNotification::where('user_id', $admin->id)->where('type', 'whatsapp_session')->count());
        $this->assertSame('logged_out', $account->fresh()->session_status);
    }

    public function test_qr_que_caduca_sin_escanear_no_avisa(): void
    {
        $admin = $this->admin();
        $account = $this->makeAccount(['session_status' => 'qr_pending']);

        $this->hook(['event' => 'status', 'status' => 'disconnected'])->assertOk();

        $this->assertSame('disconnected', $account->fresh()->session_status);
        $this->assertSame(0, AdminNotification::where('user_id', $admin->id)->where('type', 'whatsapp_session')->count());
    }

    public function test_conectada_desconectada_y_desvinculada_avisa_en_las_dos_transiciones(): void
    {
        $admin = $this->admin();
        $account = $this->makeAccount(['session_status' => 'connected']);

        $this->hook(['event' => 'status', 'status' => 'disconnected'])->assertOk();
        $this->hook(['event' => 'status', 'status' => 'logged_out'])->assertOk();

        $titles = AdminNotification::where('user_id', $admin->id)->where('type', 'whatsapp_session')
            ->orderBy('id')->pluck('title')->all();
        $this->assertCount(2, $titles);
        $this->assertStringContainsString('desconectado', $titles[0]);
        $this->assertStringContainsString('desvinculado', $titles[1]);
        $this->assertSame('logged_out', $account->fresh()->session_status);
    }

    // ── message entrante ────────────────────────────────────────────────

    public function test_el_candado_del_mensaje_se_libera_al_terminar(): void
    {
        $account = $this->makeAccount();

        $this->hook($this->inbound())->assertOk();

        $lock = Cache::lock("wa-qr-msg:{$account->id}:abc123", 30);
        $this->assertTrue($lock->get(), 'El candado del mensaje quedó tomado después de la petición.');
        $lock->release();
        $this->assertSame(1, WhatsappMessage::count());
    }

    public function test_numero_real_tras_lid_actualiza_el_lead_ligado(): void
    {
        $account = $this->makeAccount();

        $this->hook($this->inbound([
            'from' => '123456789012345', 'from_jid' => '123456789012345@lid', 'phone_resolved' => false,
        ]))->assertOk();

        $lead = Lead::firstOrFail();
        $this->assertSame('+123456789012345', $lead->phone_normalized);

        $this->hook($this->inbound([
            'external_message_id' => 'abc999', 'from' => '5219991234567',
            'from_jid' => '5219991234567@s.whatsapp.net', 'from_lid' => '123456789012345@lid', 'phone_resolved' => true,
        ]))->assertOk();

        $lead->refresh();
        $this->assertSame(1, Lead::count());
        $this->assertSame('+529991234567', $lead->phone_normalized);
        $this->assertSame('5219991234567', $lead->contact_phone);
        $this->assertSame(0, SystemLog::where('entity_type', 'lead')->where('action', 'whatsapp_lid_duplicate')->count());
    }

    public function test_numero_real_tras_lid_con_otro_lead_abierto_no_fusiona_y_lo_registra(): void
    {
        $account = $this->makeAccount();

        $this->hook($this->inbound([
            'from' => '123456789012345', 'from_jid' => '123456789012345@lid', 'phone_resolved' => false,
        ]))->assertOk();
        $lidLead = Lead::firstOrFail();

        $other = Lead::create([
            'source' => 'formulario', 'status' => 'nuevo', 'contact_name' => 'Juan del formulario',
            'contact_phone' => '999 123 4567', 'phone_normalized' => '+529991234567',
        ]);

        $this->hook($this->inbound([
            'external_message_id' => 'abc999', 'from' => '5219991234567',
            'from_jid' => '5219991234567@s.whatsapp.net', 'from_lid' => '123456789012345@lid', 'phone_resolved' => true,
        ]))->assertOk();

        $this->assertSame(2, Lead::count());
        $this->assertSame('nuevo', $other->fresh()->status);
        $this->assertNull($other->fresh()->whatsapp_conversation_id);
        $this->assertSame('+529991234567', $lidLead->fresh()->phone_normalized);

        $log = SystemLog::where('entity_type', 'lead')->where('entity_id', $lidLead->id)
            ->where('action', 'whatsapp_lid_duplicate')->firstOrFail();
        $this->assertStringContainsString('#' . $other->id, $log->description);

        $entry = collect(LeadLog::for($lidLead->fresh()))->firstWhere('title', 'Posible lead duplicado');
        $this->assertNotNull($entry);
        $this->assertStringContainsString('#' . $other->id, $entry['detail']);
    }

    public function test_archivo_marcado_too_large_guarda_el_mensaje_sin_archivo(): void
    {
        Storage::fake('public');
        $this->makeAccount();

        $this->hook($this->inbound([
            'message_type' => 'video', 'body' => 'Video de la caldera',
            'media'        => ['mimetype' => 'video/mp4', 'size' => 50 * 1024 * 1024, 'too_large' => true],
        ]))->assertOk();

        $message = WhatsappMessage::firstOrFail();
        $this->assertSame('video', $message->message_type);
        $this->assertNull($message->media_url);
        $this->assertStringContainsString('Video de la caldera', $message->content);
        $this->assertStringContainsString(WhatsappQrWebhookController::TOO_LARGE_NOTE, $message->content);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(1, Lead::count());
    }

    public function test_archivo_sin_caption_demasiado_grande_deja_solo_la_marca(): void
    {
        Storage::fake('public');
        $this->makeAccount();

        $this->hook($this->inbound([
            'message_type' => 'document', 'body' => null,
            'media'        => ['mimetype' => 'application/pdf', 'too_large' => true],
        ]))->assertOk();

        $message = WhatsappMessage::firstOrFail();
        $this->assertSame(WhatsappQrWebhookController::TOO_LARGE_NOTE, $message->content);
        $this->assertNull($message->media_url);
    }

    public function test_mensaje_entrante_crea_conversacion_mensaje_y_lead_con_push_name(): void
    {
        $account = $this->makeAccount();

        $this->hook($this->inbound(['push_name' => 'Juan Pérez']))->assertOk();

        $conversation = WhatsappConversation::where('account_id', $account->id)->firstOrFail();
        $this->assertSame('5219991234567', $conversation->contact_phone);
        $this->assertSame(1, $conversation->unread_count);

        $this->assertDatabaseHas('whatsapp_messages', [
            'conversation_id'     => $conversation->id,
            'sender_type'         => WhatsappMessage::SENDER_CONTACT,
            'content'             => 'Hola',
            'external_message_id' => 'abc123',
        ]);

        $lead = Lead::where('whatsapp_conversation_id', $conversation->id)->firstOrFail();
        $this->assertSame('Juan Pérez', $lead->contact_name);
        $this->assertNotNull($lead->reply_pending_at);
    }

    public function test_mensaje_repetido_no_se_inserta_dos_veces(): void
    {
        $this->makeAccount();

        $this->hook($this->inbound())->assertOk();
        $this->hook($this->inbound())->assertOk();

        $this->assertSame(1, WhatsappMessage::where('external_message_id', 'abc123')->count());
        $this->assertSame(1, WhatsappConversation::first()->unread_count);
    }

    public function test_reutiliza_la_conversacion_existente(): void
    {
        $account = $this->makeAccount();
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id, 'contact_phone' => '5219991234567',
            'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);

        $this->hook($this->inbound(['body' => 'Segundo mensaje']))->assertOk();

        $this->assertSame(1, WhatsappConversation::where('account_id', $account->id)->count());
        $this->assertDatabaseHas('whatsapp_messages', ['conversation_id' => $conversation->id, 'content' => 'Segundo mensaje']);
    }

    public function test_guarda_el_jid_lid_para_poder_contestar(): void
    {
        $account = $this->makeAccount();

        $this->hook($this->inbound([
            'from' => '123456789012345', 'from_jid' => '123456789012345@lid', 'phone_resolved' => false,
        ]))->assertOk();

        $conversation = WhatsappConversation::where('account_id', $account->id)->firstOrFail();
        $this->assertSame('123456789012345@lid', $conversation->contact_jid);

        // Después llega el número real del mismo contacto: misma conversación, ya con teléfono.
        $this->hook($this->inbound([
            'external_message_id' => 'abc999', 'from' => '5219991234567',
            'from_jid' => '5219991234567@s.whatsapp.net', 'from_lid' => '123456789012345@lid', 'phone_resolved' => true,
        ]))->assertOk();

        $this->assertSame(1, WhatsappConversation::count());
        $this->assertSame('5219991234567', $conversation->fresh()->contact_phone);
    }

    public function test_imagen_se_guarda_fuera_de_public_y_se_ve_con_sesion(): void
    {
        $base = storage_path('framework/testing/uploads-' . uniqid());
        config(['uploads.base_path' => $base]);
        $account = $this->makeAccount();

        $this->hook($this->inbound([
            'message_type' => 'image',
            'body'         => 'Mira la caldera',
            'media'        => ['mimetype' => 'image/jpeg', 'base64' => base64_encode('fake-jpeg-bytes')],
        ]))->assertOk();

        $message = WhatsappMessage::firstOrFail();
        $this->assertSame('image', $message->message_type);
        $this->assertSame('Mira la caldera', $message->content);
        $this->assertNotNull($message->media_url);
        $this->assertStringContainsString('/whatsapp-media/' . $account->id . '/' . now()->format('Y/m') . '/', $message->media_url);
        $this->assertStringNotContainsString('/storage/', $message->media_url);
        $this->assertStringEndsWith('.jpg', $message->media_url);

        $files = glob($base . '/whatsapp-media/' . $account->id . '/*/*/*.jpg');
        $this->assertCount(1, $files);
        $this->assertSame('fake-jpeg-bytes', file_get_contents($files[0]));

        // Sin sesión no se ve; con sesión del panel (permiso de la bandeja) sí.
        $path = parse_url($message->media_url, PHP_URL_PATH);
        $this->get($path)->assertRedirect();
        $role = \App\Models\Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $admin = \App\Models\User::create(['first_name' => 'A', 'last_name' => 'B', 'position' => 'x', 'phone' => '5555555555', 'email' => 'wa-' . uniqid() . '@x.com', 'password' => bcrypt('p'), 'status' => 'active', 'rfc' => 'XAXX010101000', 'role_id' => $role->id]);
        $this->actingAs($admin)->get($path)->assertOk();

        \Illuminate\Support\Facades\File::deleteDirectory($base);
    }

    public function test_url_vieja_de_storage_se_sirve_aunque_falte_el_enlace(): void
    {
        $rel = 'whatsapp-media/9/2026/11/vieja.jpg';
        @mkdir(dirname(storage_path('app/public/' . $rel)), 0775, true);
        file_put_contents(storage_path('app/public/' . $rel), 'old-bytes');
        $role = \App\Models\Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $admin = \App\Models\User::create(['first_name' => 'A', 'last_name' => 'B', 'position' => 'x', 'phone' => '5555555555', 'email' => 'wa-' . uniqid() . '@x.com', 'password' => bcrypt('p'), 'status' => 'active', 'rfc' => 'XAXX010101000', 'role_id' => $role->id]);

        $this->actingAs($admin)->get('/storage/' . $rel)->assertOk();
        $this->actingAs($admin)->get('/storage/whatsapp-media/../../.env')->assertNotFound();

        @unlink(storage_path('app/public/' . $rel));
    }

    public function test_archivo_de_tipo_no_permitido_no_se_guarda(): void
    {
        Storage::fake('public');
        $this->makeAccount();

        $this->hook($this->inbound([
            'message_type' => 'document', 'body' => null,
            'media'        => ['mimetype' => 'application/x-msdownload', 'filename' => 'virus.exe', 'base64' => base64_encode('MZ')],
        ]))->assertOk();

        $this->assertNull(WhatsappMessage::firstOrFail()->media_url);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_ubicacion_se_guarda_como_texto_con_enlace(): void
    {
        $this->makeAccount();

        $this->hook($this->inbound([
            'message_type' => 'location', 'body' => null,
            'location'     => ['lat' => 21.88, 'lng' => -102.29, 'name' => 'Planta'],
        ]))->assertOk();

        $message = WhatsappMessage::firstOrFail();
        $this->assertSame('location', $message->message_type);
        $this->assertStringContainsString('📍 21.88,-102.29 (Planta)', $message->content);
        $this->assertStringContainsString('https://www.google.com/maps?q=21.88,-102.29', $message->content);
    }

    // ── message propio (contestado desde el teléfono) ───────────────────

    public function test_mensaje_propio_se_guarda_como_del_agente_y_limpia_pendiente(): void
    {
        $account = $this->makeAccount();
        $this->hook($this->inbound())->assertOk();

        $conversation = WhatsappConversation::firstOrFail();
        $lead = Lead::where('whatsapp_conversation_id', $conversation->id)->firstOrFail();
        $this->assertNotNull($lead->reply_pending_at);
        $leads = Lead::count();

        $this->hook($this->inbound(['external_message_id' => 'own-1', 'from_me' => true, 'body' => 'Claro, te llamo']))->assertOk();

        $this->assertDatabaseHas('whatsapp_messages', [
            'conversation_id'     => $conversation->id,
            'sender_type'         => WhatsappMessage::SENDER_AGENT,
            'content'             => 'Claro, te llamo',
            'external_message_id' => 'own-1',
        ]);
        $this->assertNull($lead->fresh()->reply_pending_at);
        $this->assertSame($leads, Lead::count());
        $this->assertSame(1, $conversation->fresh()->unread_count);
    }

    public function test_eco_de_lo_que_envio_laravel_no_se_duplica(): void
    {
        $account = $this->makeAccount();
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id, 'contact_phone' => '5219991234567',
            'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);
        $conversation->messages()->create([
            'sender_type' => WhatsappMessage::SENDER_AGENT, 'message_type' => 'text',
            'content' => 'Enviado desde el CRM', 'external_message_id' => 'sent-1', 'sent_at' => now(),
        ]);

        $this->hook($this->inbound(['external_message_id' => 'sent-1', 'from_me' => true, 'body' => 'Enviado desde el CRM']))->assertOk();

        $this->assertSame(1, WhatsappMessage::count());
    }

    public function test_mensaje_propio_sin_conversacion_la_crea_sin_lead(): void
    {
        $this->makeAccount();

        $this->hook($this->inbound(['external_message_id' => 'own-2', 'from_me' => true, 'body' => 'Hola, te escribo de Equiterm']))->assertOk();

        $this->assertSame(1, WhatsappConversation::count());
        $this->assertSame(WhatsappMessage::SENDER_AGENT, WhatsappMessage::firstOrFail()->sender_type);
        $this->assertSame(0, Lead::count());
    }

    // ── ack ─────────────────────────────────────────────────────────────

    public function test_ack_marca_entregado_y_leido(): void
    {
        $account = $this->makeAccount();
        $conversation = WhatsappConversation::create([
            'account_id' => $account->id, 'contact_phone' => '5219991234567',
            'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);
        $message = $conversation->messages()->create([
            'sender_type' => WhatsappMessage::SENDER_AGENT, 'message_type' => 'text',
            'content' => 'Hola', 'external_message_id' => 'sent-2', 'sent_at' => now(),
        ]);

        $this->hook(['event' => 'ack', 'external_message_id' => 'sent-2', 'status' => 'delivered'])->assertOk();
        $this->assertNotNull($message->fresh()->delivered_at);
        $this->assertNull($message->fresh()->read_at);

        $this->hook(['event' => 'ack', 'external_message_id' => 'sent-2', 'status' => 'read'])->assertOk();
        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_ack_de_otra_cuenta_no_toca_el_mensaje(): void
    {
        $this->makeAccount();
        $other = $this->makeAccount(['session_id' => 'otra-sesion']);
        $conversation = WhatsappConversation::create([
            'account_id' => $other->id, 'contact_phone' => '5219991234567',
            'status' => 'open', 'started_at' => now(), 'unread_count' => 0,
        ]);
        $message = $conversation->messages()->create([
            'sender_type' => WhatsappMessage::SENDER_AGENT, 'message_type' => 'text',
            'content' => 'Hola', 'external_message_id' => 'sent-3', 'sent_at' => now(),
        ]);

        $this->hook(['event' => 'ack', 'external_message_id' => 'sent-3', 'status' => 'read'])->assertOk();

        $this->assertNull($message->fresh()->read_at);
    }
}
