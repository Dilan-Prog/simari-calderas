<?php

namespace App\Services\Quotes;

use App\Models\Quote;
use App\Support\QuoteCatalogs;
use App\Support\SapDate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Cotizaciones v2 · Vista general — panel lateral «Flujo de documentos» de la fila activa:
 * Cotización → Requisición → Orden de compra → Entrega → Cuenta por cobrar / Factura, cada eslabón con liga.
 * Lee las tablas reales (sales_orders.quote_id, purchase_orders.sales_order_id, sales_order_deliveries,
 * receivables.source_*, finance_cfdis) para no depender de que todo pase por document_links.
 */
class QuoteFlowPanel
{
    public static function build(Quote $q): array
    {
        [$ql, $qt] = QuoteCatalogs::statusChip($q->status);
        $steps = [[
            'key' => 'quote', 'label' => 'Cotización',
            'nodes' => [self::node($q->quote_number, $ql, $qt, self::url('admin.quotes-v2.show', $q->id), SapDate::d($q->created_at), true)],
        ]];

        $orders = Schema::hasTable('sales_orders')
            ? \App\Models\SalesOrder::where('quote_id', $q->id)->orderBy('id')->get()
            : collect();
        $steps[] = ['key' => 'order', 'label' => 'Requisición', 'empty' => self::orderHint($q), 'nodes' => $orders->map(function ($o) {
            [$l, $t] = QuoteV2Presenter::orderStatusChip((string) $o->status);

            return self::node($o->order_number, $l, $t, self::url('admin.orders-v2.show', $o->id), SapDate::d($o->created_at));
        })->values()->all()];

        $ids = $orders->pluck('id')->all();
        $orderStatus = $orders->pluck('status', 'id')->all();

        $pos = collect();
        if ($ids && Schema::hasTable('purchase_orders') && Schema::hasColumn('purchase_orders', 'sales_order_id')) {
            $pos = \App\Models\PurchaseOrder::whereIn('sales_order_id', $ids)->orderBy('id')->get();
        }
        $steps[] = ['key' => 'po', 'label' => 'Orden de compra', 'empty' => $ids ? 'Sin orden de compra' : '—', 'nodes' => $pos->map(function ($p) use ($orderStatus) {
            // Mismo catálogo que la pestaña «Órdenes de compra» de la requisición.
            [$label, $tone] = \App\Services\Orders\OrderPresenter::poStatus($p->status, $orderStatus[$p->sales_order_id] ?? null);

            return self::node($p->po_number, $label, $tone,
                self::url('admin.orders-v2.show', $p->sales_order_id, ['tab' => 'ordenes']), SapDate::d($p->order_date ?? $p->created_at));
        })->values()->all()];

        $ents = [];
        if ($ids && Schema::hasTable('sales_order_deliveries')) {
            $rows = \App\Models\SalesOrderDelivery::query()
                ->join('sales_order_items', 'sales_order_items.id', '=', 'sales_order_deliveries.sales_order_item_id')
                ->whereIn('sales_order_items.sales_order_id', $ids)
                ->orderBy('sales_order_deliveries.id')
                ->get(['sales_order_deliveries.*', 'sales_order_items.sales_order_id as so_id']);
            foreach ($rows->groupBy(fn ($d) => $d->delivery_number ?: ('ENT#' . $d->id)) as $num => $g) {
                $f = $g->first();
                $pz = (float) $g->sum('quantity');
                $ents[] = self::node((string) $num, 'Entregada', 'ok', self::url('admin.orders-v2.show', $f->so_id, ['tab' => 'entregas']),
                    SapDate::d($f->delivered_on) . ' · ' . rtrim(rtrim(number_format($pz, 2, '.', ''), '0'), '.') . ' pzas');
            }
        }
        $steps[] = ['key' => 'delivery', 'label' => 'Entrega', 'empty' => $ids ? 'Sin entregas' : '—', 'nodes' => $ents];

        $cxc = [];
        if (Schema::hasTable('receivables')) {
            $recs = \App\Models\Receivable::query()
                ->where(function ($w) use ($q, $ids) {
                    $w->where(fn ($x) => $x->where('source_type', 'quote')->where('source_id', $q->id));
                    if ($ids) {
                        $w->orWhere(fn ($x) => $x->where('source_type', 'sales_order')->whereIn('source_id', $ids));
                    }
                })->orderBy('id')->get();
            foreach ($recs as $r) {
                $cfdi = Schema::hasTable('finance_cfdis') ? \App\Models\FinanceCfdi::for('receivable', (int) $r->id) : null;
                // Mismo catálogo que Cuentas por cobrar v2.
                [$label, $tone] = \App\Services\Finance\ReceivableV2Data::STATUS[$r->status] ?? [ucfirst((string) $r->status ?: 'pendiente'), 'neu'];
                $sub = $cfdi ? 'Factura ' . trim(($cfdi->series ?? '') . '-' . ($cfdi->folio ?? ''), '-') : 'Sin factura';
                $cxc[] = self::node($r->number, $label, $tone,
                    self::url('admin.receivables-v2.show', $r->id) ?? self::url('admin.receivables.show', $r->id), $sub);
            }
        }
        $steps[] = ['key' => 'receivable', 'label' => 'Factura / CxC', 'empty' => 'Sin cuenta por cobrar', 'nodes' => $cxc];

        return ['id' => $q->id, 'number' => $q->quote_number, 'steps' => $steps];
    }

    private static function orderHint(Quote $q): string
    {
        return $q->status === 'accepted' ? 'Sin requisición (sin partidas de producto)' : 'Se genera al aceptar';
    }

    private static function node(?string $number, ?string $status, string $tone, ?string $url, ?string $sub = null, bool $current = false): array
    {
        return ['number' => $number ?: '—', 'status' => $status, 'tone' => $tone, 'url' => $url, 'sub' => $sub, 'current' => $current];
    }

    private static function url(string $name, $id, array $query = []): ?string
    {
        return Route::has($name) ? route($name, $id) . ($query ? '?' . http_build_query($query) : '') : null;
    }
}
