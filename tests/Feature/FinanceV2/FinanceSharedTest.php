<?php

namespace Tests\Feature\FinanceV2;

use App\Models\FinanceAttachment;
use App\Models\Receivable;
use App\Services\FinanceService;
use App\Support\Cfdi\CfdiXml;
use App\Support\Cfdi\CfdiXmlException;
use App\Support\PrivateUploadPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\ClientsV2\ClientsV2Helpers;
use Tests\TestCase;

/**
 * Piezas compartidas de Finanzas v2 (CxC y CxP): lector de CFDI, archivos privados con permisos,
 * fila vencida de la hoja y diálogo Eliminar de la capa SAP.
 */
class FinanceSharedTest extends TestCase
{
    use RefreshDatabase;
    use ClientsV2Helpers;

    private string $privDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->privDir = sys_get_temp_dir() . '/fin-priv-' . uniqid();
        config(['uploads.private_path' => $this->privDir]);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->privDir)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->privDir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($this->privDir);
        }
        parent::tearDown();
    }

    public static function cfdiXml(float $total = 1160.00, string $metodo = 'PPD'): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" Version="4.0" Serie="A" Folio="0012"'
            . ' Fecha="2026-12-01T10:30:00" FormaPago="99" SubTotal="1000.00" Moneda="MXN" Total="' . number_format($total, 2, '.', '') . '" TipoDeComprobante="I" MetodoPago="' . $metodo . '" LugarExpedicion="37000" Exportacion="01">'
            . '<cfdi:Emisor Rfc="EQU150101AB1" Nombre="EQUITERM INDUSTRIES" RegimenFiscal="601"/>'
            . '<cfdi:Receptor Rfc="TAT0601019K2" Nombre="TEXTILES ATLIXCO" DomicilioFiscalReceptor="72000" RegimenFiscalReceptor="601" UsoCFDI="I08"/>'
            . '<cfdi:Impuestos TotalImpuestosTrasladados="160.00"/>'
            . '<cfdi:Complemento><tfd:TimbreFiscalDigital Version="1.1" UUID="ab3c1f22-7b44-4d0a-9e1b-500000123456" FechaTimbrado="2026-12-01T10:31:00" RfcProvCertif="SAT970701NN3"/></cfdi:Complemento>'
            . '</cfdi:Comprobante>';
    }

    private function receivable(float $total = 1160): Receivable
    {
        $c = $this->makeCustomer();

        return app(FinanceService::class)->createReceivable([
            'customer_id' => $c->id, 'issue_date' => now()->toDateString(), 'credit_days' => 30,
            'currency' => 'MXN', 'subtotal' => round($total / 1.16, 2), 'tax_total' => round($total - $total / 1.16, 2), 'total' => $total,
        ]);
    }

    // ── CfdiXml ──────────────────────────────────────────────────────────

    public function test_lee_un_cfdi_40_timbrado(): void
    {
        $c = CfdiXml::parse(self::cfdiXml());
        $this->assertSame('4.0', $c['version']);
        $this->assertSame('AB3C1F22-7B44-4D0A-9E1B-500000123456', $c['uuid']);
        $this->assertSame('A-0012', $c['serie_folio']);
        $this->assertSame('2026-12-01', $c['fecha']);
        $this->assertSame('TAT0601019K2', $c['receptor']['rfc']);
        $this->assertSame('I08', $c['uso_cfdi']);
        $this->assertSame('PPD', $c['metodo_pago']);
        $this->assertSame('99', $c['forma_pago']);
        $this->assertEquals(1160.0, $c['total']);
        $this->assertTrue(CfdiXml::totalMatches($c, 1160.00));
        $this->assertNull(CfdiXml::totalWarning($c, 1160.00));
        $this->assertSame('El total del XML ($1,160.00) no coincide con el total de la cuenta por cobrar ($1,000.00): diferencia $160.00.',
            CfdiXml::totalWarning($c, 1000.00, 'la cuenta por cobrar'));
        $this->assertSame('I08', CfdiXml::toFields($c)['cfdi_use']);
    }

    public function test_rechaza_lo_que_no_es_cfdi_y_los_doctype(): void
    {
        foreach (['', '<html></html>', 'no es xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>'] as $bad) {
            try {
                CfdiXml::parse($bad);
                $this->fail('Debía rechazar: ' . $bad);
            } catch (CfdiXmlException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    // ── Archivos privados ────────────────────────────────────────────────

    public function test_sube_ve_y_quita_un_comprobante_privado(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->receivable();
        $file = UploadedFile::fake()->create('Comprobante SPEI.pdf', 120, 'application/pdf');

        $res = $this->actingAs($admin)->post(route('admin.finance-attachments.store'), [
            'attachable_type' => 'receivable', 'attachable_id' => $r->id, 'kind' => 'comprobante', 'file' => $file,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('attachment.type', 'PDF');

        $att = FinanceAttachment::firstOrFail();
        $this->assertStringStartsWith('finance/receivable/' . $r->id . '/', $att->path);
        $this->assertFileExists(PrivateUploadPath::path($att->path));
        $this->assertStringStartsWith($this->privDir, $att->absolutePath());
        $this->assertStringNotContainsString(str_replace('\\', '/', public_path()), str_replace('\\', '/', $att->absolutePath()));

        $this->actingAs($admin)->get(route('admin.finance-attachments.show', $att->id))
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($admin)->deleteJson(route('admin.finance-attachments.destroy', $att->id))->assertOk();
        $this->assertModelMissing($att);
        $this->assertFileDoesNotExist(PrivateUploadPath::path($att->path));
        $this->assertNotNull($res->json('attachment.view_url'));
    }

    public function test_permisos_del_modulo_dueno(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->receivable();
        $this->actingAs($admin)->post(route('admin.finance-attachments.store'), [
            'attachable_type' => 'receivable', 'attachable_id' => $r->id, 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();
        $att = FinanceAttachment::firstOrFail();

        $nobody = $this->userWith([['clients', 'view']], 'SinFinanzas');
        $this->actingAs($nobody)->get(route('admin.finance-attachments.show', $att->id))->assertForbidden();

        $viewer = $this->userWith([['receivables', 'view']], 'LectorCxC');
        $this->actingAs($viewer)->get(route('admin.finance-attachments.show', $att->id))->assertOk();
        $this->actingAs($viewer)->deleteJson(route('admin.finance-attachments.destroy', $att->id))->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.finance-attachments.store'), [
            'attachable_type' => 'receivable', 'attachable_id' => $r->id, 'file' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_valida_tipo_tamano_y_xml_de_cfdi(): void
    {
        $admin = $this->makeAdmin();
        $r = $this->receivable();
        $url = route('admin.finance-attachments.store');
        $base = ['attachable_type' => 'receivable', 'attachable_id' => $r->id];

        $this->actingAs($admin)->post($url, $base + ['file' => UploadedFile::fake()->create('x.exe', 10)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Solo se aceptan PDF, JPG, PNG o XML.');
        $this->actingAs($admin)->post($url, $base + ['file' => UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'El archivo pesa más de 10 MB.');
        $this->actingAs($admin)->post($url, $base + ['kind' => 'cfdi_xml', 'file' => UploadedFile::fake()->createWithContent('malo.xml', '<x/>')], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->actingAs($admin)->post($url, $base + ['kind' => 'cfdi_xml', 'file' => UploadedFile::fake()->createWithContent('A-0012.xml', self::cfdiXml())], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('attachment.type', 'XML');
        $att = FinanceAttachment::where('kind', 'cfdi_xml')->firstOrFail();
        $this->assertEquals(1160.0, $att->meta['cfdi']['total']);
        $this->actingAs($admin)->get(route('admin.finance-attachments.show', $att->id))->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function test_tipos_aceptados_por_modulo_dueno(): void
    {
        // CxC y pagos: igual que siempre. CxP agrega XLSX (diseño aprobado).
        $this->assertSame(FinanceAttachment::EXTENSIONS, FinanceAttachment::extensionsFor('receivable'));
        $this->assertSame(FinanceAttachment::EXTENSIONS, FinanceAttachment::extensionsFor('payment'));
        $this->assertSame(FinanceAttachment::EXTENSIONS, FinanceAttachment::extensionsFor(null));
        $this->assertSame([...FinanceAttachment::EXTENSIONS, 'xlsx'], FinanceAttachment::extensionsFor('payable'));
        $this->assertSame('PDF, JPG, PNG o XML', FinanceAttachment::extensionsLabel('receivable'));
        $this->assertSame('PDF, JPG, PNG, XML o XLSX', FinanceAttachment::extensionsLabel('payable'));
        $this->assertSame(\App\Services\Finance\FinanceAttachmentService::fileRules(), \App\Services\Finance\FinanceAttachmentService::fileRules(true, 'receivable'));

        $admin = $this->makeAdmin();
        $r = $this->receivable();
        $xlsx = fn () => UploadedFile::fake()->create('conciliacion.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->actingAs($admin)->post(route('admin.finance-attachments.store'), ['attachable_type' => 'receivable', 'attachable_id' => $r->id, 'file' => $xlsx()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Solo se aceptan PDF, JPG, PNG o XML.');

        // El servicio también lo exige (no solo la validación del controlador).
        try {
            app(\App\Services\Finance\FinanceAttachmentService::class)->store($xlsx(), 'receivable', $r->id, 'otro');
            $this->fail('CxC no debe aceptar XLSX');
        } catch (\DomainException $e) {
            $this->assertSame('Solo se aceptan PDF, JPG, PNG o XML.', $e->getMessage());
        }
        $this->assertSame(0, FinanceAttachment::count());
    }

    // ── Capa SAP (JS / CSS) ─────────────────────────────────────────────

    public function test_capa_sap_trae_eliminar_archivos_y_fila_vencida(): void
    {
        $js = file_get_contents(public_path('js/admin/sap/sap-finance.js'));
        $this->assertStringContainsString('SAP.deleteDialog = function', $js);
        $this->assertStringContainsString("className: 'sap-dialog--delete'", $js);
        $this->assertStringContainsString("e.key !== 'Enter'", $js);
        $this->assertStringContainsString('SAP.files = { upload: upload, view: view, remove: remove, picker: picker', $js);

        $grid = file_get_contents(public_path('js/admin/sap/sap-grid.js'));
        $this->assertStringContainsString('self.cfg.rowClass ?', $grid);

        $css = file_get_contents(public_path('css/admin/sap/sap.css'));
        $this->assertStringContainsString('tr.sap-row-late > .sap-grid__td', $css);
        $this->assertStringContainsString('background: #fde2e2', $css);
        $this->assertStringContainsString('.sap-dialog--delete .sap-dialog__foot { flex-wrap: nowrap; }', $css);

        $page = file_get_contents(resource_path('views/components/sap/page.blade.php'));
        $this->assertStringContainsString('js/admin/sap/sap-finance.js', $page);
    }
}
