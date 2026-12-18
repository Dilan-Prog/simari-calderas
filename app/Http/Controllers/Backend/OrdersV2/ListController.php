<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Services\Orders\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Requisiciones v2 (antes Pedidos) — Vista general («Índice de requisiciones», VentasCRM-sales-orders.dc.html).
 * Las requisiciones solo nacen de una cotización aceptada: aquí no se crean ni se editan.
 *
 * GET index → pantalla (admin.orders-v2.index, $config = window.QV2_ORDERS_LIST);
 * GET data  → {rows, total, page, last_page, totals, kpis}. Filtros: q, status (uno o varios; «borrador» =
 * is_draft), kpi (misma clave que kpis), period (today|7d|30d|month), customer_id, quote_id, cf[col]=texto,
 * sort_col/sort_dir, page/per_page.
 */
class ListController extends Controller
{
    private const SORTABLE = [
        'order_number' => 'order_number', 'status' => 'status', 'created_at' => 'created_at',
        'delivery_date' => 'delivery_date', 'created_by' => 'created_by_user_id',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $config = [
            'urls' => [
                'data' => route('admin.orders-v2.data'),
                'quotes' => Route::has('admin.quotes-v2.index') ? route('admin.quotes-v2.index') : null,
                'approve' => route('admin.orders-v2.approve-many'),
                'purchaseOrder' => Route::has('admin.orders-v2.po.create') ? route('admin.orders-v2.po.create', ['order' => '__ID__']) : null,
                'purchaseOrderShow' => Route::has('admin.purchase-orders.show') ? route('admin.purchase-orders.show', ['id' => '__ID__']) : null,
                'show' => route('admin.orders-v2.show', ['order' => '__ID__']),
                'status' => route('admin.orders-v2.status', ['order' => '__ID__']),
                'f4' => route('admin.orders-v2.f4', ['entity' => '__ENTITY__']),
                'classic' => route('admin.sales-orders.index', ['clasica' => 1]),
                'tableExport' => Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null,
            ],
            'can' => [
                'edit' => $user->hasPermission('sales-orders', 'edit'),
                'purchase' => $user->hasPermission('purchase-orders', 'create'),
            ],
            'statuses' => OrderPresenter::statuses(),
            'kpis' => $this->kpis(),
            'query' => $request->only(['q', 'status', 'period', 'kpi']),
        ];

        return view('admin.orders-v2.index', ['config' => $config]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->filtered($request);

        $sortCol = self::SORTABLE[$request->input('sort_col')] ?? 'created_at';
        $dir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortCol, $dir)->orderBy('id', $dir);

        $perPage = (int) $request->input('per_page', 20);
        $perPage = $perPage <= 0 ? 20 : min($perPage, 1000);
        $page = max(1, (int) $request->input('page', 1));
        $total = (clone $query)->count();

        $orders = $query->with(['customer', 'quote:id,quote_number,currency,tax_rate', 'createdBy:id,first_name,last_name,email', 'customerPurchaseOrder:id,po_number', 'items']
            + (\App\Services\SalesOrderService::hasRequisitionColumns() && \Illuminate\Support\Facades\Schema::hasColumn('purchase_orders', 'sales_order_id') ? ['purchaseOrders:id,sales_order_id,po_number'] : []))
            ->forPage($page, $perPage)->get();
        $legacy = OrderPresenter::legacyPrices($orders);
        $wh = OrderPresenter::warehouses($orders->pluck('warehouse_id')->filter()->unique()->values()->all());
        $rows = $orders->map(fn ($o) => OrderPresenter::row($o, $legacy, $wh))->values();

        return response()->json([
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'totals' => [
                'total' => round((float) $rows->sum(fn ($r) => $r['total'] ?? 0), 2), // de la página mostrada
                'qty_pending' => (int) $rows->sum('qty_pending'),
            ],
            'kpis' => $this->kpis(),
            'system_total' => SalesOrder::count(),
        ]);
    }

    private function filtered(Request $request)
    {
        $query = SalesOrder::query();

        if ($q = trim((string) $request->input('q', ''))) {
            $like = '%' . addcslashes($q, '\%_') . '%';
            $query->where(function ($w) use ($like) {
                $w->where('order_number', 'like', $like)
                    ->orWhereHas('quote', fn ($x) => $x->where('quote_number', 'like', $like))
                    ->orWhereHas('customer', fn ($c) => $c->where('company', 'like', $like)
                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]))
                    ->orWhereHas('customerPurchaseOrder', fn ($p) => $p->where('po_number', 'like', $like));
                if (\App\Services\SalesOrderService::hasRequisitionColumns() && \Illuminate\Support\Facades\Schema::hasColumn('purchase_orders', 'sales_order_id')) {
                    $w->orWhereHas('purchaseOrders', fn ($p) => $p->where('po_number', 'like', $like));
                }
            });
        }
        if ($status = $request->input('status')) {
            $this->statusFilter($query, (array) $status);
        }
        if ($kpi = $request->input('kpi')) {
            $this->kpiFilter($query, (string) $kpi);
        }
        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->input('customer_id'));
        }
        if ($request->filled('quote_id')) {
            $query->where('quote_id', (int) $request->input('quote_id'));
        }
        $period = $request->input('period');
        if ($period === 'today') {
            $query->whereDate('created_at', today());
        } elseif ($period === '7d') {
            $query->where('created_at', '>=', now()->subDays(7)->startOfDay());
        } elseif ($period === '30d') {
            $query->where('created_at', '>=', now()->subDays(30)->startOfDay());
        } elseif ($period === 'month') {
            $query->where('created_at', '>=', now()->startOfMonth());
        }

        foreach ((array) $request->input('cf', []) as $key => $expr) {
            $expr = trim((string) $expr);
            if ($expr === '') {
                continue;
            }
            $like = '%' . addcslashes($expr, '\%_') . '%';
            match ($key) {
                'order_number' => $query->where('order_number', 'like', $like),
                'customer' => $query->whereHas('customer', fn ($c) => $c->where('company', 'like', $like)->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like])),
                'quote' => $query->whereHas('quote', fn ($x) => $x->where('quote_number', 'like', $like)),
                'po_number' => $query->whereHas('customerPurchaseOrder', fn ($p) => $p->where('po_number', 'like', $like)),
                'purchase_order' => $query->whereHas('purchaseOrders', fn ($p) => $p->where('po_number', 'like', $like)),
                'status' => $this->statusFilter($query, collect(OrderPresenter::STATUS)->filter(fn ($v, $k) => str_contains(mb_strtolower($v[0]), mb_strtolower($expr)) || $k === $expr)->keys()->all() ?: ['__none__']),
                'created_by' => $query->whereHas('createdBy', fn ($u) => $u->whereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like])),
                default => null,
            };
        }

        return $query;
    }

    /** Estado mostrado → condición SQL («borrador» = is_draft; los demás excluyen borradores salvo cancelado). */
    private function statusFilter($query, array $statuses): void
    {
        $query->where(function ($w) use ($statuses) {
            foreach ($statuses as $s) {
                if ($s === 'borrador') {
                    $w->orWhere(fn ($x) => $x->where('is_draft', true)->where('status', '<>', 'cancelado'));
                } elseif ($s === 'cancelado') {
                    $w->orWhere('status', 'cancelado');
                } else {
                    $w->orWhere(fn ($x) => $x->whereIn('status', OrderPresenter::storedStatuses($s))->where('is_draft', false));
                }
            }
        });
    }

    private function kpiFilter($query, string $kpi): void
    {
        if (isset(OrderPresenter::STATUS[$kpi])) {
            $this->statusFilter($query, [$kpi]);
        } elseif ($kpi === 'por_entregar') {
            $this->statusFilter($query, ['en_orden_compra', 'parcialmente_entregado']);
        } elseif ($kpi === 'atrasados') {
            $query->where('status', '<>', 'cancelado')->where('is_draft', false)
                ->whereHas('items', fn ($i) => $i->whereColumn('quantity_delivered', '<', 'quantity_ordered')
                    ->whereRaw('COALESCE(sales_order_items.delivery_date, sales_orders.delivery_date) < ?', [today()->toDateString()]));
        }
    }

    /**
     * Indicadores: conteo por estado mostrado, «por entregar» (en orden de compra + entregada parcialmente) y
     * «atrasados» (con alguna posición pendiente cuya fecha de entrega —la de la posición o la general— ya pasó).
     */
    public function kpis(): array
    {
        $out = ['total' => SalesOrder::count()];
        foreach (array_keys(OrderPresenter::STATUS) as $k) {
            $q = SalesOrder::query();
            $this->statusFilter($q, [$k]);
            $out[$k] = $q->count();
        }
        $q = SalesOrder::query();
        $this->kpiFilter($q, 'por_entregar');
        $out['por_entregar'] = $q->count();
        $q = SalesOrder::query();
        $this->kpiFilter($q, 'atrasados');
        $out['atrasados'] = $q->count();

        return $out;
    }

    /**
     * «Aprobar (n)»: POST {ids:[…]} → aprueba las que están en Revisión y omite las demás con su motivo.
     * {ok, approved:[{id, order_number}], skipped:[{id, order_number, reason}], message}
     */
    public function approveMany(Request $request, \App\Services\SalesOrderService $orders): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']], [
            'ids.required' => 'Marca una o varias requisiciones para aprobar.',
        ]);
        $res = $orders->approveMany($data['ids']);
        $n = count($res['approved']);
        $k = count($res['skipped']);
        $why = collect($res['skipped'])->groupBy('reason')->map(fn ($g, $r) => ($k > 1 && collect($res['skipped'])->pluck('reason')->unique()->count() > 1 ? $g->count() . ' ' : '') . $r)->values()->implode(', ');
        $msg = $n . ($n === 1 ? ' aprobada' : ' aprobadas') . ($k ? ', ' . $k . ($k === 1 ? ' omitida' : ' omitidas') . ' (' . $why . ')' : '') . '.';

        return response()->json([
            'ok' => true,
            'approved' => collect($res['approved'])->map(fn ($o) => ['id' => $o->id, 'order_number' => $o->order_number])->values(),
            'skipped' => $res['skipped'],
            'message' => $msg,
            'tone' => $n ? 'ok' : 'warn',
        ]);
    }
}
