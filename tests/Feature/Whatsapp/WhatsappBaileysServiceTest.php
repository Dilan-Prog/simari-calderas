<?php

namespace Tests\Feature\Whatsapp;

use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Services\WhatsappBaileysService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * App\Services\WhatsappBaileysService contra Http::fake() -- nunca se llama
 * al microservicio Node.js real de whatsapp-qr-service/. Mismo patrón que
 * WhatsappServiceTest (Meta Cloud API): se verifica que el servicio arma la
 * llamada HTTP correctamente, persiste el WhatsappMessage resultante, y
 * jamás lanza una excepción hacia el caller ante un microservicio caído.
 */
class WhatsappBaileysServiceTest extends TestCase
{
    use RefreshDatabase;

    private function configureQrService(string $url = 'https://qr.example.test', string $secret = 'qr-shared-secret'): void
    {
        Config::set('services.whatsapp_qr.url', $url);
        Config::set('services.whatsapp_qr.secret', $secret);
    }

    private function makeAccount(array $overrides = []): WhatsappAccount
    {
        return WhatsappAccount::create(array_merge([
            'name'            => 'Cuenta QR de prueba',
            'phone_number'    => '+52 55 9876 5432',
            'connection_type' => 'baileys_qr',
            'is_active'       => true,
        ], $overrides));
    }

    private function makeConversation(WhatsappAccount $account, array $overrides = []): WhatsappConversation
    {
        return WhatsappConversation::create(array_merge([
            'account_id'    => $account->id,
            'contact_phone' => '+52 1 55 1234 5678',
            'status'        => 'open',
            'started_at'    => now(),
            'unread_count'  => 0,
        ], $overrides));
    }

    public function test_send_text_message_posts_to_qr_service_and_persists_message(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-abc123']);
        $conversation = $this->makeConversation($account);

        Http::fake([
            'qr.example.test/*' => Http::response([
                'success' => true,
                'id'      => 'baileys-msg-1',
            ], 200),
        ]);

        $service = app(WhatsappBaileysService::class);
        $message = $service->sendTextMessage($conversation, 'Hola desde QR');
        $this->assertNull($service->lastError);

        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://qr.example.test/sessions/{$account->session_id}/send"
                && $request->hasHeader('Authorization', 'Bearer qr-shared-secret')
                && $request['to'] === '5215512345678'
                && $request['text'] === 'Hola desde QR';
        });

        $this->assertInstanceOf(WhatsappMessage::class, $message);
        $this->assertDatabaseHas('whatsapp_messages', [
            'id'                   => $message->id,
            'conversation_id'      => $conversation->id,
            'sender_type'          => WhatsappMessage::SENDER_AGENT,
            'message_type'         => 'text',
            'content'              => 'Hola desde QR',
            'is_template'          => false,
            'external_message_id'  => 'baileys-msg-1',
        ]);

        $this->assertNotNull($conversation->fresh()->last_message_at);
    }

    public function test_send_text_message_does_not_throw_on_non_2xx_response_and_still_creates_message(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-fail']);
        $conversation = $this->makeConversation($account);

        Http::fake([
            'qr.example.test/*' => Http::response(['success' => false, 'error' => 'session not connected'], 500),
        ]);

        $service = app(WhatsappBaileysService::class);
        $message = $service->sendTextMessage($conversation, 'Texto que falla');
        $this->assertSame('session not connected', $service->lastError['message']);

        // No lanza excepción (llegar hasta aquí ya lo confirma) y, al igual
        // que WhatsappService, el WhatsappMessage se crea de todas formas
        // (registro local del intento de envío) -- solo sin
        // external_message_id porque el microservicio no confirmó éxito.
        $this->assertDatabaseHas('whatsapp_messages', [
            'id'                   => $message->id,
            'conversation_id'      => $conversation->id,
            'content'              => 'Texto que falla',
            'external_message_id'  => null,
        ]);
    }

    public function test_send_text_message_does_not_throw_on_connection_exception(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-down']);
        $conversation = $this->makeConversation($account);

        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
        });

        $service = app(WhatsappBaileysService::class);
        $message = $service->sendTextMessage($conversation, 'Servicio caído');
        $this->assertSame('unreachable', $service->lastError['code']);

        $this->assertDatabaseHas('whatsapp_messages', [
            'id'                   => $message->id,
            'content'              => 'Servicio caído',
            'external_message_id'  => null,
        ]);
    }

    public function test_approved_templates_always_returns_empty_array(): void
    {
        $account = $this->makeAccount();

        $this->assertSame([], app(WhatsappBaileysService::class)->approvedTemplates($account));
    }

    public function test_is_within_24h_window_always_returns_true(): void
    {
        $account = $this->makeAccount();
        $conversation = $this->makeConversation($account);

        // Sin ningún mensaje entrante todavía -- WhatsappService devolvería
        // false en este caso, pero Baileys/QR no tiene ventana de 24h.
        $this->assertTrue(app(WhatsappBaileysService::class)->isWithin24hWindow($conversation));
    }

    public function test_start_session_generates_session_id_when_missing_and_persists_status(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount();
        $this->assertNull($account->session_id);

        Http::fake([
            'qr.example.test/*' => Http::response(['status' => 'qr_pending', 'qr' => 'AAAA'], 200),
        ]);

        $result = app(WhatsappBaileysService::class)->startSession($account);

        $this->assertSame('qr_pending', $result['status']);
        $this->assertSame('data:image/png;base64,AAAA', $result['qr']);

        $account->refresh();
        $this->assertNotNull($account->session_id);
        $this->assertSame('qr_pending', $account->session_status);

        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://qr.example.test/sessions/{$account->session_id}/start"
                && $request->method() === 'POST';
        });
    }

    public function test_start_session_reuses_existing_session_id(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'already-existing']);

        Http::fake([
            'qr.example.test/*' => Http::response(['status' => 'connected', 'qr' => null], 200),
        ]);

        app(WhatsappBaileysService::class)->startSession($account);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://qr.example.test/sessions/already-existing/start';
        });

        $this->assertSame('already-existing', $account->fresh()->session_id);
    }

    public function test_start_session_degrades_to_disconnected_when_service_unreachable(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_status' => 'connected']);

        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
        });

        $result = app(WhatsappBaileysService::class)->startSession($account);

        $this->assertSame('disconnected', $result['status']);
        $this->assertNull($result['qr']);

        // El servicio real NO sobrescribe session_status en la BD cuando la
        // llamada falla (excepción o respuesta no exitosa) -- solo persiste
        // el nuevo estado cuando el microservicio responde con éxito (ver
        // WhatsappBaileysService::callSessionEndpoint()). El último estado
        // conocido se preserva en vez de pisarlo con un fallo transitorio.
        $this->assertSame('connected', $account->fresh()->session_status);
    }

    public function test_start_session_degrades_to_disconnected_on_non_2xx_response(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount();

        Http::fake([
            'qr.example.test/*' => Http::response(['error' => 'boom'], 500),
        ]);

        $result = app(WhatsappBaileysService::class)->startSession($account);

        $this->assertSame('disconnected', $result['status']);
        $this->assertNull($result['qr']);
    }

    public function test_session_status_is_read_only_get_request(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-xyz']);

        Http::fake([
            'qr.example.test/*' => Http::response(['status' => 'connected', 'qr' => null], 200),
        ]);

        $result = app(WhatsappBaileysService::class)->sessionStatus($account);

        $this->assertSame('connected', $result['status']);

        Http::assertSent(function ($request) use ($account) {
            return $request->url() === "https://qr.example.test/sessions/{$account->session_id}/status"
                && $request->method() === 'GET';
        });

        $this->assertSame('connected', $account->fresh()->session_status);
    }

    public function test_session_status_degrades_to_disconnected_when_service_unreachable(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-xyz']);

        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
        });

        $result = app(WhatsappBaileysService::class)->sessionStatus($account);

        $this->assertSame('disconnected', $result['status']);
        $this->assertNull($result['qr']);
    }

    public function test_session_status_without_session_id_returns_disconnected_without_calling_service(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount();
        $this->assertNull($account->session_id);

        Http::preventStrayRequests();
        Http::fake();

        $result = app(WhatsappBaileysService::class)->sessionStatus($account);

        $this->assertSame('disconnected', $result['status']);
        $this->assertNull($result['qr']);
        Http::assertNothingSent();
    }
    public function test_send_text_message_uses_lid_jid_when_phone_is_unknown(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-lid']);
        $conversation = $this->makeConversation($account, [
            'contact_phone' => '123456789012345',
            'contact_jid'   => '123456789012345@lid',
        ]);

        Http::fake(['qr.example.test/*' => Http::response(['success' => true, 'id' => 'm-lid'], 200)]);

        app(WhatsappBaileysService::class)->sendTextMessage($conversation, 'Hola');

        Http::assertSent(fn ($request) => $request['to'] === '123456789012345@lid');
    }

    public function test_send_text_message_prefers_real_phone_over_lid(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-lid2']);
        $conversation = $this->makeConversation($account, ['contact_jid' => '999888777666555@lid']);

        Http::fake(['qr.example.test/*' => Http::response(['success' => true, 'id' => 'm-ph'], 200)]);

        app(WhatsappBaileysService::class)->sendTextMessage($conversation, 'Hola');

        Http::assertSent(fn ($request) => $request['to'] === '5215512345678');
    }

    public function test_send_text_message_reuses_echo_already_stored_by_webhook(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-echo']);
        $conversation = $this->makeConversation($account);
        $echo = $conversation->messages()->create([
            'sender_type' => WhatsappMessage::SENDER_AGENT, 'message_type' => 'text',
            'content' => 'Hola', 'external_message_id' => 'dup-1', 'sent_at' => now(),
        ]);

        Http::fake(['qr.example.test/*' => Http::response(['success' => true, 'id' => 'dup-1'], 200)]);

        $message = app(WhatsappBaileysService::class)->sendTextMessage($conversation, 'Hola');

        $this->assertSame($echo->id, $message->id);
        $this->assertSame(1, WhatsappMessage::count());
    }

    public function test_send_template_message_is_refused_without_calling_service(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-tpl']);
        $conversation = $this->makeConversation($account);

        Http::preventStrayRequests();
        Http::fake();

        $service = app(WhatsappBaileysService::class);
        $message = $service->sendTemplateMessage($conversation, 'bienvenida', ['Juan']);

        Http::assertNothingSent();
        $this->assertSame('Las cuentas QR no usan plantillas', $service->lastError['message']);
        $this->assertNull($message->external_message_id);
    }

    public function test_session_status_saves_phone_reported_by_service(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-phone', 'phone_number' => '']);

        Http::fake(['qr.example.test/*' => Http::response(['status' => 'connected', 'qr' => null, 'phone' => '5214441234567', 'name' => 'Equiterm'], 200)]);

        app(WhatsappBaileysService::class)->sessionStatus($account);

        $this->assertSame('5214441234567', $account->fresh()->phone_number);
        $this->assertSame('connected', $account->fresh()->session_status);
    }

    public function test_logout_calls_service_and_marks_account_logged_out(): void
    {
        $this->configureQrService();

        $account = $this->makeAccount(['session_id' => 'session-out', 'session_status' => 'connected']);

        Http::fake(['qr.example.test/*' => Http::response(['success' => true, 'status' => 'logged_out'], 200)]);

        $this->assertTrue(app(WhatsappBaileysService::class)->logout($account));

        Http::assertSent(fn ($request) => $request->url() === 'https://qr.example.test/sessions/session-out/logout'
            && $request->method() === 'POST');
        $this->assertSame('logged_out', $account->fresh()->session_status);
    }

    public function test_health_reports_service_down(): void
    {
        $this->configureQrService();

        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('refused');
        });

        $down = app(WhatsappBaileysService::class)->health();

        $this->assertFalse($down['ok']);
        $this->assertSame('El servicio de WhatsApp QR no está corriendo.', $down['message']);
    }

    public function test_health_ok_when_service_answers(): void
    {
        $this->configureQrService();

        Http::fake(['qr.example.test/*' => Http::response(['ok' => true, 'sessions' => 1, 'auth' => true], 200)]);

        $this->assertTrue(app(WhatsappBaileysService::class)->health()['ok']);

        Http::assertSent(fn ($request) => $request->url() === 'https://qr.example.test/health'
            && $request->hasHeader('Authorization', 'Bearer qr-shared-secret'));
    }

    public function test_health_con_401_avisa_que_el_secreto_no_coincide(): void
    {
        $this->configureQrService();

        Http::fake(['qr.example.test/*' => Http::response(['ok' => false, 'auth' => false], 401)]);

        $health = app(WhatsappBaileysService::class)->health();

        $this->assertFalse($health['ok']);
        $this->assertSame(WhatsappBaileysService::SECRET_MISMATCH_MESSAGE, $health['message']);
    }

    public function test_health_con_auth_false_avisa_que_el_secreto_no_coincide(): void
    {
        $this->configureQrService();

        Http::fake(['qr.example.test/*' => Http::response(['ok' => true, 'sessions' => 0, 'auth' => false], 200)]);

        $health = app(WhatsappBaileysService::class)->health();

        $this->assertFalse($health['ok']);
        $this->assertStringContainsString('el secreto no coincide', $health['message']);
    }

    public function test_send_con_409_retoma_la_sesion_y_reenvia(): void
    {
        $this->configureQrService();
        $account = $this->makeAccount(['session_id' => 'sess-409', 'session_status' => 'connected']);
        $conversation = $this->makeConversation($account);

        $sends = 0;
        Http::fake(function ($request) use (&$sends) {
            $url = $request->url();
            if (str_ends_with($url, '/send')) {
                return ++$sends === 1
                    ? Http::response(['success' => false, 'error' => 'La sesion no esta conectada.'], 409)
                    : Http::response(['success' => true, 'id' => 'WAMSG-OK'], 200);
            }
            if (str_ends_with($url, '/status')) {
                return Http::response(['status' => 'disconnected', 'has_credentials' => true], 200);
            }
            if (str_ends_with($url, '/start')) {
                return Http::response(['status' => 'connected', 'phone' => '5215598765432'], 200);
            }

            return Http::response([], 404);
        });

        $service = app(WhatsappBaileysService::class);
        $message = $service->sendTextMessage($conversation, 'Hola');

        $this->assertSame('WAMSG-OK', $message->external_message_id);
        $this->assertNull($service->lastError);
        $this->assertSame(2, $sends);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/start') && ! isset($r->data()['fresh']));
        $this->assertSame('connected', $account->fresh()->session_status);
    }

    public function test_send_con_409_sin_credenciales_no_pide_qr_y_explica_que_hacer(): void
    {
        $this->configureQrService();
        $account = $this->makeAccount(['session_id' => 'sess-gone', 'session_status' => 'connected']);
        $conversation = $this->makeConversation($account);

        Http::fake([
            'qr.example.test/sessions/sess-gone/send'   => Http::response(['success' => false, 'error' => 'La sesion no esta conectada.'], 409),
            'qr.example.test/sessions/sess-gone/status' => Http::response(['status' => 'disconnected', 'has_credentials' => false], 200),
        ]);

        $service = app(WhatsappBaileysService::class);
        $message = $service->sendTextMessage($conversation, 'Hola');

        $this->assertNull($message->external_message_id);
        $this->assertSame('not_connected', $service->lastError['code']);
        $this->assertStringContainsString('Reconectar', $service->lastError['message']);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/start'));
        // El panel ya no dice «Conectado»: quedó el estado real.
        $this->assertSame('disconnected', $account->fresh()->session_status);
    }

    public function test_keepalive_sincroniza_el_estado_y_retoma_la_sesion_caida(): void
    {
        $this->configureQrService();
        $account = $this->makeAccount(['session_id' => 'sess-keep', 'session_status' => 'connected']);
        $other = $this->makeAccount(['session_id' => 'sess-nocreds', 'session_status' => 'connected']);

        Http::fake([
            'qr.example.test/health'                      => Http::response(['ok' => true, 'auth' => true], 200),
            'qr.example.test/sessions/sess-keep/status'   => Http::response(['status' => 'disconnected', 'has_credentials' => true], 200),
            'qr.example.test/sessions/sess-keep/start'    => Http::response(['status' => 'connected'], 200),
            'qr.example.test/sessions/sess-nocreds/status' => Http::response(['status' => 'disconnected', 'has_credentials' => false], 200),
        ]);

        $this->artisan('whatsapp-qr:keepalive')->assertSuccessful();

        $this->assertSame('connected', $account->fresh()->session_status);
        $this->assertSame('disconnected', $other->fresh()->session_status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'sess-keep/start'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), 'sess-nocreds/start'));

        // Dentro de 5 min no se vuelve a intentar retomar la misma cuenta.
        $account->update(['session_status' => 'disconnected']);
        Http::fake([
            'qr.example.test/health'  => Http::response(['ok' => true, 'auth' => true], 200),
            'qr.example.test/sessions/*' => Http::response(['status' => 'disconnected', 'has_credentials' => true], 200),
        ]);
        $this->artisan('whatsapp-qr:keepalive')->assertSuccessful();
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), 'sess-keep/start'));
    }
}
