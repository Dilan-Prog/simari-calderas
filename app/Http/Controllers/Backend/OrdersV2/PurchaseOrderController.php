<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Services\Orders\OrderPresenter;
use App\Services\Orders\RequisitionPurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * «Crear orden de compra» desde la requisición (OrdenCompra-crear.dc.html). Solo con la requisición Aprobada
 * (o En orden de compra con pendiente). Vista: admin.orders-v2.oc.create · JS: js/admin/sap/orders-oc.js.
 */
class PurchaseOrderController extends Controller
{
    public function __construct(private RequisitionPurchaseService $svc)
    {
    }

    public function create(Request $request, SalesOrder $order)
    {
        $pending = $this->svc->pendingToOrder($order);
        if (! $this->svc->canCreate($order, $pending)) {
            $st = OrderPresenter::statusChip(OrderPresenter::displayStatus($order))[0];
            $msg = "Solo se crea la orden de compra de una requisición Aprobada ({$order->order_number} está en {$st}).";

            return redirect()->route('admin.orders-v2.show', $order)->with('error', $msg)->with('status', $msg);
        }

        return view('admin.orders-v2.oc.create', ['oc' => $this->page($order, $pending)]);
    }

    public function store(Request $request, SalesOrder $order): JsonResponse
    {
        try {
            $po = $this->svc->create($order, $request->all(), $request->user());
        } catch (ValidationException $e) {
            return response()->json(['message' => 'No se guardó. Revisa los campos marcados.', 'errors' => $e->errors()], 422);
        }
        $supplier = $po->supplier ? $po->supplier->company_name : '';

        return response()->json([
            'ok' => true,
            'id' => $po->id,
            'po_number' => $po->po_number,
            'url_po' => Route::has('admin.purchase-orders.show') ? route('admin.purchase-orders.show', $po->id) : null,
            'url_order' => route('admin.orders-v2.show', $order->id),
            'message' => "Orden de compra {$po->po_number} guardada (Pendiente)" . ($supplier !== '' ? " con {$supplier}" : '')
                . " · la requisición {$order->order_number} pasa a «En orden de compra».",
        ]);
    }

    /** Datos de la pantalla (cabecera, posiciones y ayudas F4). */
    private function page(SalesOrder $o, array $pending): array
    {
        $o->loadMissing(['quote', 'customer']);
        $display = OrderPresenter::displayStatus($o);
        [$stLabel, $stTone] = OrderPresenter::statusChip($display);

        $rows = array_values(array_filter($pending, fn ($r) => ! $r['is_service']));
        $services = array_values(array_filter($pending, fn ($r) => $r['is_service']));
        $productIds = array_values(array_unique(array_filter(array_column($rows, 'product_id'))));

        // Costo por proveedor: product_id → {supplier_id → cost}; y tiempo de entrega por proveedor.
        $costs = [];
        $lead = [];
        $carries = [];
        if ($productIds && Schema::hasTable('suppliers_products')) {
            foreach (DB::table('suppliers_products')->whereIn('product_id', $productIds)->get(['supplier_id', 'product_id', 'cost', 'lead_time_days']) as $sp) {
                if ($sp->cost !== null) {
                    $costs[(int) $sp->product_id][(int) $sp->supplier_id] = (float) $sp->cost;
                }
                $carries[(int) $sp->supplier_id][(int) $sp->product_id] = true;
                if ($sp->lead_time_days !== null) {
                    $lead[(int) $sp->supplier_id] = max($lead[(int) $sp->supplier_id] ?? 0, (int) $sp->lead_time_days);
                }
            }
        }

        $suppliers = [];
        $nRows = count($rows);
        $q = DB::table('suppliers')->orderBy('company_name');
        if (Schema::hasColumn('suppliers', 'status')) {
            $q->where(fn ($w) => $w->whereNull('status')->orWhereNotIn('status', ['inactive', 'inactivo']));
        }
        foreach ($q->get(['id', 'company_name', 'contact_name', 'payment_terms']) as $s) {
            $n = 0;
            foreach ($rows as $r) {
                if ($r['product_id'] && isset($carries[(int) $s->id][$r['product_id']])) {
                    $n++;
                }
            }
            $suppliers[] = [
                'id' => (int) $s->id, 'name' => (string) $s->company_name, 'contact' => (string) ($s->contact_name ?? ''),
                'terms' => (string) ($s->payment_terms ?? ''),
                'carries' => $n, 'supplies' => $n ? ($n . ' de ' . $nRows . ($nRows === 1 ? ' posición' : ' posiciones')) : '',
                'lead' => isset($lead[(int) $s->id]) ? $lead[(int) $s->id] . ' días' : '',
            ];
        }
        // Primero los que surten más posiciones de la requisición.
        usort($suppliers, fn ($a, $b) => [$b['carries'], $a['name']] <=> [$a['carries'], $b['name']]);

        $wh = OrderPresenter::warehouses($o->warehouse_id ? [(int) $o->warehouse_id] : []);
        $locations = Schema::hasTable('warehouses') && Schema::hasColumn('warehouses', 'location')
            ? DB::table('warehouses')->whereIn('id', array_keys($wh) ?: [0])->pluck('location', 'id')->all() : [];
        $warehouses = array_values(array_map(fn ($w) => [
            'id' => $w['id'], 'code' => $w['code'], 'name' => $w['name'], 'location' => (string) ($locations[$w['id']] ?? ''),
            'use' => (int) $o->warehouse_id === $w['id'] ? 'Almacén de la requisición' : '',
        ], $wh));

        $pay = [];
        foreach (RequisitionPurchaseService::PAYMENT_TERMS as $k => [$label, $type]) {
            $pay[] = ['id' => $k, 'name' => $label, 'type' => $type];
        }

        $currency = $o->currency ?: 'MXN';
        $currencyName = ['MXN' => 'Peso mexicano', 'USD' => 'Dólar estadounidense', 'EUR' => 'Euro'][$currency] ?? $currency;
        $quote = $o->quote;
        $quoteHref = null;
        if ($quote) {
            $quoteHref = \App\Support\SapQuotesUi::enabled(auth()->user()) && Route::has('admin.quotes-v2.show')
                ? route('admin.quotes-v2.show', $quote->id) : (Route::has('admin.quotes.show') ? route('admin.quotes.show', $quote->id) : null);
        }
        $quoteSt = $quote ? (['accepted' => 'Aceptada', 'sent' => 'Enviada', 'draft' => 'Borrador', 'rejected' => 'Rechazada', 'expired' => 'Vencida'][$quote->status] ?? (string) $quote->status) : null;

        $svcNote = '';
        if ($services) {
            $parts = array_map(fn ($s) => 'Pos. ' . $s['pos'] . ' «' . $s['name'] . '»', $services);
            $svcNote = implode(', ', $parts) . (count($services) === 1 ? ' es servicio: no se compra.' : ' son servicios: no se compran.');
        }

        return [
            'order' => [
                'id' => $o->id, 'number' => $o->order_number, 'status' => $stLabel, 'tone' => $stTone,
                'customer' => OrderPresenter::customerName($o->customer),
                'quote' => $quote ? ['number' => $quote->quote_number, 'href' => $quoteHref, 'status' => $quoteSt] : null,
                'committed' => $o->delivery_date ? \App\Support\SapDate::d($o->delivery_date) : null,
                'currency' => $currency, 'currencyText' => $currency . ' · ' . $currencyName,
                'warehouse_id' => $o->warehouse_id && isset($wh[(int) $o->warehouse_id]) ? (int) $o->warehouse_id : null,
            ],
            'folio' => PurchaseOrder::generatePoNumber(),
            'today' => today()->toDateString(),
            'todayText' => \App\Support\SapDate::d(today()),
            'dateDefault' => \App\Support\SapDate::d(today()->addDays(7)),
            'rows' => array_map(fn ($r) => [
                'id' => $r['id'], 'pos' => $r['pos'], 'product_id' => $r['product_id'], 'sku' => $r['sku'], 'name' => $r['name'],
                'unit' => $r['unit'] ?: 'PZA', 'required' => $r['required'], 'ordered' => $r['ordered'], 'pending' => $r['pending'],
                // Precio propuesto: costo del producto, o el precio de la línea de la requisición. El del proveedor lo pone el JS.
                'price' => round((float) (($r['product_cost'] ?? 0) > 0 ? $r['product_cost'] : ($r['unit_price'] ?? 0)), 2),
            ], $rows),
            'svcNote' => $svcNote,
            'suppliers' => $suppliers,
            'supplierCosts' => (object) array_map(fn ($m) => (object) $m, $costs),
            'warehouses' => $warehouses,
            'payTerms' => $pay,
            'taxRate' => RequisitionPurchaseService::TAX_RATE,
            'urls' => [
                'store' => route('admin.orders-v2.po.store', $o->id),
                'order' => route('admin.orders-v2.show', $o->id),
                'index' => Route::has('admin.orders-v2.index') ? route('admin.orders-v2.index') : null,
                'poIndex' => Route::has('admin.purchase-orders.index') ? route('admin.purchase-orders.index') : null,
            ],
        ];
    }
}
