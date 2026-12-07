<?php

namespace Tests\Feature\Mail;

use App\Models\Mail\EmailAttachment;
use App\Support\UploadPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Gestión de correos: adjuntos solo con sesión y permiso, sin URL pública y sin salir de su carpeta. */
class UiAttachmentTest extends TestCase
{
    use RefreshDatabase;
    use MailUiFixtures;

    private string $rel;

    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMailbox();
        $this->rel = EmailAttachment::DIR . '/test-ui/' . uniqid() . '/cotizacion.pdf';
        $this->putFile($this->rel, '%PDF-1.4 prueba');
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $f) {
            @unlink($f);
            @rmdir(dirname($f));
        }
        @rmdir(UploadPath::base() . '/' . EmailAttachment::DIR . '/test-ui');
        parent::tearDown();
    }

    private function putFile(string $rel, string $contents): void
    {
        $full = UploadPath::base() . '/' . $rel;
        @mkdir(dirname($full), 0775, true);
        file_put_contents($full, $contents);
        $this->cleanup[] = $full;
    }

    private function attachment(array $attrs = []): EmailAttachment
    {
        $t = $this->thread('Con adjunto', [['has_attachments' => true, 'is_read' => true]]);

        return $t->messages()->first()->attachments()->create(array_merge([
            'filename' => 'Cotización 15.pdf', 'mime' => 'application/pdf', 'size' => 16, 'path' => $this->rel,
        ], $attrs));
    }

    public function test_descarga_y_vista_previa_con_sesion(): void
    {
        $a = $this->attachment();

        $r = $this->actingAs($this->admin)->get(route('admin.emails.attachments.show', $a))->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $r->headers->get('Content-Disposition'));

        $d = $this->actingAs($this->admin)->get(route('admin.emails.attachments.show', ['attachment' => $a->id, 'download' => 1]))->assertOk();
        $this->assertStringStartsWith('attachment', (string) $d->headers->get('Content-Disposition'));
        $this->assertStringContainsString('filename*=utf-8', strtolower((string) $d->headers->get('Content-Disposition')));
    }

    public function test_html_y_svg_nunca_se_muestran_en_linea(): void
    {
        $rel = EmailAttachment::DIR . '/test-ui/' . uniqid() . '/x.svg';
        $this->putFile($rel, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $a = $this->attachment(['filename' => 'x.svg', 'mime' => 'image/svg+xml', 'path' => $rel]);

        $r = $this->actingAs($this->admin)->get(route('admin.emails.attachments.show', $a))->assertOk();
        $this->assertSame('application/octet-stream', $r->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment', (string) $r->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
    }

    public function test_requiere_sesion_y_permiso(): void
    {
        $a = $this->attachment();

        $this->get(route('admin.emails.attachments.show', $a))->assertRedirect();
        $this->actingAs($this->userWithEmails([]))->getJson(route('admin.emails.attachments.show', $a))->assertForbidden();
        $this->actingAs($this->userWithEmails(['view']))->get(route('admin.emails.attachments.show', $a))->assertOk();
    }

    public function test_bloquea_rutas_fuera_de_la_carpeta_de_adjuntos(): void
    {
        foreach (['../.env', EmailAttachment::DIR . '/../../.env', '/etc/passwd', 'otra-carpeta/cotizacion.pdf', EmailAttachment::DIR . '/test-ui/../../../.env'] as $path) {
            $a = $this->attachment(['path' => $path]);
            $this->actingAs($this->admin)->get(route('admin.emails.attachments.show', $a))->assertNotFound();
        }
    }

    public function test_archivo_inexistente_da_404(): void
    {
        $a = $this->attachment(['path' => EmailAttachment::DIR . '/no/existe.pdf']);

        $this->actingAs($this->admin)->get(route('admin.emails.attachments.show', $a))->assertNotFound();
    }

    public function test_imagen_incrustada_cid_apunta_al_adjunto_autenticado(): void
    {
        $rel = EmailAttachment::DIR . '/test-ui/' . uniqid() . '/logo.png';
        $this->putFile($rel, 'png');
        $t = $this->thread('Con logo', [['html_body' => '<p>Hola</p><img src="cid:logo123@acme">', 'is_read' => true]]);
        $m = $t->messages()->first();
        $a = $m->attachments()->create(['filename' => 'logo.png', 'mime' => 'image/png', 'size' => 3, 'content_id' => '<logo123@acme>', 'is_inline' => true, 'path' => $rel]);

        $body = $this->actingAs($this->admin)->get(route('admin.emails.messages.body', $m))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin.emails.attachments.show', ['attachment' => $a->id, 'inline' => 1]), html_entity_decode($body));
    }
}
