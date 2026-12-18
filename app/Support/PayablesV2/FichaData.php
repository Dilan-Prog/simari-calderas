<?php

namespace App\Support\PayablesV2;

use App\Models\FinanceAttachment;
use App\Models\FinanceCfdi;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\PaymentApplication;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Erp\DocumentFlow;
use App\Services\Finance\FinanceAttachmentService;
use App\Services\FinanceService;
use App\Support\Cfdi\CfdiXml;
use App\Support\FinanceOriginOptions;
use App\Support\SapDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/**
 * Cuentas por pagar v2 · datos de la ficha (Crear / Ver / Editar): encabezado (keys y chips de M.head), pestañas
 * (M.tabs) con datos reales — pagos aplicados, antigüedad (FinanceService::agingReport), estado de cuenta
 * (FinanceService::statement), flujo de documentos (DocumentFlow), historial (system_logs + aplicaciones) — y
 * los catálogos de los F4 (proveedores, órdenes de compra, métodos de pago, cuentas).
 */
class FichaData
{
    public const TONE = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];

    /** PY_ST del diseño. */
    public const STATUS = [
        'pendiente' => ['Pendiente', 'neu'], 'parcial' => ['Parcial', 'warn'], 'vencida' => ['Vencida', 'bad'],
        'pagada' => ['Pagada', 'ok'], 'cancelada' => ['Cancelada', 'bad'],
    ];

    /** PY_BK del diseño. */
    public const BUCKETS = ['current' => 'Vigente', 'd30' => '1-30 días', 'd60' => '31-60 días', 'd90' => '61-90 días', 'd90p' => '+90 días'];

    public const TABS = [
        'resumen' => 'Resumen', 'pagos' => 'Pagos aplicados', 'antiguedad' => 'Antigüedad', 'estado' => 'Estado de cuenta',
        'flujo' => 'Flujo de documentos', 'programacion' => 'Programación de pago', 'factura' => 'Factura del proveedor',
        'archivos' => 'Archivos', 'historial' => 'Historial',
    ];

    public const FIELD_LABELS = [
        'supplier_id' => 'Proveedor', 'purchase_order_id' => 'Orden de compra', 'supplier_invoice' => 'Folio de factura del proveedor',
        'notes' => 'Notas', 'issue_date' => 'Fecha de emisión', 'credit_days' => 'Días de crédito', 'due_date' => 'Vencimiento',
        'currency' => 'Moneda', 'exchange_rate' => 'Tipo de cambio', 'subtotal' => 'Subtotal', 'tax_total' => 'Impuestos (IVA)', 'total' => 'Total',
    ];

    public static function money($n): string
    {
        return FichaValidator::money($n);
    }

    public static function supplierName(?Supplier $s): string
    {
        return $s ? ($s->company_name ?: ($s->contact_name ?: '—')) : '—';
    }

    /** [id => nombre] de todos los proveedores (F4 «Proveedor»). */
    public static function suppliers(): array
    {
        return Supplier::query()->get(['id', 'company_name', 'contact_name'])
            ->mapWithKeys(fn ($s) => [$s->id => self::supplierName($s)])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }

    /** Métodos de pago (F4 «Método de pago» de Registrar pago). */
    public static function methods(): array
    {
        return PaymentMethod::orderBy('name')->get(['id', 'name'])->mapWithKeys(fn ($m) => [$m->id => $m->name])->all();
    }

    /**
     * Cuentas / bancos (F4 «Cuenta / banco»): el formulario clásico de pagos no tiene catálogo de cuentas; se toman
     * los datos bancarios del catálogo de métodos de pago (banco + últimos 4 de la CLABE o del número de cuenta).
     */
    public static function accounts(): array
    {
        $out = [];
        foreach (PaymentMethod::orderBy('name')->get(['id', 'name', 'bank_name', 'clabe', 'account_number']) as $m) {
            $num = preg_replace('/\D/', '', (string) ($m->clabe ?: $m->account_number));
            if (! $m->bank_name && $num === '') {
                continue;
            }
            $label = trim(($m->bank_name ?: $m->name) . ($num !== '' ? ' ·· ' . substr($num, -4) : ''));
            $out[$label] = $label;
        }

        return $out;
    }

    public static function statusPill(string $status): array
    {
        $s = self::STATUS[$status] ?? self::STATUS['pendiente'];

        return ['label' => $s[0], 'tone' => self::TONE[$s[1]]];
    }

    /**
     * @param  array{copyOf?:?string, prefillNote?:?string}  $extra
     */
    public static function build(Payable $p, string $mode, array $extra = []): array
    {
        $finance = app(FinanceService::class);
        $isCreate = $mode === 'crear';
        $p->loadMissing(['supplier', 'purchaseOrder', 'createdBy']);
        $exists = $p->exists;

        $applications = $exists
            ? $p->applications()->with('payment.paymentMethod')->get()->sortBy(fn ($a) => [optional($a->payment)->payment_date, $a->id])->values()
            : collect();
        $pays = $applications->filter(fn ($a) => $a->payment)->values();

        $total = (float) $p->total;
        $paid = (float) $p->paid_amount;
        $balance = $p->status === 'cancelada' ? 0.0 : (float) $p->balance;
        $open = $exists && $p->isOpen();
        $bucket = $open ? $p->agingBucket() : null;
        $daysOver = $open ? $p->daysOverdue() : 0;
        $supplierName = $p->supplier_id ? self::supplierName($p->supplier) : '';

        $status = $isCreate ? ['label' => 'Borrador sin guardar', 'tone' => self::TONE['neu']] : self::statusPill((string) $p->status);
        $dueLabel = $p->due_date ? SapDate::d($p->due_date) : '—';
        if ($open && $daysOver > 0) {
            $dueLabel .= ' (vencida hace ' . $daysOver . ' d)';
        }
        $age = $open && $bucket ? self::BUCKETS[$bucket] : ($isCreate ? 'Vigente' : '—');

        $header = [
            'eyebrow' => 'CUENTA POR PAGAR · FIN3 · PROCURE-TO-PAY',
            'name' => $p->number ?: 'Nueva cuenta por pagar',
            'status' => $status,
            'supplier' => $supplierName ?: '—',
            'keys' => [
                ['k' => 'total', 'l' => 'Total', 'v' => self::money($total) . ' ' . ($p->currency ?: 'MXN')],
                ['k' => 'paid', 'l' => 'Pagado', 'v' => self::money($paid)],
                ['k' => 'balance', 'l' => 'Saldo', 'v' => self::money($balance)],
                ['k' => 'due', 'l' => 'Vencimiento', 'v' => $dueLabel],
            ],
            'chips' => $isCreate ? [] : [
                ['l' => 'FACTURA PROV.', 'v' => $p->supplier_invoice ?: '—', 'c' => '#17191c'],
                ['l' => 'ANTIGÜEDAD', 'v' => $age, 'c' => $bucket && $bucket !== 'current' && $open ? '#b91c1c' : '#15803d'],
                ['l' => 'PAGOS', 'v' => (string) $pays->count(), 'c' => '#17191c'],
            ],
        ];

        // Pagos aplicados
        $payRows = $pays->map(function (PaymentApplication $a) {
            $pm = $a->payment;
            $ref = trim((string) $pm->reference);

            return [
                'number' => $pm->number,
                'url' => \App\Support\SapPaymentsUi::showUrl($pm->id),
                'date' => SapDate::d($pm->payment_date),
                'method' => trim(($pm->paymentMethod?->name ?: 'Sin método') . ($ref !== '' ? ' · ' . $ref : '')),
                'amount' => self::money($a->amount_applied),
                'status' => $pm->status === 'conciliado' ? ['Conciliado', self::TONE['ok']] : ($pm->status === 'cancelado' ? ['Cancelado', self::TONE['bad']] : ['Aplicado', self::TONE['ok']]),
            ];
        })->all();

        // Antigüedad del proveedor (documentos abiertos + reporte filtrado por proveedor)
        $agingDocs = [];
        $agingSide = [];
        if ($p->supplier_id) {
            foreach ($finance->openDocumentsFor('out', (int) $p->supplier_id) as $d) {
                $agingDocs[] = [
                    'id' => $d->id, 'number' => $d->number, 'url' => route('admin.payables-v2.show', $d->id), 'current' => $d->id === $p->id,
                    'invoice' => $d->supplier_invoice ?: '—', 'due' => SapDate::d($d->due_date), 'days' => (string) $d->daysOverdue(),
                    'bucket' => self::BUCKETS[$d->agingBucket()] ?? '—', 'balance' => self::money($d->balanceMxn()),
                ];
            }
            $rep = $finance->agingReport('payable', (int) $p->supplier_id);
            foreach (self::BUCKETS as $k => $l) {
                $v = (float) ($rep['totals'][$k] ?? 0);
                $agingSide[] = ['l' => $l, 'v' => $v > 0 ? self::money($v) : '—', 'c' => $k === 'current' ? '#15803d' : ($v > 0 ? '#b91c1c' : '#17191c')];
            }
            $agingSide[] = ['l' => 'Total', 'v' => self::money($rep['totals']['total'] ?? 0), 'c' => '#17191c'];
        }

        // Estado de cuenta del proveedor (por moneda)
        $statement = [];
        if ($p->supplier_id) {
            foreach ($finance->statement('payable', (int) $p->supplier_id) as $cur => $g) {
                $lines = [];
                foreach ($g['lines'] as $l) {
                    $url = null;
                    if ($l['type'] === 'doc') {
                        $url = route('admin.payables-v2.show', $l['id']);
                    } elseif ($l['type'] === 'payment') {
                        $url = \App\Support\SapPaymentsUi::showUrl((int) $l['id']);
                    } elseif (Route::has($l['route'])) {
                        $url = route($l['route'], $l['id']);
                    }
                    $lines[] = [
                        'date' => SapDate::d($l['date']), 'number' => $l['number'], 'url' => $url, 'concept' => $l['concept'],
                        'charge' => $l['charge'] ? self::money($l['charge']) : '', 'credit' => $l['credit'] ? self::money($l['credit']) : '',
                        'balance' => self::money($l['balance']), 'current' => $l['type'] === 'doc' && (int) $l['id'] === (int) $p->id,
                    ];
                }
                $first = $g['lines'][0]['date'] ?? null;
                $statement[] = [
                    'currency' => $cur, 'lines' => $lines,
                    'period' => 'Periodo: ' . ($first ? SapDate::d($first) : '—') . ' – ' . SapDate::d(now()) . ' · ' . $cur,
                    'side' => [
                        ['l' => 'Saldo inicial', 'v' => self::money($g['opening']), 'c' => '#17191c'],
                        ['l' => 'Cargos', 'v' => self::money($g['charges']), 'c' => '#17191c'],
                        ['l' => 'Abonos', 'v' => self::money($g['credits']), 'c' => '#15803d'],
                        ['l' => 'Saldo final', 'v' => self::money($g['closing']), 'c' => $g['closing'] > 0 ? '#b91c1c' : '#15803d'],
                    ],
                ];
            }
        }

        $flow = $exists ? self::flow($p) : [];
        $history = $exists ? self::history($p, $pays) : [];
        $files = self::files($p);
        $cfdi = self::cfdiState($p, $files['cf']);

        $tabs = [];
        $counts = [
            'pagos' => count($payRows), 'antiguedad' => count($agingDocs), 'flujo' => count($flow),
            'factura' => count($files['cf']), 'archivos' => count($files['docs']),
        ];
        foreach (self::TABS as $k => $l) {
            $badge = null;
            if ($k === 'programacion') {
                $badge = ['type' => 'soon', 'value' => 'Próximamente'];
            } elseif (! empty($counts[$k])) {
                $badge = ['type' => 'count', 'value' => $counts[$k]];
            }
            $tabs[] = ['key' => $k, 'label' => $l, 'badge' => $badge];
        }

        $mxnBalance = ($p->currency === 'USD') ? self::money($balance * (float) $p->exchange_rate) : '—';
        $createdBy = $p->createdBy ? trim($p->createdBy->first_name . ' ' . $p->createdBy->last_name) : '—';

        return [
            'mode' => $mode,
            'payable' => $p,
            'header' => $header,
            'tabs' => $tabs,
            'suppliers' => self::suppliers(),
            'purchaseOrders' => FinanceOriginOptions::purchaseOrders($p->purchase_order_id),
            'methods' => self::methods(),
            'accounts' => self::accounts(),
            'payRows' => $payRows,
            'paidTotal' => self::money($paid),
            'agingDocs' => $agingDocs,
            'agingSide' => $agingSide,
            'statement' => $statement,
            'flow' => $flow,
            'history' => $history,
            'balanceSide' => [
                ['l' => 'Total', 'v' => self::money($total) . ' ' . ($p->currency ?: 'MXN'), 'c' => '#17191c', 'k' => 'total'],
                ['l' => 'Pagado', 'v' => self::money($paid), 'c' => '#15803d', 'k' => 'paid'],
                ['l' => 'Saldo', 'v' => self::money($balance), 'c' => $balance > 0 ? '#b91c1c' : '#15803d', 'k' => 'balance'],
                ['l' => 'Saldo en MXN', 'v' => $mxnBalance, 'c' => '#17191c', 'k' => 'mxn'],
                ['l' => 'Creado por', 'v' => $isCreate ? '—' : $createdBy, 'c' => '#17191c', 'k' => 'by'],
            ],
            'cfdi' => $cfdi['values'],
            'cfdiWarn' => $cfdi['warn'],
            'cfRows' => $files['cf'],
            'docRows' => $files['docs'],
            'open' => $open,
            'balance' => $balance,
            'paid' => $paid,
            'daysOver' => $daysOver,
            'hasPayments' => $exists && ($paid > 0 || $pays->isNotEmpty()),
            'copyOf' => $extra['copyOf'] ?? null,
            'prefillNote' => $extra['prefillNote'] ?? null,
        ];
    }

    /**
     * Archivos privados de la cuenta por pagar (FinanceAttachment::for('payable', id), filas de
     * FinanceAttachmentService::rows): 'cf' = XML / PDF de la factura (kinds cfdi_xml / cfdi_pdf) con la validación
     * del total del XML contra la cuenta por pagar; 'docs' = pestaña Archivos (otro y comprobantes de pago).
     *
     * @return array{cf: array, docs: array}
     */
    public static function files(Payable $p): array
    {
        if (! $p->exists) {
            return ['cf' => [], 'docs' => []];
        }
        $atts = FinanceAttachment::for('payable', (int) $p->id)->with(['payment:id,number', 'uploadedBy'])->orderBy('id')->get();
        $total = (float) $p->total;
        $cf = [];
        $docs = [];
        foreach (FinanceAttachmentService::rows($atts) as $row) {
            if (in_array($row['kind'], ['cfdi_xml', 'cfdi_pdf'], true)) {
                $row['match'] = $row['cfdi_total'] !== null ? CfdiXml::totalMatches(['total' => (float) $row['cfdi_total']], $total) : null;
                $cf[] = $row;
            } else {
                $docs[] = $row;
            }
        }

        return ['cf' => $cf, 'docs' => $docs];
    }

    /**
     * CFDI del proveedor (FinanceCfdi::for('payable', id)): valores de los campos de «Factura del proveedor» y aviso
     * del diseño — total del XML distinto (CfdiXml::totalWarning) y/o total capturado distinto (cfdiMismatch).
     *
     * @return array{values: array<string,mixed>, warn: ?string}
     */
    public static function cfdiState(Payable $p, ?array $cfRows = null): array
    {
        $c = $p->exists ? FinanceCfdi::for('payable', (int) $p->id) : null;
        $values = [
            'pv_uuid' => $c?->uuid ?? '',
            'pv_series_folio' => $c ? $c->seriesFolio() : '',
            'pv_issue_date' => $c?->issue_date?->toDateString(),
            'pv_issuer_rfc' => $c?->issuer_rfc ?? '',
            'pv_total' => $c && $c->total !== null ? number_format((float) $c->total, 2, '.', '') : '',
        ];
        if (! $p->exists) {
            return ['values' => $values, 'warn' => null];
        }
        $cfRows ??= self::files($p)['cf'];
        $xml = null;
        foreach (array_reverse($cfRows) as $r) {
            if ($r['kind'] === 'cfdi_xml' && $r['cfdi_total'] !== null && (! $c || ! $c->xml_attachment_id || (int) $c->xml_attachment_id === (int) $r['id'])) {
                $xml = $r;
                break;
            }
        }
        $warn = array_filter([
            $xml ? CfdiXml::totalWarning(['total' => (float) $xml['cfdi_total']], (float) $p->total, 'la cuenta por pagar') : null,
            FichaValidator::cfdiMismatch($c?->total, $p->total),
        ]);

        return ['values' => $values, 'warn' => $warn ? implode(' ', $warn) : null];
    }

    /** Flujo de documentos real (DocumentFlow): OC → esta CxP → pagos. */
    private static function flow(Payable $p): array
    {
        $poSt = ['pending' => 'Pendiente', 'accepted' => 'Aceptada', 'received' => 'Recibida', 'rejected' => 'Rechazada', 'cancelled' => 'Cancelada'];
        $chips = ['purchase_order' => ['OC', 'info'], 'payable' => ['CXP', 'brand'], 'payment' => ['Pago', 'ok']];
        $out = [];
        foreach (DocumentFlow::flow($p) as $n) {
            $chip = $chips[$n['type']] ?? [$n['label'], 'neu'];
            $right = (string) ($n['status'] ?? '');
            $sub = $n['label'];
            $title = $n['label'] . ' ' . $n['number'];
            $url = $n['url'];
            if ($n['type'] === 'payable') {
                $doc = $n['current'] ? $p : Payable::find($n['id']);
                $right = self::STATUS[$right][0] ?? $right;
                $url = route('admin.payables-v2.show', $n['id']);
                if ($doc) {
                    $title = $doc->number . ' · ' . self::money($doc->total);
                    $sub = ($n['current'] ? 'Esta cuenta por pagar' : 'Cuenta por pagar') . ' · factura ' . ($doc->supplier_invoice ?: '—');
                }
            } elseif ($n['type'] === 'payment') {
                $pm = Payment::with('paymentMethod')->find($n['id']);
                $right = Payment::statusLabel($right);
                if ($pm) {
                    $title = $pm->number . ' · ' . self::money($pm->amount);
                    $sub = SapDate::d($pm->payment_date) . ' · ' . ($pm->paymentMethod?->name ?: 'Pago');
                }
            } elseif ($n['type'] === 'purchase_order') {
                $right = $poSt[$right] ?? $right;
            }
            $out[] = ['t' => $title, 'sub' => $sub, 'chip' => $chip[0], 'tone' => self::TONE[$chip[1]], 'right' => $right, 'url' => $url, 'hl' => (bool) $n['current']];
        }
        if (! $out) {
            $s = self::statusPill((string) $p->status);
            $out[] = ['t' => $p->number . ' · ' . self::money($p->total), 'sub' => 'Esta cuenta por pagar · factura ' . ($p->supplier_invoice ?: '—'),
                'chip' => 'CXP', 'tone' => self::TONE['brand'], 'right' => $s['label'], 'url' => null, 'hl' => true];
        }

        return $out;
    }

    /** Historial «Desde Auditoría»: system_logs de la cuenta + pagos aplicados. Del más reciente al más antiguo. */
    private static function history(Payable $p, $pays): array
    {
        $items = [];
        $name = fn (?User $u) => $u ? trim($u->first_name . ' ' . $u->last_name) : 'Sistema';
        $logs = SystemLog::with('performedBy:id,first_name,last_name')->where('entity_type', 'payable')->where('entity_id', $p->id)
            ->orderByDesc('id')->limit(200)->get();
        $quiet = ['paid_amount', 'balance', 'status'];
        foreach ($logs as $log) {
            $new = is_array($log->new_value) ? $log->new_value : [];
            $what = null;
            if ($log->action === 'created') {
                $what = 'Documento creado' . ($p->purchaseOrder ? ' desde ' . $p->purchaseOrder->po_number : ' manualmente');
            } elseif ($log->action === 'deleted') {
                $what = 'Eliminó el documento';
            } elseif ($log->action === 'updated') {
                if (($new['status'] ?? null) === 'cancelada') {
                    $what = 'Canceló el documento';
                } else {
                    $fields = array_keys(array_intersect_key($new, self::FIELD_LABELS));
                    if ($fields) {
                        $what = 'Editó: ' . implode(', ', array_map(fn ($f) => self::FIELD_LABELS[$f], $fields));
                    } elseif (array_diff(array_keys($new), $quiet) === [] && ($new['status'] ?? null) === 'vencida') {
                        $what = 'Pasó a «Vencida»';
                    }
                }
            }
            if ($what) {
                $at = $log->performed_at ?? $log->created_at;
                $items[] = ['ts' => $at ? $at->getTimestamp() : 0, 'id' => $log->id, 'when' => SapDate::dt($at), 'who' => $name($log->performedBy), 'what' => $what];
            }
        }
        if (! $logs->contains(fn ($l) => $l->action === 'created')) {
            $items[] = ['ts' => $p->created_at?->getTimestamp() ?? 0, 'id' => 0, 'when' => SapDate::dt($p->created_at),
                'who' => $p->createdBy ? $name($p->createdBy) : '—', 'what' => 'Documento creado' . ($p->purchaseOrder ? ' desde ' . $p->purchaseOrder->po_number : ' manualmente')];
        }
        foreach ($pays as $a) {
            $at = $a->created_at ?? Carbon::parse($a->payment->payment_date);
            $who = $a->payment->created_by_user_id ? User::find($a->payment->created_by_user_id) : null;
            $items[] = ['ts' => $at->getTimestamp(), 'id' => 100000000 + $a->id, 'when' => SapDate::dt($at), 'who' => $name($who),
                'what' => 'Se aplicó el pago ' . $a->payment->number . ' por ' . self::money($a->amount_applied)];
        }
        usort($items, fn ($x, $y) => [$y['ts'], $y['id']] <=> [$x['ts'], $x['id']]);

        return array_map(fn ($i) => ['when' => $i['when'], 'who' => $i['who'], 'what' => $i['what']], $items);
    }
}
