<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Backend\QuotesV2\ValueHelpController as QuotesValueHelp;
use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Services\Orders\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ayudas F4 de Pedidos v2 (mismo formato que Cotizaciones v2 para SAP.f4: {columns, rows, meta}).
 *  - quotes: cotizaciones ACEPTADAS; las que ya tienen pedido van con inactive:true y la nota «Ya tiene el pedido …».
 *  - customers, contacts (?customer_id=), warehouses: las de Cotizaciones v2.
 *  - materials: las de Cotizaciones v2, solo productos (un pedido no lleva páginas de servicio).
 *  - purchase-orders (?customer_id=): órdenes de compra que subió el cliente (customer_purchase_orders).
 *  - units: unidades usadas en el catálogo de productos.
 *  - technicians (?date=, ?quote_id=): la de Cotizaciones v2 (técnicos con disponibilidad del día y servicios de la semana).
 */
class ValueHelpController extends Controller
{
    public const ENTITIES = ['quotes', 'customers', 'contacts', 'materials', 'warehouses', 'purchase-orders', 'units', 'technicians'];

    public function index(Request $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, self::ENTITIES, true), 404);

        if (in_array($entity, ['customers', 'contacts', 'warehouses', 'materials', 'technicians'], true)) {
            $res = app(QuotesValueHelp::class)->index($request, $entity);
            if ($entity !== 'materials') {
                return $res;
            }
            $data = $res->getData(true);
            $data['rows'] = array_values(array_filter($data['rows'], fn ($r) => ($r['kind'] ?? 'producto') === 'producto'));
            $data['columns'] = array_values(array_filter($data['columns'], fn ($c) => $c['key'] !== 'type'));

            return response()->json($data);
        }

        $data = match ($entity) {
            'quotes' => $this->quotes($request),
            'purchase-orders' => $this->purchaseOrders($request),
            'units' => $this->units(),
        };

        return response()->json($data);
    }

    private function quotes(Request $request): array
    {
        $q = trim((string) $request->input('q', ''));
        $query = Quote::with(['customer:id,company,first_name,last_name', 'salesOrders:id,quote_id,order_number'])
            ->where('status', 'accepted')->latest('accepted_at')->latest('id')->limit(300);
        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->input('customer_id'));
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\%_') . '%';
            $query->where(fn ($w) => $w->where('quote_number', 'like', $like)->orWhere('guest_company', 'like', $like)->orWhere('guest_name', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('company', 'like', $like)->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like])));
        }
        $rows = $query->get()->map(function ($quote) {
            $order = $quote->salesOrders->sortBy('id')->first();
            $customer = OrderPresenter::customerName($quote->customer) ?: ($quote->guest_company ?: $quote->guest_name);

            return [
                'id' => $quote->id,
                'label' => $quote->quote_number . ' · ' . $customer,
                'number' => $quote->quote_number,
                'customer' => $customer,
                'customer_id' => $quote->customer_id,
                'accepted_at' => $quote->accepted_at?->format('Y-m-d'),
                'total' => number_format((float) $quote->total, 2),
                'currency' => $quote->currency ?: 'MXN',
                'order' => $order?->order_number,
                'order_id' => $order?->id,
                'inactive' => $order !== null,
                'note' => $order ? 'Ya tiene la requisición ' . $order->order_number . '.' : null,
                'status' => $order ? 'Con requisición' : 'Sin requisición',
            ];
        })->values();

        return [
            'columns' => [
                ['key' => 'number', 'label' => 'Cotización', 'mono' => true, 'width' => '130px'],
                ['key' => 'customer', 'label' => 'Cliente'],
                ['key' => 'accepted_at', 'label' => 'Aceptada', 'width' => '110px'],
                ['key' => 'total', 'label' => 'Total', 'type' => 'number', 'width' => '120px'],
                ['key' => 'order', 'label' => 'Requisición', 'mono' => true, 'width' => '130px'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '100px'],
            ],
            'rows' => $rows,
            'serverSearch' => true,
            'meta' => ['title' => 'Seleccionar cotización aceptada', 'width' => '960px', 'noun' => ['cotización', 'cotizaciones'],
                'placeholder' => 'Buscar por folio o cliente…', 'empty' => 'No hay cotizaciones aceptadas.'],
        ];
    }

    private function purchaseOrders(Request $request): array
    {
        $rows = [];
        if (Schema::hasTable('customer_purchase_orders')) {
            $query = DB::table('customer_purchase_orders')->orderByDesc('po_date')->orderByDesc('id')->limit(300);
            if ($request->filled('customer_id')) {
                $query->where('customer_id', (int) $request->input('customer_id'));
            }
            $quoteNumbers = DB::table('quotes')->whereIn('id', (clone $query)->pluck('quote_id')->filter()->all() ?: [0])->pluck('quote_number', 'id');
            $rows = $query->get()->map(fn ($p) => [
                'id' => $p->id, 'label' => $p->po_number, 'po_number' => $p->po_number,
                'po_date' => $p->po_date, 'quote' => $p->quote_id ? ($quoteNumbers[$p->quote_id] ?? null) : null,
                'quote_id' => $p->quote_id, 'file' => $p->original_name,
            ])->values()->all();
        }

        return [
            'columns' => [
                ['key' => 'po_number', 'label' => 'OC del cliente', 'mono' => true, 'width' => '140px'],
                ['key' => 'po_date', 'label' => 'Fecha', 'width' => '110px'],
                ['key' => 'quote', 'label' => 'Cotización', 'mono' => true, 'width' => '130px'],
                ['key' => 'file', 'label' => 'Archivo'],
            ],
            'rows' => $rows,
            'meta' => ['title' => 'Seleccionar orden de compra del cliente', 'noun' => ['orden de compra', 'órdenes de compra'],
                'empty' => $request->filled('customer_id') ? 'El cliente no ha subido órdenes de compra.' : 'Elige primero el cliente.'],
        ];
    }

    private function units(): array
    {
        $units = collect(['pieza', 'juego', 'kit', 'caja', 'litro', 'kg', 'metro', 'servicio'])
            ->merge(\App\Support\SapCatalog::stockUnitCodes(true))
            ->merge(DB::table('products')->whereNotNull('stock_unit')->where('stock_unit', '<>', '')->distinct()->pluck('stock_unit'))
            ->map(fn ($u) => trim((string) $u))->filter()->unique()->sort()->values();

        return [
            'columns' => [['key' => 'name', 'label' => 'Unidad']],
            'rows' => $units->map(fn ($u) => ['id' => $u, 'label' => $u, 'name' => $u])->all(),
            'meta' => ['title' => 'Seleccionar unidad', 'noun' => ['unidad', 'unidades']],
        ];
    }
}
