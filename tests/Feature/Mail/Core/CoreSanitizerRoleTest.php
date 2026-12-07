<?php

namespace Tests\Feature\Mail\Core;

use App\Services\Mail\FolderRoleDetector;
use App\Services\Mail\HtmlSanitizer;
use App\Services\Mail\ImapConnector;
use Tests\TestCase;

class CoreSanitizerRoleTest extends TestCase
{
    public function test_sanitizer_quita_scripts_formularios_y_bloquea_imagenes_remotas(): void
    {
        $html = '<html><head><style>p{color:red}</style><script>alert(1)</script></head><body>'
            . '<table style="width:100%;background-color:#eee"><tr><td style="color:#333;font-weight:bold" onclick="x()">Hola</td></tr></table>'
            . '<img src="cid:logo123@proveedora.mx" alt="Logo"><img src="cid:otro@x" alt="sin mapa">'
            . '<img src="https://tracker.example.com/open.gif" width="1">'
            . '<a href="https://proveedora.mx">Sitio</a><a href="javascript:alert(1)">mal</a>'
            . '<form action="https://evil"><input name="p"></form><iframe src="https://evil"></iframe>'
            . '<div style="background:url(https://t.example.com/bg.png)">x</div></body></html>';

        $out = (new HtmlSanitizer())->clean($html, false, ['<logo123@proveedora.mx>' => '/admin/correos/adjuntos/5']);

        $this->assertStringNotContainsString('<script', $out);
        $this->assertStringNotContainsString('alert', $out);
        $this->assertStringNotContainsString('<form', $out);
        $this->assertStringNotContainsString('<input', $out);
        $this->assertStringNotContainsString('<iframe', $out);
        $this->assertStringNotContainsString('onclick', $out);
        $this->assertStringContainsString('<table', $out);
        $this->assertStringContainsString('font-weight:bold', $out);
        $this->assertStringContainsString('src="/admin/correos/adjuntos/5"', $out);
        $this->assertStringNotContainsString('sin mapa', $out);
        $this->assertStringContainsString('data-src="https://tracker.example.com/open.gif"', $out);
        $this->assertStringContainsString(HtmlSanitizer::BLOCKED_CLASS, $out);
        $this->assertStringNotContainsString('t.example.com/bg.png', $out);
        $this->assertMatchesRegularExpression('#<a href="https://proveedora.mx" target="_blank" rel="noopener noreferrer">#', $out);
        $this->assertTrue(HtmlSanitizer::hasRemoteImages($html));

        $allowed = (new HtmlSanitizer())->clean($html, true);
        $this->assertStringContainsString('src="https://tracker.example.com/open.gif"', $allowed);
        $this->assertSame('', (new HtmlSanitizer())->clean(''));
    }

    public function test_sanitizer_conserva_acentos(): void
    {
        $this->assertStringContainsString('Información año', (new HtmlSanitizer())->clean('<p>Información año</p>'));
    }

    public function test_detector_de_roles(): void
    {
        $d = new FolderRoleDetector();
        $this->assertSame('inbox', $d->detect('INBOX', []));
        $this->assertSame('inbox', $d->detect('inbox', []));
        $this->assertSame('sent', $d->detect('INBOX.Sent', []));
        $this->assertSame('sent', $d->detect('Elementos enviados', []));
        $this->assertSame('sent', $d->detect('Sent Items', []));
        $this->assertSame('sent', $d->detect('Carpeta rara', ['\\HasNoChildren', '\\Sent']));
        $this->assertSame('drafts', $d->detect('INBOX.Drafts', []));
        $this->assertSame('drafts', $d->detect('Borradores', []));
        $this->assertSame('trash', $d->detect('INBOX.Trash', []));
        $this->assertSame('trash', $d->detect('Elementos eliminados', []));
        $this->assertSame('trash', $d->detect('Papelera', []));
        $this->assertSame('spam', $d->detect('INBOX.Junk', []));
        $this->assertSame('spam', $d->detect('Correo no deseado', []));
        $this->assertSame('spam', $d->detect('x', ['\\Junk']));
        $this->assertSame('archive', $d->detect('Archivo', []));
        $this->assertSame('archive', $d->detect('INBOX.Archive', []));
        $this->assertSame('custom', $d->detect('INBOX.Clientes', []));
        $this->assertSame('custom', $d->detect('Clientes.Archivo', []));
        $this->assertSame('Clientes', FolderRoleDetector::displayName('INBOX.Clientes', '.'));
    }

    public function test_mensajes_de_error_en_espanol(): void
    {
        $this->assertSame('Usuario o contraseña incorrectos.', ImapConnector::friendlyError(new \Webklex\PHPIMAP\Exceptions\AuthFailedException('')));
        $this->assertStringContainsString('rechazó la conexión', ImapConnector::friendlyError(new \RuntimeException('connection failed', 0, new \RuntimeException('Connection refused'))));
        $this->assertStringContainsString('tiempo de espera', ImapConnector::friendlyError(new \RuntimeException('Connection timed out')));
        $this->assertSame('starttls', ImapConnector::imapEncryption('tls', 143));
        $this->assertSame('ssl', ImapConnector::imapEncryption('ssl', 993));
        $this->assertFalse(ImapConnector::imapEncryption('none', 143));
    }

    public function test_prueba_de_conexion_con_servidor_inexistente_devuelve_error_legible(): void
    {
        $r = app(ImapConnector::class)->test([
            'imap_host' => '127.0.0.1', 'imap_port' => 1, 'imap_encryption' => 'none',
            'smtp_host' => '127.0.0.1', 'smtp_port' => 1, 'smtp_encryption' => 'none',
            'username' => 'x@y.test', 'password' => 'z',
        ]);
        $this->assertFalse($r['ok']);
        $this->assertFalse($r['smtp_ok']);
        $this->assertStringStartsWith('IMAP: ', $r['message']);
        $this->assertStringStartsWith('SMTP: ', $r['smtp_message']);
    }
}
