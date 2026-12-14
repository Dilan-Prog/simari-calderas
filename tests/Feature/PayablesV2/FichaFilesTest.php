<?php

namespace Tests\Feature\PayablesV2;

use App\Models\FinanceAttachment;
use App\Models\FinanceCfdi;
use App\Models\Payment;
use App\Support\PrivateUploadPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\FinanceV2\FinanceSharedTest;
use Tests\TestCase;

/**
 * Cuentas por pagar v2 · piezas compartidas de Finanzas en la ficha: «Factura del proveedor» (XML / PDF →
 * FinanceAttachment cfdi_xml / cfdi_pdf + FinanceCfdi), «Archivos» (FinanceAttachment otro) y el comprobante de
 * «Registrar pago» (FinanceAttachment comprobante ligado al pago).
 */
class FichaFilesTest extends TestCase
{
    use RefreshDatabase, PayablesV2FichaHelpers;

    private string $privDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->enablePayablesV2();
        $this->privDir = sys_get_temp_dir() . '/cxp-priv-' . uniqid();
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

    private function xml(float $total, string $name = 'factura.xml'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, FinanceSharedTest::cfdiXml($total));
    }

    private function pyfConfig(string $html): array
    {
        $this->assertMatchesRegularExpression('/window\.PYF_CONFIG = (\{.*?\});<\/script>/s', $html);
        preg_match('/window\.PYF_CONFIG = (\{.*?\});<\/script>/s', $html, $m);

        return json_decode($m[1], true);
    }

    public function test_xml_fills_the_cfdi_record_and_validates_the_total(): void
    {
        $admin = $this->admin();
        $doc = $this->payable($this->supplier()); // total 1,160.00

        $r = $this->actingAs($admin)->post(route('admin.payables-v2.cfdi.store', $doc), ['file' => $this->xml(1160.00)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('attachment.kind', 'cfdi_xml')
            ->assertJsonPath('attachment.type', 'XML')
            ->assertJsonPath('attachment.match', true)
            ->assertJsonPath('cfdi.pv_uuid', 'AB3C1F22-7B44-4D0A-9E1B-500000123456')
            ->assertJsonPath('cfdi.pv_series_folio', 'A-0012')
            ->assertJsonPath('cfdi.pv_issue_date', '2026-12-01')
            ->assertJsonPath('cfdi.pv_issuer_rfc', 'EQU150101AB1')
            ->assertJsonPath('cfdi.pv_total', '1160.00')
            ->assertJsonPath('warn', null)
            ->assertJsonPath('tone', 'ok');
        $this->assertSame('XML adjunto: factura.xml · total validado contra la cuenta por pagar', $r->json('message'));

        $att = FinanceAttachment::for('payable', $doc->id)->firstOrFail();
        $this->assertSame('cfdi_xml', $att->kind);
        $this->assertStringStartsWith('finance/payable/' . $doc->id . '/', $att->path);
        $this->assertFileExists(PrivateUploadPath::path($att->path));

        $cfdi = FinanceCfdi::for('payable', $doc->id);
        $this->assertSame($att->id, $cfdi->xml_attachment_id);
        $this->assertSame('AB3C1F22-7B44-4D0A-9E1B-500000123456', $cfdi->uuid);
        $this->assertSame(['A', '0012'], [$cfdi->series, $cfdi->folio]);
        $this->assertSame('2026-12-01', $cfdi->issue_date->toDateString());
        $this->assertSame('EQU150101AB1', $cfdi->issuer_rfc);
        $this->assertSame('PPD', $cfdi->payment_method);
        $this->assertSame(1160.0, (float) $cfdi->total);

        // La ficha muestra los campos llenos, la fila XML y la cuenta de la pestaña.
        $html = $this->get(route('admin.payables-v2.show', $doc))->assertOk()->getContent();
        $this->assertStringContainsString('value="AB3C1F22-7B44-4D0A-9E1B-500000123456"', $html);
        $this->assertStringContainsString('value="01/12/2026"', $html);
        $c = $this->pyfConfig($html);
        $this->assertCount(1, $c['cfRows']);
        $this->assertSame('factura.xml', $c['cfRows'][0]['name']);
        $this->assertTrue($c['canFiles']);
        $this->assertSame(route('admin.payables-v2.cfdi.store', $doc), $c['cfdiUrl']);
        $this->assertMatchesRegularExpression('/id="sap-tab-factura"[^>]*>\s*<span class="sap-tab__label">Factura del proveedor<\/span>\s*<span class="sap-tab__badge" data-sap-tab-badge\s+data-type="count"\s*>1</', $html);
    }

    public function test_xml_with_another_total_warns_and_replaces_the_previous_xml(): void
    {
        $admin = $this->admin();
        $doc = $this->payable($this->supplier());
        $this->actingAs($admin)->post(route('admin.payables-v2.cfdi.store', $doc), ['file' => $this->xml(1160.00, 'primera.xml')], ['Accept' => 'application/json'])->assertOk();
        $first = FinanceAttachment::firstOrFail();

        $r = $this->post(route('admin.payables-v2.cfdi.store', $doc), ['file' => $this->xml(1000.00, 'segunda.xml')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('tone', 'warn')->assertJsonPath('attachment.match', false);
        $this->assertSame('XML adjunto: segunda.xml · el total del XML ($1,000.00) no coincide con la cuenta por pagar ($1,160.00)', $r->json('message'));
        $this->assertSame('El total del XML ($1,000.00) no coincide con el total de la cuenta por pagar ($1,160.00): diferencia $160.00. '
            . 'El total capturado del CFDI ($1,000.00) no coincide con el de la cuenta por pagar ($1,160.00).', $r->json('warn'));

        // Un XML nuevo reemplaza al anterior (diseño).
        $this->assertNull(FinanceAttachment::find($first->id));
        $this->assertFileDoesNotExist(PrivateUploadPath::path($first->path));
        $this->assertCount(1, $r->json('rows'));
        $this->assertSame(1, FinanceCfdi::count());

        $html = $this->get(route('admin.payables-v2.show', $doc))->getContent();
        $this->assertStringContainsString('El total del XML ($1,000.00) no coincide con el total de la cuenta por pagar ($1,160.00): diferencia $160.00.', $html);
    }

    public function test_pdf_links_pdf_attachment_and_other_types_are_rejected(): void
    {
        $admin = $this->admin();
        $doc = $this->payable($this->supplier());
        $this->actingAs($admin)->post(route('admin.payables-v2.cfdi.store', $doc), ['file' => UploadedFile::fake()->create('factura.pdf', 30, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('attachment.kind', 'cfdi_pdf')->assertJsonPath('message', 'PDF de la factura adjunto: factura.pdf');
        $att = FinanceAttachment::firstOrFail();
        $this->assertSame($att->id, FinanceCfdi::for('payable', $doc->id)->pdf_attachment_id);
        $this->assertNull(FinanceCfdi::for('payable', $doc->id)->uuid);

        $this->post(route('admin.payables-v2.cfdi.store', $doc), ['file' => UploadedFile::fake()->create('foto.png', 10, 'image/png')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', '«foto.png»: tipo no permitido. Usa XML, PDF.');
        $this->post(route('admin.payables-v2.cfdi.store', $doc), ['file' => UploadedFile::fake()->createWithContent('mal.xml', '<x>no es cfdi</x>')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertSame(1, FinanceAttachment::count());

        // Quitar el PDF (ruta compartida) deja el CFDI sin PDF, con sus datos.
        $this->deleteJson(route('admin.finance-attachments.destroy', $att->id))->assertOk();
        $this->assertNull(FinanceCfdi::for('payable', $doc->id)->pdf_attachment_id);
    }

    public function test_cfdi_upload_needs_payables_edit_and_view_only_users_see_a_read_only_table(): void
    {
        $doc = $this->payable($this->supplier());
        $this->actingAs($this->admin())->post(route('admin.payables-v2.cfdi.store', $doc), ['file' => $this->xml(1160.00)], ['Accept' => 'application/json'])->assertOk();

        $viewer = $this->userWithPerms([['payables', 'view'], ['payables-v2', 'view']]);
        $this->actingAs($viewer)->post(route('admin.payables-v2.cfdi.store', $doc), ['file' => $this->xml(1160.00)], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.finance-attachments.store'), [
            'attachable_type' => 'payable', 'attachable_id' => $doc->id, 'kind' => 'otro', 'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertForbidden();

        $html = $this->actingAs($viewer)->get(route('admin.payables-v2.show', $doc))->assertOk()->getContent();
        $c = $this->pyfConfig($html);
        $this->assertFalse($c['canFiles']);
        $this->assertCount(1, $c['cfRows']);
        $this->assertStringNotContainsString('+ Adjuntar XML / PDF', $html);
        $this->assertStringNotContainsString('data-pyf-ftool="add"', $html);
        $this->assertStringNotContainsString('data-pyf-ftool="remove"', $html);
        $this->assertStringContainsString('data-pyf-ftool="view"', $html);
        // Puede ver el archivo (permiso payables·view).
        $this->actingAs($viewer)->get(route('admin.finance-attachments.show', $c['cfRows'][0]['id']))->assertOk();
    }

    public function test_archivos_upload_list_and_delete(): void
    {
        $admin = $this->admin();
        $doc = $this->payable($this->supplier());

        $html = $this->actingAs($admin)->get(route('admin.payables-v2.show', $doc))->getContent();
        $this->assertStringContainsString('+ Subir documento', $html);
        $this->assertStringContainsString('PDF, XML, JPG, PNG o XLSX · máx. 10 MB por archivo', $html);
        $this->assertSame([], $this->pyfConfig($html)['docRows']);

        $r = $this->post(route('admin.finance-attachments.store'), [
            'attachable_type' => 'payable', 'attachable_id' => $doc->id, 'kind' => 'otro',
            'file' => UploadedFile::fake()->create('Remisión 778.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('attachment.name', 'Remisión 778.pdf');
        $id = $r->json('attachment.id');

        // XLSX: CxP lo acepta (FinanceAttachment::EXTRA_EXTENSIONS); otros tipos siguen fuera.
        $this->post(route('admin.finance-attachments.store'), [
            'attachable_type' => 'payable', 'attachable_id' => $doc->id, 'kind' => 'otro',
            'file' => $this->realXlsx('Conciliación nov.xlsx'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('attachment.type', 'XLSX');
        $this->post(route('admin.finance-attachments.store'), [
            'attachable_type' => 'payable', 'attachable_id' => $doc->id, 'kind' => 'otro',
            'file' => UploadedFile::fake()->create('notas.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('errors.file.0', 'Solo se aceptan PDF, JPG, PNG, XML o XLSX.');
        // Más de 10 MB.
        $this->post(route('admin.finance-attachments.store'), [
            'attachable_type' => 'payable', 'attachable_id' => $doc->id, 'kind' => 'otro',
            'file' => UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('errors.file.0', 'El archivo pesa más de 10 MB.');

        $html = $this->get(route('admin.payables-v2.show', $doc))->getContent();
        $rows = $this->pyfConfig($html)['docRows'];
        $this->assertCount(2, $rows);
        $this->assertEqualsCanonicalizing(['PDF', 'XLSX'], array_column($rows, 'type'));
        $xlsx = collect($rows)->firstWhere('type', 'XLSX');
        $this->get($xlsx['download_url'])->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->deleteJson($xlsx['delete_url'])->assertOk();
        $rows = array_values(array_filter($rows, fn ($r) => $r['type'] === 'PDF'));
        $this->assertSame('Remisión 778.pdf', $rows[0]['name']);
        $this->assertSame('PDF', $rows[0]['type']);
        $this->assertSame('Ricardo Vega', $rows[0]['by']);
        $this->assertSame([], $this->pyfConfig($html)['cfRows']);
        $this->assertMatchesRegularExpression('/id="sap-tab-archivos"[^>]*>\s*<span class="sap-tab__label">Archivos<\/span>\s*<span class="sap-tab__badge" data-sap-tab-badge\s+data-type="count"\s*>2</', $html);

        $this->get($rows[0]['download_url'])->assertOk()->assertHeader('Content-Disposition');
        $this->deleteJson($rows[0]['delete_url'])->assertOk();
        $this->assertNull(FinanceAttachment::find($id));
        $this->assertSame([], $this->pyfConfig($this->get(route('admin.payables-v2.show', $doc))->getContent())['docRows']);
    }

    public function test_comprobante_of_registrar_pago_is_attached_to_the_payment(): void
    {
        $admin = $this->admin();
        $doc = $this->payable($this->supplier());
        $m = $this->method();

        $r = $this->actingAs($admin)->post(route('admin.payables-v2.payments.store', $doc), [
            'payment_date' => now()->toDateString(), 'amount' => '500', 'payment_method_id' => $m->id, 'account' => 'BBVA ·· 4821',
            'proof' => UploadedFile::fake()->create('SPEI 500.pdf', 40, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $pay = Payment::findOrFail($r->json('payment.id'));

        $att = FinanceAttachment::for('payable', $doc->id)->firstOrFail();
        $this->assertSame('comprobante', $att->kind);
        $this->assertSame($pay->id, $att->payment_id);
        $this->assertSame('SPEI 500.pdf', $att->original_name);
        $this->assertFileExists(PrivateUploadPath::path($att->path));
        // El módulo de Pagos sigue teniendo su comprobante (payments.proof_path).
        $this->assertNotNull($pay->proof_path);

        $rows = $this->pyfConfig($this->get(route('admin.payables-v2.show', $doc))->getContent())['docRows'];
        $this->assertCount(1, $rows);
        $this->assertSame($pay->number, $rows[0]['payment']);

        // Sin comprobante: no se crea archivo.
        $this->post(route('admin.payables-v2.payments.store', $doc), [
            'payment_date' => now()->toDateString(), 'amount' => '10', 'payment_method_id' => $m->id, 'account' => 'BBVA ·· 4821',
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(1, FinanceAttachment::count());
    }

    public function test_ficha_js_uses_the_shared_file_pieces(): void
    {
        $js = file_get_contents(public_path('js/admin/sap/payables-ficha.js'));
        foreach (['SAP.files.upload(', 'SAP.files.view(', 'SAP.files.remove(', "classList.add('sap-soon')", 'SAP.payablesPayment.open('] as $needle) {
            $this->assertStringContainsString($needle, $js, $needle);
        }
        // El comprobante del diálogo Registrar pago (compartido con la Vista general) usa la zona compartida.
        $this->assertStringContainsString('SAP.files.picker(', file_get_contents(public_path('js/admin/sap/payables-payment.js')));
        $this->assertStringNotContainsString('cfdi_uuid', $js);
        $this->assertStringNotContainsString('cfdi_rfc_emisor', $js);
    }

    /** Un XLSX de verdad (PhpSpreadsheet): así la validación detecta el tipo por su contenido, como en producción. */
    private function realXlsx(string $name): UploadedFile
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getActiveSheet()->fromArray([['Folio', 'Saldo'], ['CXP-2026-0004', 58290]]);
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
