<?php

namespace App\Http\Controllers\Backend\PayablesV2;

use App\Http\Controllers\Controller;
use App\Models\FinanceAttachment;
use App\Models\FinanceCfdi;
use App\Models\Payable;
use App\Services\Finance\FinanceAttachmentService;
use App\Support\Cfdi\CfdiXml;
use App\Support\PayablesV2\FichaData;
use App\Support\PayablesV2\FichaValidator;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cuentas por pagar v2 · «+ Adjuntar XML / PDF» de la pestaña «Factura del proveedor» (diálogo 'cf' del diseño).
 * Guarda el archivo con la pieza compartida (FinanceAttachmentService::store, kind cfdi_xml / cfdi_pdf) y lo liga al
 * CFDI del proveedor (FinanceCfdi::for('payable', id)): el XML llena uuid, serie y folio, fecha, RFC emisor, total
 * (y el resto de lo que trae el CFDI) desde CfdiXml::toFields y queda en xml_attachment_id; el PDF en
 * pdf_attachment_id. Como en el diseño, un XML nuevo reemplaza al anterior y un PDF nuevo al anterior.
 * Responde como el endpoint compartido (attachment = fila de FinanceAttachmentService::rows) más los campos del CFDI,
 * las filas de la tabla y el aviso de total, para que SAP.files.upload lo use tal cual.
 * Ver, descargar y quitar usan las rutas compartidas admin.finance-attachments.*.
 */
class CfdiController extends Controller
{
    public function __construct(private FinanceAttachmentService $files)
    {
    }

    public function store(Request $request, Payable $payable): JsonResponse
    {
        abort_unless(FinanceAttachmentService::can($request->user(), 'payable', 'edit'), 403);
        if ($payable->status === 'cancelada') {
            return $this->fail($payable->number . ' está cancelada: no admite cambios.');
        }
        $request->validate(['file' => FinanceAttachmentService::fileRules()], FinanceAttachmentService::fileMessages());
        $file = $request->file('file');
        $name = $file->getClientOriginalName();
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! in_array($ext, ['xml', 'pdf'], true)) {
            return $this->fail('«' . $name . '»: tipo no permitido. Usa XML, PDF.');
        }
        $kind = $ext === 'xml' ? 'cfdi_xml' : 'cfdi_pdf';

        try {
            $att = DB::transaction(function () use ($file, $payable, $kind, $request) {
                $att = $this->files->store($file, 'payable', (int) $payable->id, $kind, null, $request->user()?->id);
                $cfdi = FinanceCfdi::forOrNew('payable', (int) $payable->id);
                if ($kind === 'cfdi_xml') {
                    $cfdi->fill(self::fieldsFromXml((array) ($att->meta['cfdi'] ?? [])));
                    $cfdi->xml_attachment_id = $att->id;
                } else {
                    $cfdi->pdf_attachment_id = $att->id;
                }
                $cfdi->save();

                return $att;
            });
        } catch (DomainException $e) {
            return $this->fail($e->getMessage());
        }

        // Un XML / PDF nuevo reemplaza al anterior del mismo tipo (diseño: cf.filter(ty !== …).concat([doc])).
        FinanceAttachment::for('payable', (int) $payable->id)->where('kind', $kind)->whereKeyNot($att->id)->get()
            ->each(fn (FinanceAttachment $old) => $this->files->delete($old));

        $payable->refresh();
        $files = FichaData::files($payable);
        $state = FichaData::cfdiState($payable, $files['cf']);
        $row = collect($files['cf'])->firstWhere('id', $att->id);
        $total = (float) $payable->total;
        if ($kind === 'cfdi_xml') {
            $xmlTotal = (float) ($att->meta['cfdi']['total'] ?? 0);
            $ok = CfdiXml::totalMatches(['total' => $xmlTotal], $total);
            $message = 'XML adjunto: ' . $att->original_name . ($ok
                ? ' · total validado contra la cuenta por pagar'
                : ' · el total del XML (' . FichaValidator::money($xmlTotal) . ') no coincide con la cuenta por pagar (' . FichaValidator::money($total) . ')');
            $tone = $ok ? 'ok' : 'warn';
        } else {
            $message = 'PDF de la factura adjunto: ' . $att->original_name;
            $tone = 'ok';
        }

        return response()->json([
            'ok' => true,
            'attachment' => $row,
            'rows' => $files['cf'],
            'cfdi' => $state['values'],
            'warn' => $state['warn'],
            'message' => $message,
            'tone' => $tone,
        ]);
    }

    /** CfdiXml::toFields → columnas de FinanceCfdi (solo lo que trae el XML; serie y folio por separado). */
    public static function fieldsFromXml(array $cfdi): array
    {
        $f = CfdiXml::toFields($cfdi);
        $cut = fn ($v, int $n) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $n);

        return array_filter([
            'uuid' => $cut(strtoupper((string) $f['uuid']), 36),
            'series' => $cut($f['series'], 25),
            'folio' => $cut($f['folio'], 40),
            'issue_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f['issue_date']) ? $f['issue_date'] : null,
            'issuer_rfc' => $cut(mb_strtoupper((string) $f['issuer_rfc']), 13),
            'issuer_name' => $cut($f['issuer_name'], 250),
            'receiver_rfc' => $cut(mb_strtoupper((string) $f['receiver_rfc']), 13),
            'receiver_name' => $cut($f['receiver_name'], 250),
            'cfdi_use' => $cut($f['cfdi_use'], 5),
            'payment_method' => $cut($f['payment_method'], 3),
            'payment_form' => $cut($f['payment_form'], 3),
            'currency' => $cut($f['currency'], 3),
            'total' => (float) $f['total'] > 0 ? round((float) $f['total'], 2) : null,
        ], fn ($v) => $v !== null);
    }

    private function fail(string $msg): JsonResponse
    {
        return response()->json(['message' => $msg, 'errors' => ['file' => [$msg]]], 422);
    }
}
