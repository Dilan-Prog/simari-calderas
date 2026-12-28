<?php

namespace Tests\Feature\Crm;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Bandeja de leads con WhatsApp QR (Baileys): misma vista que la API oficial, pero sin ventana
 * de 24 h ni plantillas. El microservicio siempre va con Http::fake (http://qr.test).
 */
class LeadInboxWhatsappQrTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
        config(['services.whatsapp_qr.url' => 'http://qr.test', 'services.whatsapp_qr.secret' => 's']);
        $role = Role::firstOrCreate(['name_role' => 'Administrador'], ['name_role_es' => 'Administrador']);
        $this->admin = User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'u-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active', 'rfc' => 'RFC' . strtoupper(substr(uniqid(), -8)), 'role_id' => $role->id,
        ]);
    }

    private function qrAccount(array $over = []): WhatsappAccount
    {
        return WhatsappAccount::create(array_merge([
            'name'            => 'Ventas QR',
            'phone_number'    => '+52 449 111 2222',
            'provider'        => 'baileys',
            'connection_type' => WhatsappAccount::CONNECTION_QR,
            'session_id'      => 'sess-1',
            'session_status'  => 'connected',
            'is_active'       => true,
        ], $over));
    }

    private function metaAccount(): WhatsappAccount
    {
        return WhatsappAccount::create([
            'name'                   => 'Oficial',
            'phone_number'           => '+52 449 000 0000',
            'phone_number_id'        => '1100000000000001',
            'provider'               => 'meta_cloud_api',
            'connection_type'        => WhatsappAccount::CONNECTION_META,
            'encrypted_access_token' => WhatsappAccount::encryptAccessToken('TOKEN'),
            'is_active'              => true,
        ]);
    }

    private function lead(array $over = []): Lead
    {
        return Lead::create(array_merge([
            'source' => 'whatsapp', 'status' => 'nuevo', 'contact_name' => 'Ana Torres',
            'contact_phone' => '449 123 4567', 'phone_normalized' => '+524491234567',
            'last_activity_at' => now(),
        ], $over));
    }

    private function conversationWithInbound(WhatsappAccount $account, Lead $lead, float $hoursAgo, array $message = []): WhatsappConversation
    {
        $c = WhatsappConversation::create([
            'account_id' => $account->id, 'contact_phone' => '524491234567', 'status' => 'open',
            'started_at' => now()->subHours($hoursAgo), 'unread_count' => 1,
        ]);
        $c->messages()->create(array_merge([
            'sender_type' => WhatsappMessage::SENDER_CONTACT, 'message_type' => 'text', 'content' => 'Hola, necesito una cotización',
            'is_template' => false, 'sent_at' => now()->subHours($hoursAgo),
        ], $message));
        $lead->update(['whatsapp_conversation_id' => $c->id]);

        return $c;
    }

    private function preferAccount(WhatsappAccount $account): void
    {
        Setting::updateOrCreate(['key' => 'funnel.whatsapp_account_id'], ['value' => (string) $account->id, 'type' => 'string', 'group_name' => 'integraciones', 'is_public' => false]);
        (new ReflectionProperty(Setting::class, 'cache'))->setValue(null, []);
    }

    private function page(Lead $lead): string
    {
        return $this->actingAs($this->admin)->get(route('admin.leads-inbox.index', ['lead' => $lead->id]))->assertOk()->getContent();
    }

    public function test_con_cuenta_qr_conectada_y_sin_token_el_compositor_queda_listo_sin_ventana_ni_plantillas(): void
    {
        $account = $this->qrAccount();
        $lead = $this->lead();
        // Último mensaje del cliente hace 30 h: en la API oficial la ventana estaría cerrada.
        $this->conversationWithInbound($account, $lead, 30);

        $html = $this->page($lead);

        $this->assertStringContainsString(route('admin.leads-inbox.whatsapp.send', $lead), $html);
        $this->assertStringContainsString('data-wa-window="open"', $html);
        $this->assertStringContainsString('lw-wa-channel--qr', $html);
        $this->assertStringContainsString('texto libre, sin ventana de 24 h', $html);
        $this->assertStringNotContainsString('Ventana de 24 h cerrada', $html);
        $this->assertStringNotContainsString('name="template_name"', $html);
        $this->assertStringNotContainsString('value="template"', $html);
    }

    public function test_los_mensajes_de_plantilla_que_no_se_pudieron_leer_se_muestran_con_etiqueta_clara(): void
    {
        $lead = $this->lead();
        $this->conversationWithInbound($this->qrAccount(), $lead, 1, ['message_type' => 'other', 'content' => '[templateMessage]']);

        $html = $this->page($lead);
        $this->assertStringNotContainsString('[templateMessage]', $html);
        $this->assertStringContainsString('Mensaje automático de la empresa con botones o plantilla', $html);
    }

    public function test_envia_texto_por_qr_guarda_el_mensaje_y_limpia_el_pendiente(): void
    {
        Http::fake(['qr.test/*' => Http::response(['success' => true, 'id' => 'BAE5QR1'])]);
        $account = $this->qrAccount();
        $lead = $this->lead();
        $lead->forceFill(['reply_pending_at' => now()])->save();
        $conv = $this->conversationWithInbound($account, $lead, 30);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => '  Claro, te mando la cotización  '])
            ->assertRedirect(route('admin.leads-inbox.index', ['lead' => $lead->id]))
            ->assertSessionHas('success');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://qr.test/sessions/sess-1/send'
            && $r['text'] === 'Claro, te mando la cotización' && $r->hasHeader('Authorization', 'Bearer s'));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com'));

        $msg = $conv->messages()->where('sender_type', 'agent')->firstOrFail();
        $this->assertSame('BAE5QR1', $msg->external_message_id);
        $fresh = $lead->fresh();
        $this->assertNull($fresh->reply_pending_at);
        $this->assertSame('contactado', $fresh->status);
        $this->assertSame($conv->id, $fresh->whatsapp_conversation_id);
    }

    public function test_si_el_microservicio_rechaza_el_envio_no_queda_el_mensaje_y_se_explica(): void
    {
        Http::fake(['qr.test/*' => Http::response(['success' => false, 'error' => 'Sesión cerrada en el teléfono'])]);
        $account = $this->qrAccount();
        $lead = $this->lead();
        $conv = $this->conversationWithInbound($account, $lead, 1);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => 'Hola'])
            ->assertSessionHas('error');

        $this->assertStringContainsString('WhatsApp QR no aceptó el mensaje', session('error'));
        $this->assertStringContainsString('Sesión cerrada en el teléfono', session('error'));
        $this->assertSame(0, $conv->messages()->where('sender_type', 'agent')->count());
        $this->assertSame('nuevo', $lead->fresh()->status);
    }

    public function test_las_plantillas_se_rechazan_para_qr(): void
    {
        Http::fake();
        $account = $this->qrAccount();
        $lead = $this->lead();
        $conv = $this->conversationWithInbound($account, $lead, 1);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), [
            'type' => 'template', 'template_name' => 'hello_world', 'language' => 'es_MX',
        ])->assertSessionHas('error');
        $this->assertStringContainsString('plantillas', session('error'));

        $this->actingAs($this->admin)->getJson(route('admin.leads-inbox.whatsapp.templates', $lead))
            ->assertOk()
            ->assertJsonPath('templates', [])
            ->assertJsonPath('supports_templates', false);

        Http::assertNothingSent();
        $this->assertSame(0, $conv->messages()->where('sender_type', 'agent')->count());
    }

    public function test_con_la_sesion_qr_desconectada_se_pide_vincular_el_numero(): void
    {
        Http::fake();
        $account = $this->qrAccount(['session_status' => 'disconnected']);
        $lead = $this->lead();
        $this->conversationWithInbound($account, $lead, 1);

        $html = $this->page($lead);
        $this->assertStringContainsString('Vincula el número en Integraciones &gt; WhatsApp QR', $html);
        $this->assertStringContainsString('lw-wa-channel--qr', $html);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => 'Hola'])
            ->assertSessionHas('error');
        $this->assertStringContainsString('Vincula el número en Integraciones > WhatsApp QR', session('error'));

        // Se intenta retomar la sesión (status/start), pero el mensaje nunca se envía.
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/send'));
    }

    public function test_la_cuenta_qr_preferida_del_embudo_va_primero(): void
    {
        Http::fake(['qr.test/*' => Http::response(['success' => true, 'id' => 'BAE5QR2'])]);
        $meta = $this->metaAccount();
        $qr = $this->qrAccount();
        $this->preferAccount($qr);
        $lead = $this->lead(['whatsapp_conversation_id' => null]);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => 'Hola Ana'])
            ->assertSessionHas('success');

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'http://qr.test/'));
        $conv = WhatsappConversation::where('account_id', $qr->id)->firstOrFail();
        $this->assertSame($conv->id, $lead->fresh()->whatsapp_conversation_id);
        $this->assertSame(0, WhatsappConversation::where('account_id', $meta->id)->count());
    }

    public function test_con_cuenta_meta_sigue_la_ventana_de_24_h(): void
    {
        Http::fake();
        $account = $this->metaAccount();
        $lead = $this->lead();
        $conv = $this->conversationWithInbound($account, $lead, 30);

        $html = $this->page($lead);
        $this->assertStringContainsString('Ventana de 24 h cerrada', $html);
        $this->assertStringContainsString('data-wa-window="closed"', $html);
        $this->assertStringContainsString('lw-wa-channel--api', $html);
        $this->assertStringContainsString('name="template_name"', $html);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => 'Hola'])
            ->assertSessionHas('error');
        $this->assertStringContainsString('24 h', session('error'));

        Http::assertNothingSent();
        $this->assertSame(0, $conv->messages()->where('sender_type', 'agent')->count());
    }

    public function test_muestra_los_medios_entrantes_y_escapa_el_texto_del_contacto(): void
    {
        $account = $this->qrAccount();
        $lead = $this->lead();
        $conv = $this->conversationWithInbound($account, $lead, 1, [
            'message_type' => 'image', 'content' => '<script>alert(1)</script> mira', 'media_url' => 'https://cdn.example.test/wa/foto.jpg',
        ]);
        $conv->messages()->create([
            'sender_type' => WhatsappMessage::SENDER_CONTACT, 'message_type' => 'audio', 'content' => null,
            'media_url' => 'whatsapp-media/nota.ogg', 'is_template' => false, 'sent_at' => now()->subMinutes(30),
        ]);
        $conv->messages()->create([
            'sender_type' => WhatsappMessage::SENDER_CONTACT, 'message_type' => 'document', 'content' => 'contrato',
            'media_url' => 'javascript:alert(1)', 'is_template' => false, 'sent_at' => now()->subMinutes(20),
        ]);
        $conv->messages()->create([
            'sender_type' => WhatsappMessage::SENDER_CONTACT, 'message_type' => 'location',
            'content' => 'Ubicación: https://maps.google.com/?q=21.88,-102.29', 'is_template' => false, 'sent_at' => now()->subMinutes(10),
        ]);

        $html = $this->page($lead);

        $this->assertStringContainsString('<img src="https://cdn.example.test/wa/foto.jpg"', $html);
        $this->assertStringContainsString('<audio controls', $html);
        $this->assertStringContainsString('whatsapp-media/nota.ogg', $html);
        $this->assertStringNotContainsString('javascript:alert(1)', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; mira', $html);
        $this->assertStringContainsString('<a href="https://maps.google.com/?q=21.88,-102.29" target="_blank" rel="noopener noreferrer">', $html);
    }

    public function test_contacto_con_identificador_privado_lid_se_muestra_sin_numero_y_se_contesta_por_su_conversacion(): void
    {
        Http::fake(['qr.test/*' => Http::response(['success' => true, 'id' => 'BAE5LID1'])]);
        $account = $this->qrAccount();
        $lid = '123456789012345';
        $lead = $this->lead(['contact_phone' => $lid, 'phone_normalized' => null]);
        $conv = WhatsappConversation::create([
            'account_id' => $account->id, 'contact_phone' => $lid, 'contact_jid' => $lid . '@lid', 'status' => 'open',
            'started_at' => now(), 'unread_count' => 1,
        ]);
        $conv->messages()->create([
            'sender_type' => WhatsappMessage::SENDER_CONTACT, 'message_type' => 'location', 'is_template' => false, 'sent_at' => now(),
            'content' => "📍 21.88,-102.29 (Planta)\nhttps://www.google.com/maps?q=21.88,-102.29",
        ]);
        $lead->update(['whatsapp_conversation_id' => $conv->id]);

        $html = $this->page($lead);
        $this->assertStringContainsString('sin número', $html);
        $this->assertStringNotContainsString('tel:' . $lid, $html);
        $this->assertStringNotContainsString('wa.me/' . $lid, $html);
        $this->assertStringContainsString(route('admin.leads-inbox.whatsapp.send', $lead), $html);
        $this->assertStringContainsString('<a href="https://www.google.com/maps?q=21.88,-102.29" target="_blank"', $html);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => 'Hola'])
            ->assertSessionHas('success');

        Http::assertSent(fn (HttpRequest $r) => $r['to'] === $lid . '@lid');
        $this->assertSame('BAE5LID1', $conv->messages()->where('sender_type', 'agent')->value('external_message_id'));
        $this->assertSame(1, WhatsappConversation::count());
    }

    public function test_envia_un_archivo_por_qr_con_pie_y_se_ve_en_el_chat(): void
    {
        $base = sys_get_temp_dir() . '/wa-up-' . uniqid();
        config(['uploads.base_path' => $base]);
        Http::fake(['qr.test/*' => Http::response(['success' => true, 'id' => 'BAE5FILE'])]);
        $account = $this->qrAccount();
        $lead = $this->lead();
        $conv = $this->conversationWithInbound($account, $lead, 1);
        $pdf = \Illuminate\Http\UploadedFile::fake()->createWithContent('Cotizacion COT-0179.pdf', "%PDF-1.4\n%prueba\n");

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => 'Te comparto la cotización', 'file' => $pdf])
            ->assertSessionHas('success', 'Archivo enviado por WhatsApp.');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://qr.test/sessions/sess-1/send-media'
            && $r['filename'] === 'Cotizacion COT-0179.pdf' && $r['mimetype'] === 'application/pdf'
            && $r['caption'] === 'Te comparto la cotización' && base64_decode($r['data']) === "%PDF-1.4\n%prueba\n");

        $msg = $conv->messages()->where('sender_type', 'agent')->firstOrFail();
        $this->assertSame('BAE5FILE', $msg->external_message_id);
        $this->assertSame('document', $msg->message_type);
        $this->assertStringContainsString('/whatsapp-media/', (string) $msg->media_url);
        $sub = \Illuminate\Support\Str::after((string) $msg->media_url, '/whatsapp-media/');
        $this->assertFileExists($base . '/whatsapp-media/' . $sub);

        // Se ve en el chat de la ficha y se puede abrir.
        $this->assertStringContainsString($msg->media_url, $this->page($lead));
        $this->actingAs($this->admin)->get($msg->media_url)->assertOk();

        \Illuminate\Support\Facades\File::deleteDirectory($base);
    }

    public function test_si_falla_el_archivo_no_queda_ni_el_mensaje_ni_la_copia(): void
    {
        $base = sys_get_temp_dir() . '/wa-up-' . uniqid();
        config(['uploads.base_path' => $base]);
        Http::fake(['qr.test/*' => Http::response(['success' => false, 'error' => 'Archivo no soportado'])]);
        $account = $this->qrAccount();
        $lead = $this->lead();
        $conv = $this->conversationWithInbound($account, $lead, 1);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'file' => \Illuminate\Http\UploadedFile::fake()->image('foto.jpg')])
            ->assertSessionHas('error');

        $this->assertStringContainsString('Archivo no soportado', session('error'));
        $this->assertSame(0, $conv->messages()->where('sender_type', 'agent')->count());
        $this->assertSame([], glob($base . '/whatsapp-media/*/*/*/*') ?: []);
        \Illuminate\Support\Facades\File::deleteDirectory($base);
    }

    public function test_sin_texto_ni_archivo_se_pide_el_mensaje(): void
    {
        Http::fake();
        $account = $this->qrAccount();
        $lead = $this->lead();
        $this->conversationWithInbound($account, $lead, 1);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => ''])
            ->assertSessionHasErrors('text');
        Http::assertNothingSent();
    }

    public function test_el_compositor_qr_muestra_el_boton_de_adjuntar(): void
    {
        $account = $this->qrAccount();
        $lead = $this->lead();
        $this->conversationWithInbound($account, $lead, 1);

        $html = $this->page($lead);
        $this->assertStringContainsString('data-wa-attach', $html);
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
    }
    // ── Clip > «Cotización del cliente» ─────────────────────────────────

    private function customer(string $email): Customer
    {
        return Customer::create([
            'first_name' => 'Ana', 'last_name' => 'Torres', 'email' => $email, 'company' => 'Empresa', 'phone' => '4491234567',
            'document_type' => 'ine', 'source' => 'admin', 'status' => 'active',
        ]);
    }

    private function quote(Customer $customer, string $number, array $over = []): Quote
    {
        return Quote::create(array_merge([
            'quote_number' => $number, 'created_by_user_id' => $this->admin->id, 'customer_id' => $customer->id, 'status' => 'sent',
            'guest_name' => 'Ana Torres', 'currency' => 'MXN', 'subtotal' => 1000, 'discount_total' => 0, 'tax_rate' => 16, 'tax_total' => 160, 'total' => 1160,
        ], $over));
    }

    public function test_envia_la_cotizacion_del_cliente_como_pdf_con_el_texto_de_pie(): void
    {
        $base = sys_get_temp_dir() . '/wa-up-' . uniqid();
        config(['uploads.base_path' => $base]);
        Http::fake(['qr.test/*' => Http::response(['success' => true, 'id' => 'BAE5COT'])]);
        $account = $this->qrAccount();
        $customer = $this->customer('ana@empresa.com');
        $quote = $this->quote($customer, 'COT-2026-0001', ['notes' => 'NOTA INTERNA SECRETA']);
        $lead = $this->lead(['customer_id' => $customer->id]);
        $conv = $this->conversationWithInbound($account, $lead, 1);
        $tmpBefore = glob(sys_get_temp_dir() . '/cot-pdf-*') ?: [];

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => 'Te comparto tu cotización', 'quote_id' => $quote->id])
            ->assertRedirect(route('admin.leads-inbox.index', ['lead' => $lead->id]))
            ->assertSessionHas('success', 'Cotización enviada por WhatsApp.');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://qr.test/sessions/sess-1/send-media'
            && $r['filename'] === 'COT-2026-0001.pdf' && $r['mimetype'] === 'application/pdf'
            && $r['caption'] === 'Te comparto tu cotización' && str_starts_with(base64_decode($r['data']), '%PDF'));

        $msg = $conv->messages()->where('sender_type', 'agent')->firstOrFail();
        $this->assertSame('BAE5COT', $msg->external_message_id);
        $this->assertSame('document', $msg->message_type);
        $this->assertStringContainsString('/whatsapp-media/', (string) $msg->media_url);
        $this->assertSame('NOTA INTERNA SECRETA', $quote->fresh()->notes, 'Las notas internas no se tocan en BD.');
        // El PDF temporal se borra al terminar.
        $this->assertSame($tmpBefore, glob(sys_get_temp_dir() . '/cot-pdf-*') ?: []);

        \Illuminate\Support\Facades\File::deleteDirectory($base);
    }

    public function test_una_cotizacion_de_otro_cliente_no_se_envia(): void
    {
        Http::fake();
        $account = $this->qrAccount();
        $mine = $this->customer('mio@empresa.com');
        $other = $this->customer('otro@empresa.com');
        $foreign = $this->quote($other, 'COT-OTRO');
        $lead = $this->lead(['customer_id' => $mine->id]);
        $conv = $this->conversationWithInbound($account, $lead, 1);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'text' => 'Hola', 'quote_id' => $foreign->id])
            ->assertSessionHas('error', 'La cotización seleccionada no pertenece al cliente de este lead.');

        // Lead sin cliente: tampoco.
        $orphan = $this->lead(['contact_phone' => '449 765 4321', 'phone_normalized' => '+524497654321']);
        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $orphan), ['type' => 'text', 'quote_id' => $foreign->id])
            ->assertSessionHas('error');

        Http::assertNothingSent();
        $this->assertSame(0, $conv->messages()->where('sender_type', 'agent')->count());
    }

    public function test_la_cotizacion_solo_se_manda_por_whatsapp_qr(): void
    {
        Http::fake();
        $account = $this->metaAccount();
        $customer = $this->customer('ana@empresa.com');
        $quote = $this->quote($customer, 'COT-2026-0009');
        $lead = $this->lead(['customer_id' => $customer->id]);
        $this->conversationWithInbound($account, $lead, 1);

        $this->actingAs($this->admin)->post(route('admin.leads-inbox.whatsapp.send', $lead), ['type' => 'text', 'quote_id' => $quote->id])
            ->assertSessionHas('error', 'Por ahora los archivos solo se pueden enviar por WhatsApp QR. Por la API oficial manda el archivo por correo o desde el teléfono.');
        Http::assertNothingSent();
    }

    public function test_el_menu_del_clip_lista_las_cotizaciones_del_cliente_primero_las_de_un_negocio(): void
    {
        $account = $this->qrAccount();
        $customer = $this->customer('ana@empresa.com');
        $other = $this->customer('otro@empresa.com');
        $linked = $this->quote($customer, 'COT-2026-0001', ['status' => 'accepted', 'total' => 2500]);
        $recent = $this->quote($customer, 'COT-2026-0002', ['status' => 'draft']);
        $this->quote($other, 'COT-AJENA');
        $pipeline = Pipeline::create(['name' => 'Ventas', 'channel' => Pipeline::CHANNEL_DEALS, 'is_active' => true]);
        $stage = PipelineStage::create(['pipeline_id' => $pipeline->id, 'name' => 'Prospecto', 'slug' => 'prospecto', 'order' => 0]);
        $deal = Deal::create(['pipeline_id' => $pipeline->id, 'pipeline_stage_id' => $stage->id, 'name' => 'Caldera planta norte', 'status' => 'open', 'customer_id' => $customer->id]);
        $deal->quotes()->attach($linked->id);
        $lead = $this->lead(['customer_id' => $customer->id]);
        $this->conversationWithInbound($account, $lead, 1);

        $html = $this->page($lead);

        $this->assertStringContainsString('data-wa-attmenu', $html);
        $this->assertStringContainsString('Archivo de tu equipo', $html);
        $this->assertStringContainsString('Cotización del cliente', $html);
        $this->assertStringContainsString('name="quote_id"', $html);
        $this->assertStringContainsString('data-wa-quote-name="COT-2026-0001.pdf"', $html);
        $this->assertStringContainsString('Negocio ' . $deal->fresh()->folio . ' · Caldera planta norte', $html);
        $this->assertStringContainsString('$2,500.00 MXN', $html);
        $this->assertStringContainsString(Quote::statusLabel('accepted'), $html);
        $this->assertStringNotContainsString('COT-AJENA', $html);
        // La ligada a un negocio va primero aunque la otra sea más reciente.
        $this->assertLessThan(strpos($html, 'data-wa-quote="' . $recent->id . '"'), strpos($html, 'data-wa-quote="' . $linked->id . '"'));
    }

    public function test_sin_cliente_el_menu_explica_que_no_hay_cotizaciones(): void
    {
        $account = $this->qrAccount();
        $lead = $this->lead();
        $this->conversationWithInbound($account, $lead, 1);

        $html = $this->page($lead);
        $this->assertStringContainsString('Este lead no tiene un cliente vinculado', $html);
        $this->assertStringNotContainsString('data-wa-quote=', $html);
    }
}
