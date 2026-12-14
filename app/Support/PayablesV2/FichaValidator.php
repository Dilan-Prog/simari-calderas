<?php

namespace App\Support\PayablesV2;

use App\Models\Payable;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\SapDate;

/**
 * Cuentas por pagar v2 · validación de la ficha (Crear / Editar) con los mensajes exactos de M.validate del diseño
 * (Finanzas-payables.dc.html). La usan FichaController (servidor) y, con los mismos textos, payables-ficha.js.
 * Devuelve los datos normalizados para FinanceService (fechas aaaa-mm-dd, números sin «$» ni comas) y los errores
 * por campo del formulario.
 */
class FichaValidator
{
    public const UUID_RE = '/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/i';

    public const RFC_RE = '/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/iu';

    /** Pestaña de cada campo (para «No se guardó: 1 error en la pestaña …»). */
    public const TAB_OF = [
        'supplier_id' => 'resumen', 'purchase_order_id' => 'resumen', 'supplier_invoice' => 'resumen', 'notes' => 'resumen',
        'issue_date' => 'resumen', 'credit_days' => 'resumen', 'due_date' => 'resumen', 'currency' => 'resumen',
        'exchange_rate' => 'resumen', 'subtotal' => 'resumen', 'tax_total' => 'resumen', 'total' => 'resumen',
        'cfdi_uuid' => 'factura', 'cfdi_series_folio' => 'factura', 'cfdi_date' => 'factura', 'cfdi_rfc_emisor' => 'factura', 'cfdi_total' => 'factura',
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

        // Factura del proveedor (CFDI)
        $cfDateRaw = self::str($in, 'cfdi_date');
        $cfDate = $cfDateRaw !== '' ? SapDate::parse($cfDateRaw) : null;
        if ($cfDateRaw !== '' && ! $cfDate) {
            $e['cfdi_date'] = 'Fecha de emisión del CFDI: «' . $cfDateRaw . '» no es una fecha válida DD/MM/AAAA.';
        }
        $uuid = self::str($in, 'cfdi_uuid');
        if ($uuid !== '' && ! preg_match(self::UUID_RE, $uuid)) {
            $e['cfdi_uuid'] = 'El folio fiscal (UUID) debe tener 36 caracteres: 8-4-4-4-12.';
        }
        $serie = self::str($in, 'cfdi_series_folio');
        if (mb_strlen($serie) > 60) {
            $e['cfdi_series_folio'] = 'La serie y folio admiten hasta 60 caracteres.';
        }
        $rfc = self::str($in, 'cfdi_rfc_emisor');
        if ($rfc !== '' && ! preg_match(self::RFC_RE, $rfc)) {
            $e['cfdi_rfc_emisor'] = 'RFC emisor: «' . $rfc . '» no tiene el formato de RFC (12 o 13 caracteres).';
        }
        $cfTotRaw = self::str($in, 'cfdi_total');
        $cfTot = self::num($cfTotRaw);
        if ($cfTotRaw !== '' && (is_nan($cfTot) || $cfTot <= 0 || $cfTot > 999999999999)) {
            $e['cfdi_total'] = 'El total del CFDI debe ser un número mayor a 0.';
        }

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
            'cfdi_uuid'         => $uuid !== '' ? strtoupper($uuid) : null,
            'cfdi_series_folio' => $serie !== '' ? $serie : null,
            'cfdi_date'         => $cfDate,
            'cfdi_rfc_emisor'   => $rfc !== '' ? mb_strtoupper($rfc) : null,
            'cfdi_total'        => $cfTotRaw !== '' && ! is_nan($cfTot) ? round($cfTot, 2) : null,
        ];

        return ['data' => $data, 'errors' => $e];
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
