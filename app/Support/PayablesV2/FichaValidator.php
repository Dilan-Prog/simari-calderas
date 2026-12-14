<?php

namespace App\Support\PayablesV2;

use App\Models\FinanceCfdi;
use App\Models\Payable;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\SapDate;
use Illuminate\Support\Facades\Validator;

/**
 * Cuentas por pagar v2 · validación de la ficha (Crear / Editar) con los mensajes exactos de M.validate del diseño
 * (Finanzas-payables.dc.html). La usan FichaController (servidor) y, con los mismos textos, payables-ficha.js.
 * Devuelve los datos normalizados para FinanceService (fechas aaaa-mm-dd, números sin «$» ni comas), los del CFDI del
 * proveedor para FinanceCfdi (pestaña «Factura del proveedor», campos pv_*) y los errores por campo del formulario.
 */
class FichaValidator
{
    /** Campo del formulario (pestaña «Factura del proveedor») => clave de FinanceCfdi::rules(). */
    public const CFDI_FIELDS = [
        'pv_uuid' => 'uuid', 'pv_series_folio' => 'series_folio', 'pv_issue_date' => 'issue_date', 'pv_issuer_rfc' => 'issuer_rfc', 'pv_total' => 'total',
    ];

    /** Pestaña de cada campo (para «No se guardó: 1 error en la pestaña …»). */
    public const TAB_OF = [
        'supplier_id' => 'resumen', 'purchase_order_id' => 'resumen', 'supplier_invoice' => 'resumen', 'notes' => 'resumen',
        'issue_date' => 'resumen', 'credit_days' => 'resumen', 'due_date' => 'resumen', 'currency' => 'resumen',
        'exchange_rate' => 'resumen', 'subtotal' => 'resumen', 'tax_total' => 'resumen', 'total' => 'resumen',
        'pv_uuid' => 'factura', 'pv_series_folio' => 'factura', 'pv_issue_date' => 'factura', 'pv_issuer_rfc' => 'factura', 'pv_total' => 'factura',
    ];

    public static function money($n): string
    {
        return '$' . number_format((float) $n, 2);
    }

    /** «1,234.50», «$ 99» → float; vacío o texto → NAN. */
    public static function num($v): float
    {
        $x = preg_replace('/[$,\s]/', '', (string) ($v ?? ''));

        return $x !== '' && is_numeric($x) ? (float) $x : NAN;
    }

    private static function str(array $in, string $k): string
    {
        $v = $in[$k] ?? '';

        return is_scalar($v) ? trim((string) $v) : '';
    }

    /**
     * @return array{data: array, errors: array<string,string>}
     */
    public static function validate(array $in, ?Payable $doc = null): array
    {
        $e = [];
        $paid = $doc ? round((float) $doc->paid_amount, 2) : 0.0;
        $hasPayments = $doc && ($paid > 0 || $doc->applications()->exists());

        // Proveedor y origen
        $sup = self::str($in, 'supplier_id');
        if ($sup === '' || ! ctype_digit($sup) || ! Supplier::whereKey((int) $sup)->exists()) {
            $e['supplier_id'] = 'Selecciona un proveedor.';
        } elseif ($hasPayments && (int) $sup !== (int) $doc->supplier_id) {
            $e['supplier_id'] = 'No se puede cambiar el proveedor con pagos aplicados.';
        }
        $po = self::str($in, 'purchase_order_id');
        if ($po !== '' && (! ctype_digit($po) || ! PurchaseOrder::whereKey((int) $po)->exists())) {
            $e['purchase_order_id'] = 'La orden de compra elegida no existe.';
        }
        $inv = self::str($in, 'supplier_invoice');
        if (mb_strlen($inv) > 60) {
            $e['supplier_invoice'] = 'El folio de factura admite hasta 60 caracteres.';
        }
        $notes = self::str($in, 'notes');
        if (mb_strlen($notes) > 5000) {
            $e['notes'] = 'Las notas admiten hasta 5000 caracteres.';
        }

        // Fechas e importes
        $issueRaw = self::str($in, 'issue_date');
        $issue = $issueRaw !== '' ? SapDate::parse($issueRaw) : null;
        if (! $issue) {
            $e['issue_date'] = $issueRaw !== ''
                ? 'Fecha de emisión: «' . $issueRaw . '» no es una fecha válida DD/MM/AAAA.'
                : 'La fecha de emisión es obligatoria (DD/MM/AAAA).';
        }
        $cdRaw = self::str($in, 'credit_days');
        $cd = self::num($cdRaw);
        if ($cdRaw !== '' && (is_nan($cd) || $cd < 0 || $cd > 3650 || floor($cd) != $cd)) {
            $e['credit_days'] = 'Los días de crédito deben ser un entero entre 0 y 3650.';
        }
        $dueRaw = self::str($in, 'due_date');
        $due = $dueRaw !== '' ? SapDate::parse($dueRaw) : null;
        if ($dueRaw !== '' && ! $due) {
            $e['due_date'] = 'Vencimiento: «' . $dueRaw . '» no es una fecha válida DD/MM/AAAA.';
        } elseif ($due && $issue && $due < $issue) {
            $e['due_date'] = 'El vencimiento debe ser una fecha igual o posterior a la emisión.';
        }
        $cur = strtoupper(self::str($in, 'currency')) ?: 'MXN';
        if (! in_array($cur, ['MXN', 'USD'], true)) {
            $e['currency'] = 'Elige la moneda (MXN o USD).';
        } elseif ($hasPayments && $cur !== $doc->currency) {
            $e['currency'] = 'No se puede cambiar la moneda de un documento con pagos aplicados.';
        }
        $tc = self::num($in['exchange_rate'] ?? '');
        if ($cur === 'USD' && ! ($tc > 0 && $tc <= 99999)) {
            $e['exchange_rate'] = 'Captura el tipo de cambio para operar en USD.';
        }
        $subRaw = self::str($in, 'subtotal');
        $sub = self::num($subRaw);
        if ($subRaw === '' || is_nan($sub) || $sub < 0) {
            $e['subtotal'] = 'El subtotal es obligatorio y no puede ser negativo.';
        }
        $taxRaw = self::str($in, 'tax_total');
        $tax = $taxRaw === '' ? 0.0 : self::num($taxRaw);
        if (is_nan($tax) || $tax < 0) {
            $e['tax_total'] = 'Los impuestos no pueden ser negativos.';
        }
        $totRaw = self::str($in, 'total');
        $total = $totRaw !== '' ? self::num($totRaw) : (is_nan($sub) ? NAN : round($sub + (is_nan($tax) ? 0 : $tax), 2));
        if (! ($total > 0) || $total > 99999999) {
            $e['total'] = 'El total debe ser mayor a cero.';
        } elseif ($total + 0.0001 < $paid) {
            $e['total'] = 'El total no puede ser menor a lo ya pagado (' . self::money($paid) . ').';
        }

        // Factura del proveedor (CFDI): se guarda en la tabla compartida finance_cfdis (FinanceCfdi, cfdiable_type =
        // payable). Las reglas son las compartidas (FinanceCfdi::rules); los textos, los exactos del diseño.
        $cf = self::cfdi($in);
        $e += $cf['errors'];

        $data = [
            'supplier_id'       => $sup !== '' && ctype_digit($sup) ? (int) $sup : null,
            'purchase_order_id' => $po !== '' && ctype_digit($po) ? (int) $po : null,
            'supplier_invoice'  => $inv !== '' ? $inv : null,
            'notes'             => $notes,
            'issue_date'        => $issue,
            'credit_days'       => $cdRaw !== '' && ! is_nan($cd) ? (int) $cd : null,
            'due_date'          => $due,
            'currency'          => $cur,
            'exchange_rate'     => $cur === 'USD' && ! is_nan($tc) ? $tc : 1,
            'subtotal'          => is_nan($sub) ? 0 : round($sub, 2),
            'tax_total'         => is_nan($tax) ? 0 : round($tax, 2),
            'total'             => $totRaw !== '' && ! is_nan($total) ? round($total, 2) : null,
        ];

        return ['data' => $data, 'cfdi' => $cf['data'], 'errors' => $e];
    }

    /**
     * Campos pv_* de «Factura del proveedor» → valores de FinanceCfdi (uuid, series, folio, issue_date, issuer_rfc,
     * total) validados con FinanceCfdi::rules(). Mensajes: los del diseño (M.validate), que difieren de los compartidos
     * en serie y folio, fecha, RFC emisor y total.
     *
     * @return array{data: array<string,mixed>, errors: array<string,string>}
     */
    public static function cfdi(array $in): array
    {
        $uuid = self::str($in, 'pv_uuid');
        $serie = self::str($in, 'pv_series_folio');
        $dateRaw = self::str($in, 'pv_issue_date');
        $date = $dateRaw !== '' ? SapDate::parse($dateRaw) : null;
        $rfc = self::str($in, 'pv_issuer_rfc');
        $totRaw = self::str($in, 'pv_total');
        $tot = self::num($totRaw);

        $values = [
            'uuid' => $uuid !== '' ? $uuid : null,
            'series_folio' => $serie !== '' ? $serie : null,
            'issue_date' => $dateRaw !== '' ? ($date ?: 'x') : null,
            'issuer_rfc' => $rfc !== '' ? $rfc : null,
            'total' => $totRaw !== '' ? (is_nan($tot) ? $totRaw : $tot) : null,
        ];
        $rules = array_intersect_key(FinanceCfdi::rules(), $values);
        $failed = Validator::make($values, $rules, FinanceCfdi::messages())->errors();

        $design = [
            'uuid' => fn () => 'El folio fiscal (UUID) debe tener 36 caracteres: 8-4-4-4-12.',
            'series_folio' => fn () => 'La serie y folio admiten hasta 60 caracteres.',
            'issue_date' => fn () => 'Fecha de emisión del CFDI: «' . $dateRaw . '» no es una fecha válida DD/MM/AAAA.',
            'issuer_rfc' => fn () => 'RFC emisor: «' . $rfc . '» no tiene el formato de RFC (12 o 13 caracteres).',
            'total' => fn () => 'El total del CFDI debe ser un número mayor a 0.',
        ];
        $e = [];
        foreach (self::CFDI_FIELDS as $field => $key) {
            if ($failed->has($key)) {
                $e[$field] = $design[$key]();
            }
        }

        [$series, $folio] = self::splitSeriesFolio($serie);

        return ['errors' => $e, 'data' => [
            'uuid' => $uuid !== '' ? strtoupper($uuid) : null,
            'series' => $series,
            'folio' => $folio,
            'issue_date' => $date,
            'issuer_rfc' => $rfc !== '' ? mb_strtoupper($rfc) : null,
            'total' => $totRaw !== '' && ! is_nan($tot) ? round($tot, 2) : null,
        ]];
    }

    /** «A-0012» → ['A', '0012']; «0012» → [null, '0012']. Respeta los anchos de finance_cfdis (serie 25, folio 40). */
    public static function splitSeriesFolio(string $text): array
    {
        $text = trim($text);
        if ($text === '') {
            return [null, null];
        }
        $dash = mb_strpos($text, '-');
        if ($dash !== false && $dash > 0) {
            $s = mb_substr($text, 0, $dash);
            $f = mb_substr($text, $dash + 1);
            if ($f !== '' && mb_strlen($s) <= 25 && mb_strlen($f) <= 40) {
                return [$s, $f];
            }
        }
        if (mb_strlen($text) <= 40) {
            return [null, $text];
        }
        $cut = mb_strlen($text) - 40;

        return [mb_substr($text, 0, min($cut, 25)), mb_substr($text, min($cut, 25), 40)];
    }

    /** Aviso del diseño cuando el total capturado del CFDI no coincide con el de la cuenta por pagar (o null). */
    public static function cfdiMismatch($cfdiTotal, $total): ?string
    {
        if ($cfdiTotal === null || $cfdiTotal === '' || $total === null) {
            return null;
        }
        $ft = (float) $cfdiTotal;
        $t = (float) $total;
        if (abs($ft - $t) <= 0.005) {
            return null;
        }

        return 'El total capturado del CFDI (' . self::money($ft) . ') no coincide con el de la cuenta por pagar (' . self::money($t) . ').';
    }

    /** «No se guardó: 1 error en la pestaña Resumen — …» como el banner del diseño. */
    public static function summary(array $errors): string
    {
        $tabs = ['resumen' => 'Resumen', 'factura' => 'Factura del proveedor', 'pago' => 'Registrar pago'];
        $errTabs = [];
        foreach (array_keys($errors) as $k) {
            $t = $tabs[self::TAB_OF[$k] ?? 'resumen'] ?? 'Resumen';
            $errTabs[$t] = true;
        }
        $errTabs = array_keys($errTabs);
        $n = count($errors);
        if ($n === 1) {
            return 'No se guardó: 1 error en la pestaña ' . $errTabs[0] . ' — ' . reset($errors);
        }

        return 'No se guardó: ' . $n . ' errores en ' . implode(' y ', $errTabs) . '. Guardar revisa todas las pestañas.';
    }
}
