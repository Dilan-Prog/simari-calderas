<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Services\Orders\OrderObjectPage;
use App\Services\Orders\OrderPresenter;
use App\Services\SalesOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Pedidos v2 — documento (Pedido-crear.dc.html; Editar = mismo código con modo «editar») y Ver (PedidoVer.dc.html).
 *
 * GET  create (?cotizacion=ID precarga) / edit → admin.orders-v2.document con $doc = window.QV2_ORDER_DOC.
 * GET  fromQuote/{quote} → {ok, order} prellenado, o 409 si la cotización ya tiene pedido.
 * POST store / PUT update → {ok, id, order_number, redirect, message} o 422 {message, errors}; 409 si
 *      expected_updated_at ya no coincide (otro usuario guardó antes) o la cotización ya tiene pedido.
 * GET  show → admin.orders-v2.ver.show con $page = OrderObjectPage::build().
 */
class DocumentController extends Controller
{
    public function __construct(private SalesOrderService $orders)
    {
    }

    public function create(Request $request)
    {
        $state = null;
        $notice = null;
        if ($request->filled('cotizacion')) {
            $quote = Quote::find((int) $request->input('cotizacion'));
            if (! $quote || $quote->status !== 'accepted') {
                $notice = 'La cotización no existe o no está aceptada; elige otra.';
            } elseif ($existing = $quote->salesOrders()->orderBy('id')->first()) {
                $notice = "La cotización {$quote->quote_number} ya tiene el pedido {$existing->order_number}.";
            } else {
                $state = OrderPresenter::fromQuoteState($quote);
            }
        }

        $doc = OrderPresenter::document(null, 'crear', $request->user(), $state);
        $doc['notice'] = $notice;
        $doc['urls'] = $this->urls(null);

        return view('admin.orders-v2.document', ['doc' => $doc, 'order' => null, 'mode' => 'crear']);
    }

    public function edit(Request $request, SalesOrder $order)
    {
        if ($order->status === 'cancelado') {
            return redirect()->route('admin.orders-v2.show', $order)->with('error', 'El pedido está cancelado; ya no se edita.');
        }
        $doc = OrderPresenter::document($order, 'editar', $request->user());
        $doc['urls'] = $this->urls($order);

        return view('admin.orders-v2.document', ['doc' => $doc, 'order' => $order, 'mode' => 'editar']);
    }

    public function show(Request $request, SalesOrder $order)
    {
        $page = OrderObjectPage::build($order, ['user' => $request->user()]);

        return view('admin.orders-v2.ver.show', ['page' => $page, 'order' => $order]);
    }

    public function fromQuote(Quote $quote): JsonResponse
    {
        if ($existing = $quote->salesOrders()->orderBy('id')->first()) {
            return response()->json([
                'message' => "La cotización {$quote->quote_number} ya tiene el pedido {$existing->order_number}.",
                'order' => ['id' => $existing->id, 'order_number' => $existing->order_number, 'url' => route('admin.orders-v2.show', $existing)],
            ], 409);
        }
        if ($quote->status !== 'accepted') {
            return response()->json(['message' => "La cotización {$quote->quote_number} no está aceptada.", 'errors' => ['quote_id' => ['La cotización no está aceptada.']]], 422);
        }

        return response()->json(['ok' => true, 'order' => OrderPresenter::fromQuoteState($quote)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);

        if (! empty($data['quote_id'])) {
            $quote = Quote::findOrFail($data['quote_id']);
            if ($existing = $quote->salesOrders()->orderBy('id')->first()) {
                return response()->json([
                    'message' => "La cotización {$quote->quote_number} ya tiene el pedido {$existing->order_number}.",
                    'order' => ['id' => $existing->id, 'order_number' => $existing->order_number, 'url' => route('admin.orders-v2.show', $existing)],
                ], 409);
            }
            if ($quote->status !== 'accepted') {
                throw ValidationException::withMessages(['quote_id' => 'La cotización no está aceptada.']);
            }
            $order = $this->orders->createFromQuote($quote, $this->overrides($data));
        } else {
            $order = $this->orders->createManual($this->overrides($data));
        }

        return response()->json([
            'ok' => true, 'id' => $order->id, 'order_number' => $order->order_number,
            'redirect' => $order->is_draft ? route('admin.orders-v2.edit', $order) : route('admin.orders-v2.show', $order),
            'message' => $order->is_draft ? "Borrador {$order->order_number} guardado." : "Pedido {$order->order_number} creado.",
        ], 201);
    }

    public function update(Request $request, SalesOrder $order): JsonResponse
    {
        if ($order->status === 'cancelado') {
            return response()->json(['message' => 'El pedido está cancelado; ya no se edita.'], 409);
        }
        if ($request->filled('expected_updated_at') && $order->updated_at
            && ! $order->updated_at->equalTo(\Illuminate\Support\Carbon::parse($request->input('expected_updated_at')))) {
            return response()->json([
                'message' => 'Otro usuario modificó este pedido mientras lo editabas. Recarga para ver los cambios.',
                'updated_at' => $order->updated_at->toIso8601String(),
            ], 409);
        }

        $data = $this->validated($request, $order);
        $overrides = $this->overrides($data);
        // Un pedido ya confirmado no regresa a borrador.
        if (! $order->is_draft) {
            $overrides['is_draft'] = false;
        }
        $order = $this->orders->updateDocument($order, $overrides);

        return response()->json([
            'ok' => true, 'id' => $order->id, 'order_number' => $order->order_number,
            'redirect' => $order->is_draft ? route('admin.orders-v2.edit', $order) : route('admin.orders-v2.show', $order),
            'message' => "Pedido {$order->order_number} guardado.",
            'updated_at' => $order->updated_at?->toIso8601String(),
        ]);
    }

    private function validated(Request $request, ?SalesOrder $order): array
    {
        $draft = $request->boolean('draft');
        $rules = [
            'customer_id' => [$draft ? 'nullable' : 'required', 'integer', 'exists:customers,id'],
            'contact_id' => ['nullable', 'integer', 'exists:customer_contacts,id'],
            'quote_id' => ['nullable', 'integer', 'exists:quotes,id'],
            'customer_purchase_order_id' => ['nullable', 'integer', 'exists:customer_purchase_orders,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'delivery_date' => ['nullable', 'date'],
            'internal_note' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'draft' => ['nullable', 'boolean'],
            'items' => [$draft ? 'nullable' : 'required', 'array', $draft ? 'min:0' : 'min:1', 'max:500'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.quote_item_id' => ['nullable', 'integer'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.name' => ['nullable', 'string', 'max:180', 'required_without:items.*.product_id'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.qty_ordered' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'items.*.delivery_date' => ['nullable', 'date'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            // Técnicos del servicio (varios; el primero queda en technician_user_id). service_technician_ids = alias.
            'technician_ids' => ['nullable', 'array', 'max:50'],
            'technician_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'service_technician_ids' => ['nullable', 'array', 'max:50'],
            'service_technician_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ];
        $messages = [
            'customer_id.required' => 'El pedido necesita un cliente.',
            'items.required' => 'Agrega al menos una posición.',
            'items.min' => 'Agrega al menos una posición.',
            'items.*.qty_ordered.min' => 'La cantidad debe ser mayor que 0.',
            'items.*.name.required_without' => 'Escribe la descripción o elige el material.',
            'technician_ids.*.exists' => 'Uno de los técnicos ya no existe; quítalo de la lista.',
            'technician_ids.*.distinct' => 'Un técnico está repetido.',
            'service_technician_ids.*.exists' => 'Uno de los técnicos ya no existe; quítalo de la lista.',
        ];
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules, $messages);
        // Mensajes por posición (Pos. 10, 20…) como en el diseño.
        $validator->after(function ($v) use ($request) {
            if ($request->filled('contact_id') && $request->filled('customer_id')
                && ! \App\Models\CustomerContact::whereKey($request->input('contact_id'))->where('customer_id', $request->input('customer_id'))->exists()) {
                $v->errors()->add('contact_id', 'El contacto no pertenece al cliente.');
            }
        });
        if ($validator->fails()) {
            $errors = [];
            foreach ($validator->errors()->messages() as $key => $msgs) {
                if (preg_match('/^items\.(\d+)\./', $key, $m)) {
                    $pos = ((int) $m[1] + 1) * 10;
                    $msgs = array_map(fn ($t) => "Pos. $pos: " . preg_replace('/items\.\d+\.[a-z_]+/', 'campo', $t), $msgs);
                }
                $errors[$key] = $msgs;
            }
            throw ValidationException::withMessages($errors);
        }

        return $validator->validated() + ['draft' => $draft];
    }

    private function overrides(array $data): array
    {
        $out = ['is_draft' => (bool) ($data['draft'] ?? false), 'items' => $data['items'] ?? []];
        // Solo si el payload trae la lista (vacía = quitar todos); si no viene, se conservan / se copian de la cotización.
        if (array_key_exists('technician_ids', $data) || array_key_exists('service_technician_ids', $data)) {
            $out['technician_ids'] = SalesOrderService::normalizeTechnicianIds($data['technician_ids'] ?? $data['service_technician_ids'] ?? []);
        }
        foreach (['customer_id', 'contact_id', 'customer_purchase_order_id', 'warehouse_id', 'delivery_date', 'internal_note', 'notes'] as $k) {
            if (array_key_exists($k, $data)) {
                $out[$k] = $data[$k];
            }
        }

        return $out;
    }

    private function urls(?SalesOrder $order): array
    {
        $id = $order?->id;

        return array_filter([
            'index' => route('admin.orders-v2.index'),
            'create' => route('admin.orders-v2.create'),
            'store' => route('admin.orders-v2.store'),
            'update' => $id ? route('admin.orders-v2.update', $id) : null,
            'show' => $id ? route('admin.orders-v2.show', $id) : null,
            'edit' => $id ? route('admin.orders-v2.edit', $id) : null,
            'showTpl' => route('admin.orders-v2.show', ['order' => '__ID__']),
            'editTpl' => route('admin.orders-v2.edit', ['order' => '__ID__']),
            'f4' => route('admin.orders-v2.f4', ['entity' => '__ENTITY__']),
            'fromQuote' => route('admin.orders-v2.from-quote', ['quote' => '__ID__']),
            'delivery' => $id ? route('admin.orders-v2.delivery', ['order' => $id, 'item' => '__ITEM__']) : null,
            'status' => $id ? route('admin.orders-v2.status', $id) : null,
            'service' => $id ? route('admin.orders-v2.service', $id) : null,
            'availability' => Route::has('admin.quotes-v2.availability') ? route('admin.quotes-v2.availability') : null,
            'quoteShowTpl' => Route::has('admin.quotes-v2.show') ? route('admin.quotes-v2.show', ['quote' => '__ID__']) : null,
            'classic' => $id ? route('admin.sales-orders.show', ['salesOrder' => $id, 'clasica' => 1]) : route('admin.sales-orders.index', ['clasica' => 1]),
        ], fn ($v) => $v !== null);
    }
}
