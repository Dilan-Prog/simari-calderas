<?php

namespace App\Support\PaymentsV2;

use App\Models\Customer;
use App\Models\FinanceAttachment;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\PaymentApplication;
use App\Models\PaymentMethod;
use App\Models\Receivable;
use App\Models\Supplier;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Finance\FinanceAttachmentService;
use App\Services\FinanceService;
use App\Support\SapDate;
use App\Support\SapPayablesUi;
use App\Support\SapReceivablesUi;
use Illuminate\Support\Facades\Route;

/**
 * Pagos v2 · datos de la ficha (Finanzas-payments.dc.html: M.head, M.tabs, M.form). Resumen (formulario + Montos),
 * Aplicación (documentos aplicados y abiertos de la contraparte), Conciliación, Complemento de pago (Próximamente,
 * solo cobros), Comprobante (comprobante del pago + archivos compartidos de Finanzas) e Historial (Auditoría).
 * Todos los importes vienen de FinanceService, igual que en CxC / CxP: un mismo pago se ve igual en las tres pantallas.
 */
class FichaData
{
    public const TONE = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];

    public const FIELD_LABELS = [
        'payment_date' => 'Fecha de pago', 'amount' => 'Monto', 'currency' => 'Moneda', 'exchange_rate' => 'Tipo de cambio',
        'payment_method_id' => 'Método', 'reference' => 'Referencia', 'notes' => 'Notas',
    ];

    public static function money($n): string
    {
        return '$' . number_format((float) $n, 2, '.', ',');
    }

    public static function customerName(?Customer $c): string
    {
        return $c ? ($c->company ?: (trim($c->first_name . ' ' . $c->last_name) ?: '—')) : '—';
    }

    /** [id => nombre] de clientes (F4 «Cliente»). */
    public static function customers(): array
    {
        return Customer::query()->get(['id', 'company', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($c) => [$c->id => self::customerName($c)])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }

    /** [id => nombre] de proveedores (F4 «Proveedor»). */
    public static function suppliers(): array
    {
        return Supplier::query()->get(['id', 'company_name', 'contact_name'])
            ->mapWithKeys(fn ($s) => [$s->id => $s->company_name ?: ($s->contact_name ?: '—')])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }

    public static function methods(): array
    {
        return PaymentMethod::orderBy('name')->get(['id', 'name'])->mapWithKeys(fn ($m) => [$m->id => $m->name])->all();
    }

    /** URL del documento (CxC / CxP): la ficha v2 si esa vista está encendida para el usuario; si no, la clásica. */
    public static function docUrl(string $type, int $id): ?string
    {
        if ($type === 'receivable') {
            if (class_exists(SapReceivablesUi::class) && SapReceivablesUi::enabled() && Route::has('admin.receivables-v2.show')) {
                return route('admin.receivables-v2.show', $id);
            }

            return Route::has('admin.receivables.show') ? route('admin.receivables.show', $id) : null;
        }
        if (SapPayablesUi::enabled() && Route::has('admin.payables-v2.show')) {
            return route('admin.payables-v2.show', $id);
        }

        return Route::has('admin.payables.show') ? route('admin.payables.show', $id) : null;
    }

    /** Documentos abiertos de la contraparte (Aplicación y formulario de Crear). */
    public static function openDocs(string $direction, ?int $partyId): array
    {
        if (! $partyId) {
            return [];
        }
        $type = $direction === 'in' ? 'receivable' : 'payable';

        return app(FinanceService::class)->openDocumentsFor($direction, $partyId)->map(fn ($d) => [
            'id' => $d->id,
            'number' => $d->number,
            'url' => self::docUrl($type, $d->id),
            'due' => SapDate::d($d->due_date, '—'),
            'due_iso' => $d->due_date?->toDateString(),
            'days_overdue' => $d->daysOverdue(),
            'late' => $d->daysOverdue() > 0,
            'currency' => (string) ($d->currency ?: 'MXN'),
            'rate' => (float) ($d->exchange_rate ?: 1),
            'total' => round((float) $d->total, 2),
            'balance' => round((float) $d->balance, 2),
        ])->values()->all();
    }

    public static function build(Payment $p, string $mode): array
    {
        $isCreate = $mode === 'crear';
        $in = $p->direction !== 'out';
        $rate = (float) ($p->exchange_rate ?: 1);
        $cur = $p->currency ?: 'MXN';
        $amount = round((float) $p->amount, 2);
        $applied = round((float) $p->applied_amount, 2);
        $unapplied = $p->status === 'cancelado' ? 0.0 : $p->unappliedAmount();
        $st = \App\Http\Controllers\Backend\PaymentsV2\ListController::STATUSES[$p->status] ?? ['Nuevo', 'neu'];
        $status = $isCreate ? ['label' => 'Nuevo', 'tone' => self::TONE['neu']] : ['label' => $st[0], 'tone' => self::TONE[$st[1]]];

        $apps = $isCreate ? collect() : $p->applications()->orderBy('id')->get();
        $appRows = $apps->map(function (PaymentApplication $a) use ($p) {
            $doc = $a->document();

            return [
                'id' => $a->id,
                'type' => $a->applicable_type,
                'number' => $doc?->number ?: '(documento eliminado)',
                'url' => $doc ? self::docUrl($a->applicable_type, $doc->id) : null,
                'due' => $doc ? SapDate::d($doc->due_date, '—') : '—',
                'doc_currency' => $doc?->currency ?: '',
                'applied' => self::money($a->amount_applied) . ' ' . ($doc?->currency ?: ''),
                'consumed' => self::money($a->amount_payment) . ' ' . ($p->currency ?: 'MXN'),
                'unapply_url' => route('admin.payments-v2.unapply', [$p->id, $a->id]),
            ];
        })->all();

        $party = $isCreate ? '' : $p->partyName();
        $partyId = $in ? $p->customer_id : $p->supplier_id;
        $openDocs = ! $isCreate && ! in_array($p->status, ['cancelado', 'conciliado'], true) ? self::openDocs($p->direction, $partyId) : [];

        $header = [
            'eyebrow' => ($in ? 'COBRO DE CLIENTE' : 'PAGO A PROVEEDOR') . ' · FIN4 · APLICACIÓN Y CONCILIACIÓN',
            'name' => $isCreate ? 'Nuevo pago' : $p->number,
            'status' => $status,
            'party_label' => $in ? 'Cliente' : 'Proveedor',
            'party' => $party ?: '—',
            'keys' => [
                ['k' => 'amount', 'l' => 'Monto', 'v' => self::money($amount) . ' ' . $cur],
                ['k' => 'applied', 'l' => 'Aplicado', 'v' => self::money($applied)],
                ['k' => 'unapplied', 'l' => 'Sin aplicar', 'v' => self::money($unapplied)],
                ['k' => 'date', 'l' => 'Fecha', 'v' => SapDate::d($p->payment_date, '—')],
            ],
            'chips' => $isCreate ? [] : [
                ['l' => 'DOCUMENTOS', 'v' => (string) count($appRows), 'c' => '#17191c'],
                ['l' => 'CONCILIADO', 'v' => $p->status === 'conciliado' ? 'Sí' : 'No', 'c' => $p->status === 'conciliado' ? '#15803d' : '#a16207'],
                ['l' => 'COMPLEMENTO', 'v' => $in ? 'Próximamente' : 'No aplica', 'c' => '#6b7280'],
            ],
        ];

        $tabs = [
            ['key' => 'resumen', 'label' => 'Resumen'],
            ['key' => 'aplicacion', 'label' => 'Aplicación', 'count' => count($appRows)],
            ['key' => 'conciliacion', 'label' => 'Conciliación'],
        ];
        if ($in) {
            $tabs[] = ['key' => 'complemento', 'label' => 'Complemento de pago', 'badge' => ['type' => 'soon', 'value' => 'Próximamente']];
        }
        $files = $isCreate ? [] : self::files($p);
        $tabs[] = ['key' => 'comprobante', 'label' => 'Comprobante', 'count' => count($files) + ($p->proof_path ? 1 : 0)];
        $tabs[] = ['key' => 'historial', 'label' => 'Historial'];

        $who = $p->createdBy ? trim($p->createdBy->first_name . ' ' . $p->createdBy->last_name) : '—';
        $side = [
            ['l' => 'Monto', 'v' => self::money($amount) . ' ' . $cur, 'k' => 'amount'],
            ['l' => 'Aplicado', 'v' => self::money($applied), 'k' => 'applied', 'c' => '#15803d'],
            ['l' => 'Sin aplicar', 'v' => self::money($unapplied), 'k' => 'unapplied', 'c' => $unapplied > 0 ? '#a16207' : '#17191c'],
            ['l' => 'Equivalente MXN', 'v' => self::money($amount * $rate), 'k' => 'mxn'],
            ['l' => 'Registrado por', 'v' => $isCreate ? '—' : $who],
        ];

        $canReconcile = $p->status === 'aplicado';
        $reconcile = [
            ['l' => 'Estatus', 'v' => $status['label'], 'c' => $status['tone'][0]],
            ['l' => 'Conciliado el', 'v' => $p->reconciled_at ? SapDate::dt($p->reconciled_at) : '—'],
            ['l' => 'Puede conciliarse', 'v' => $canReconcile ? 'Sí: está aplicado' : match ($p->status) {
                'conciliado' => 'Ya está conciliado', 'cancelado' => 'No: está cancelado', default => 'No: primero aplícalo a documentos',
            }],
        ];

        return [
            'header' => $header,
            'tabs' => $tabs,
            'appRows' => $appRows,
            'openDocs' => $openDocs,
            'side' => $side,
            'reconcile' => $reconcile,
            'files' => $files,
            'history' => $isCreate ? [] : self::history($p, $apps),
            'amount' => $amount,
            'applied' => $applied,
            'unapplied' => $unapplied,
        ];
    }

    /**
     * Archivos de Finanzas ligados al pago: los suyos (attachable payment) y los comprobantes que CxC / CxP guardaron
     * con payment_id = este pago (Registrar cobro / Registrar pago). Solo los que el usuario puede ver.
     */
    public static function files(Payment $p): array
    {
        $user = auth()->user();
        $atts = FinanceAttachment::with(['payment:id,number', 'uploadedBy'])
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('attachable_type', 'payment')->where('attachable_id', $p->id))->orWhere('payment_id', $p->id))
            ->orderByDesc('id')->get()
            ->filter(fn ($a) => FinanceAttachmentService::can($user, $a, 'view'))
            ->unique(fn ($a) => $a->attachable_type === 'payment' ? 'p' . $a->id : $a->path)
            ->values();
        $rows = FinanceAttachmentService::rows($atts);
        foreach ($rows as $i => $r) {
            $a = $atts[$i];
            $rows[$i]['source'] = $a->attachable_type === 'payment' ? 'Pago' : (($a->attachable()?->number) ?: ucfirst($a->attachable_type));
            $rows[$i]['can_delete'] = $a->attachable_type === 'payment' && FinanceAttachmentService::can($user, $a, 'edit');
        }

        return $rows;
    }

    /** Historial «Desde Auditoría»: system_logs del pago + sus aplicaciones. Del más reciente al más antiguo. */
    private static function history(Payment $p, $apps): array
    {
        $items = [];
        $name = fn (?User $u) => $u ? trim($u->first_name . ' ' . $u->last_name) : 'Sistema';
        $logs = SystemLog::with('performedBy:id,first_name,last_name')->where('entity_type', 'payment')->where('entity_id', $p->id)
            ->orderByDesc('id')->limit(200)->get();
        foreach ($logs as $log) {
            $new = is_array($log->new_value) ? $log->new_value : [];
            $what = null;
            if ($log->action === 'created') {
                $what = 'Pago registrado';
            } elseif ($log->action === 'updated') {
                $s = $new['status'] ?? null;
                $what = match ($s) {
                    'conciliado' => 'Concilió el pago',
                    'cancelado' => 'Canceló el pago (se desaplicó de sus documentos)',
                    'aplicado' => array_key_exists('reconciled_at', $new) ? 'Quitó la conciliación' : 'Pasó a «Aplicado»',
                    'pendiente' => array_key_exists('reconciled_at', $new) ? 'Quitó la conciliación' : 'Pasó a «Pendiente» (sin aplicaciones)',
                    default => ($f = array_keys(array_intersect_key($new, self::FIELD_LABELS))) ? 'Editó: ' . implode(', ', array_map(fn ($k) => self::FIELD_LABELS[$k], $f)) : null,
                };
            }
            if ($what) {
                $at = $log->performed_at ?? $log->created_at;
                $items[] = ['ts' => $at ? $at->getTimestamp() : 0, 'id' => $log->id, 'when' => SapDate::dt($at), 'who' => $name($log->performedBy), 'what' => $what];
            }
        }
        if (! $logs->contains(fn ($l) => $l->action === 'created')) {
            $items[] = ['ts' => $p->created_at?->getTimestamp() ?? 0, 'id' => 0, 'when' => SapDate::dt($p->created_at),
                'who' => $p->createdBy ? $name($p->createdBy) : '—', 'what' => 'Pago registrado'];
        }
        foreach ($apps as $a) {
            $doc = $a->document();
            $items[] = ['ts' => $a->created_at?->getTimestamp() ?? 0, 'id' => 100000000 + $a->id, 'when' => SapDate::dt($a->created_at), 'who' => '—',
                'what' => 'Aplicado a ' . ($doc?->number ?: 'un documento') . ' por ' . self::money($a->amount_applied) . ' ' . ($doc?->currency ?: '')];
        }
        usort($items, fn ($x, $y) => [$y['ts'], $y['id']] <=> [$x['ts'], $x['id']]);

        return array_map(fn ($i) => ['when' => $i['when'], 'who' => $i['who'], 'what' => $i['what']], $items);
    }
}
