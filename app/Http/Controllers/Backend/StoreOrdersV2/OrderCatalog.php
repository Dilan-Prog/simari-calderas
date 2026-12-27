<?php

namespace App\Http\Controllers\Backend\StoreOrdersV2;

use App\Models\StoreOrder;
use App\Services\StoreOrderMailService;
use App\Services\StoreOrders\StoreOrderStatusService;
use App\Support\LogisticsV2\Grid;
use App\Support\ProductReviews;
use App\Support\SapDate;
use App\Support\StoreOrderStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Órdenes v2 — datos compartidos por la hoja, la ficha y Exportar (Ecommerce-orders.dc.html): filas, filtros (Buscar,
 * Estatus, Creada desde / hasta, Tipo de cliente), indicadores, tonos y opciones del diálogo «Cambiar estatus».
 */
class OrderCatalog
{
    /** Tono de la píldora de estatus del diseño (OR_ST). */
    public const TONES = [
        'pendiente_pago' => 'neu', 'pagado' => 'info', 'en_preparacion' => 'warn', 'enviado' => 'brand',
        'entregado' => 'ok', 'pago_parcial' => 'warn', 'cancelado' => 'bad', 'reembolsado' => 'info',
    ];

    /** Texto del estatus en el diálogo (OV_ST). */
    private const HELP = [
        'enviado' => 'Entregada a paquetería.',
        'pago_parcial' => 'Uno de los dos cobros de Mercado Pago fue aprobado; falta el otro.',
        'cancelado' => 'Cancelada por el cliente o por el equipo.',
    ];

    /** Evento de correo que dispara cada estatus (StoreOrderMailService). */
    private const EVENTS = ['pagado' => 'paid', 'enviado' => 'shipped', 'entregado' => 'delivered', 'cancelado' => 'cancelled'];

    public static function label(?string $status): string
    {
        return StoreOrderStatusService::label((string) $status);
    }

    public static function statusOptions(): array
    {
        return array_map(fn ($k) => ['value' => $k, 'label' => self::label($k), 'tone' => self::TONES[$k] ?? 'neu'], array_keys(StoreOrderStatus::META));
    }

    /** Configuración del diálogo «Cambiar estatus» (js/admin/sap/store-orders.js), igual en la hoja y en la ficha. */
    public static function dialogConfig(): array
    {
        $mail = app(StoreOrderMailService::class);
        $mails = [];
        foreach (self::EVENTS as $status => $event) {
            if ($mail->enabled() && $mail->eventSettings($event)['enabled']) {
                $mails[] = $status;
            }
        }

        return [
            'dialog' => 'storeOrderStatus',
            'url' => route('admin.store-orders-v2.status'),
            'options' => array_map(fn ($k) => [
                'value' => $k, 'label' => self::label($k), 'color' => StoreOrderStatus::META[$k]['color'],
                'desc' => self::HELP[$k] ?? StoreOrderStatus::META[$k]['description'],
            ], array_keys(StoreOrderStatus::META)),
            'flow' => StoreOrderStatus::FLOW,
            'motivos' => collect(StoreOrderStatus::MOTIVOS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all(),
            'mails' => $mails, // estatus que mandan correo al cliente
        ];
    }

    public static function query()
    {
        return StoreOrder::query()->with(['paymentMethod', 'payments', 'shipment'])->withCount('items');
    }

    public static function next(StoreOrder $o): array
    {
        return array_values(StoreOrderStatus::allowedTransitions($o->status));
    }

    /** Dinero ya cobrado: se avisa al cancelar, porque el sistema no lo devuelve solo. */
    public static function charged(StoreOrder $o): bool
    {
        return in_array($o->status, StoreOrderStatusService::PAGADAS, true)
            || $o->status === 'pago_parcial'
            || $o->payments->contains(fn ($p) => $p->status === 'approved');
    }

    /** Avisos al cancelar (M.eliminar.deps del diseño, con los datos reales de la orden). */
    public static function cancelNotes(StoreOrder $o): array
    {
        $out = [];
        if (self::charged($o)) {
            $approved = (float) $o->payments->where('status', 'approved')->sum('amount');
            $out[] = 'Cobro aprobado de ' . Grid::money($approved ?: $o->total) . ' (' . ($o->paymentMethod?->name ?? 'sin método') . '): cancelar no devuelve el dinero. Devuélvelo tú y después pasa la orden a «Reembolsado».';
        } elseif ($o->isAwaitingPayment()) {
            $out[] = 'El cliente tiene un pago en proceso en Mercado Pago: si se aprueba después, habrá que devolvérselo.';
        }
        if ($o->shipment && $o->shipment->status !== 'entregado') {
            $out[] = 'Tiene un envío registrado (guía ' . $o->shipment->guia . '): no se cancela solo.';
        }

        return $out;
    }

    public static function row(StoreOrder $o, array $can): array
    {
        $show = route('admin.store-orders-v2.show', $o->id);

        return [
            'id' => $o->id,
            'name' => $o->order_number,
            'sku' => $o->order_number,
            'folio' => $o->order_number,
            'client' => $o->contact_name,
            'acct' => $o->customer_id ? 'cuenta' : 'invitado',
            'acct_label' => $o->customer_id ? 'Cuenta' : 'Invitado',
            'acct_tone' => $o->customer_id ? 'info' : 'neu',
            'total' => (float) $o->total,
            'pay' => $o->paymentMethod?->name ?? '—',
            'status' => $o->status,
            'status_label' => self::label($o->status),
            'status_tone' => self::TONES[$o->status] ?? 'neu',
            'date' => SapDate::dt($o->created_at),
            'email' => $o->contact_email,
            'phone' => $o->contact_phone,
            'items' => (int) $o->items_count,
            'url' => $show,
            'next' => self::next($o),
            'cancel_notes' => self::cancelNotes($o),
            'row_class' => in_array($o->status, ['cancelado', 'reembolsado'], true) ? 'lgx-row-off' : '',
            'menu' => self::menu($o, $show, $can),
            '_search' => implode(' ', [$o->order_number, $o->contact_name, $o->contact_email, $o->contact_phone]),
            '_date' => $o->created_at?->format('Y-m-d H:i:s'),
            '_day' => $o->created_at?->format('Y-m-d'),
        ];
    }

    private static function menu(StoreOrder $o, string $show, array $can): array
    {
        $next = self::next($o);
        $m = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
        if ($can['edit']) {
            $m[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
            $m[] = ['id' => 'status', 'label' => 'Cambiar estatus', 'action' => 'status', 'disabled' => $next ? null : 'Esta orden ya no cambia de estatus'];
        }
        $m[] = ['id' => '-'];
        $cert = $o->requires_invoice && $o->tax_certificate_path;
        $m[] = ['id' => 'tax', 'label' => 'Ver constancia fiscal', 'url' => $cert ? route('admin.orders.tax-certificate', $o->id) : null, 'blank' => true,
            'disabled' => $cert ? null : 'El cliente no subió constancia fiscal'];
        $m[] = ['id' => 'client', 'label' => 'Ver ficha de cliente', 'url' => $o->customer_id ? route('admin.clients.information', $o->customer_id) : null,
            'disabled' => $o->customer_id ? null : 'Compró como invitado: no tiene ficha'];
        $m[] = ['id' => 'mails', 'label' => 'Reenviar correo al cliente', 'url' => $show . '?tab=correos'];
        if ($can['edit']) {
            $m[] = ['id' => '-'];
            $m[] = ['id' => 'cancel', 'label' => 'Cancelar orden', 'action' => 'status', 'to' => 'cancelado', 'danger' => true,
                'disabled' => in_array('cancelado', $next, true) ? null : 'En «' . self::label($o->status) . '» ya no se puede cancelar'];
        }

        return $m;
    }

    /** Filas con los filtros de campo (también lo usa Exportar «filtrados»), de la más nueva a la más vieja. */
    public static function filteredRows(Request $request): Collection
    {
        $can = ['edit' => Grid::can('orders', 'edit')];
        $f = self::fieldFilters($request);
        $rows = Grid::search(self::query()->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn ($o) => self::row($o, $can)), $f['q'] ?? '');
        $est = $f['est'] ?? '';
        if ($est === 'pagadas') {
            $rows = $rows->whereIn('status', StoreOrderStatusService::PAGADAS);
        } elseif (isset(StoreOrderStatus::META[$est])) {
            $rows = $rows->where('status', $est);
        }
        if (in_array($f['acct'] ?? '', ['cuenta', 'invitado'], true)) {
            $rows = $rows->where('acct', $f['acct']);
        }
        if ($from = SapDate::parse($f['from'] ?? '')) {
            $rows = $rows->filter(fn ($r) => $r['_day'] >= $from);
        }
        if ($to = SapDate::parse($f['to'] ?? '')) {
            $rows = $rows->filter(fn ($r) => $r['_day'] <= $to);
        }

        return $rows->values();
    }

    public static function fieldFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'est', 'from', 'to', 'acct']), fn ($v) => is_scalar($v) && $v !== '');
    }

    public static function kpis(): array
    {
        $by = StoreOrder::selectRaw('status, count(*) as c, sum(total) as s')->groupBy('status')->get()->toBase()->keyBy('status');
        $kpi = function (string $key, string $label, ?array $statuses, string $color, array $filter) use ($by) {
            $set = $statuses === null ? $by : $by->only($statuses);

            return ['key' => $key, 'label' => $label, 'value' => number_format((int) $set->sum('c')), 'desc' => Grid::money($set->sum('s')) . ' MXN',
                'color' => $color, 'filter' => $filter ?: new \stdClass()];
        };

        return [
            $kpi('total', 'Total de órdenes', null, '#c2410c', []),
            $kpi('pendientes', 'Pendientes de pago', ['pendiente_pago'], '#4b5563', ['est' => 'pendiente_pago']),
            $kpi('pagadas', 'Pagadas', StoreOrderStatusService::PAGADAS, '#1d4ed8', ['est' => 'pagadas']),
            $kpi('canceladas', 'Canceladas', ['cancelado'], '#b91c1c', ['est' => 'cancelado']),
        ];
    }

    public static function reviewUrl(StoreOrder $o): ?string
    {
        return ProductReviews::supported() && Grid::can('orders', 'edit') ? route('admin.product-reviews.request.prepare', ['store', $o->id]) : null;
    }
}
