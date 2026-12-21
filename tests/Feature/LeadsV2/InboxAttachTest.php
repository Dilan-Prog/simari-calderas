<?php

namespace Tests\Feature\LeadsV2;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Support\SapLeadsUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Inbox v2: adjuntar imágenes y cotizaciones en el WhatsApp QR. El microservicio siempre va con Http::fake. */
class InboxAttachTest extends TestCase
{
    use RefreshDatabase;
    use LeadsV2Helpers;

    private User $admin;
    private Lead $lead;
    private Quote $quote;

    protected function setUp(): void
    {
        parent::setUp();
        if (! class_exists(\App\Services\QuotePdfService::class)) {
            $this->markTestSkipped('Esta rama todavía no trae QuotePdfService.');
        }
        $this->withoutVite();
        $this->resetSettingCache();
        $this->enableLeadsV2(SapLeadsUi::SCREEN_ENTRY, SapLeadsUi::SCREEN_MAIL);
        config([
            'services.whatsapp_qr.url' => 'http://qr.test', 'services.whatsapp_qr.secret' => 's',
            'uploads.base_path' => sys_get_temp_dir() . '/inbox-attach-' . uniqid(),
        ]);
        Http::fake(['qr.test/*' => Http::response(['success' => true, 'id' => 'BAE5MEDIA'])]);

        $this->admin = $this->makeAdmin();
        WhatsappAccount::create([
            'name' => 'Ventas QR', 'phone_number' => '+52 449 111 2222', 'provider' => 'baileys',
            'connection_type' => WhatsappAccount::CONNECTION_QR, 'session_id' => 'sess-1', 'session_status' => 'connected', 'is_active' => true,
        ]);
        $customer = $this->customer('ana@example.com');
        $this->quote = $this->makeQuote($customer, 'COT-2026-0201');
        $this->lead = $this->makeLead(['source' => 'whatsapp', 'customer_id' => $customer->id]);
    }

    private function customer(string $email): Customer
    {
        return Customer::create(['first_name' => 'Ana', 'last_name' => 'Torres', 'email' => $email, 'phone' => '4491234567', 'full_name' => 'Ana Torres', 'company' => 'Torres SA', 'source' => 'admin', 'status' => 'active', 'document_type' => '', 'document_number' => '']);
    }

    private function makeQuote(Customer $customer, string $number): Quote
    {
        return Quote::create([
            'quote_number' => $number, 'created_by_user_id' => $this->admin->id, 'customer_id' => $customer->id, 'status' => 'sent',
            'guest_name' => 'Ana Torres', 'currency' => 'MXN', 'subtotal' => 1000, 'discount_total' => 0, 'tax_rate' => 16, 'tax_total' => 160, 'total' => 1160,
        ]);
    }

    private function send(array $data)
    {
        return $this->actingAs($this->admin)->post(
            route('admin.leads-v2.inbox.whatsapp', ['box' => 'entrada', 'lead' => $this->lead->id]), ['type' => 'text'] + $data, ['Accept' => 'application/json']
        );
    }

    private function assertMediaSent(string $mime, string $name): void
    {
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/send-media')
            && $r['mimetype'] === $mime && $r['filename'] === $name && $r['data'] !== '');
    }

    public function test_menu_del_clip_trae_las_cotizaciones_del_cliente(): void
    {
        $this->actingAs($this->admin)->getJson(route('admin.leads-v2.inbox.data', ['box' => 'entrada', 'lead' => $this->lead->id]))
            ->assertOk()
            ->assertJsonPath('selected.wa.isQr', true)
            ->assertJsonPath('selected.wa.quotes.0.id', $this->quote->id)
            ->assertJsonPath('selected.wa.quotes.0.file', 'COT-2026-0201.pdf');
    }

    public function test_envia_una_imagen_sin_texto(): void
    {
        $this->send(['file' => UploadedFile::fake()->image('ficha-pago.png', 40, 40)])->assertOk()->assertJsonPath('ok', true);
        $this->assertMediaSent('image/png', 'ficha-pago.png');
    }

    public function test_envia_el_pdf_de_la_cotizacion_y_rechaza_la_de_otro_cliente(): void
    {
        $ajena = $this->makeQuote($this->customer('otro@example.com'), 'COT-2026-0999');
        $this->send(['quote_id' => $ajena->id])->assertStatus(422);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/send-media'));

        $this->send(['quote_id' => $this->quote->id, 'text' => 'Le anexo la cotización'])->assertOk()->assertJsonPath('ok', true);
        $this->assertMediaSent('application/pdf', 'COT-2026-0201.pdf');
    }
}
