<?php

namespace App\Http\Controllers\Backend\OrdersV2;

use App\Http\Controllers\Backend\PickupController;
use App\Http\Controllers\Backend\ShipmentB2bController;
use App\Http\Controllers\Controller;
use App\Models\MaterialRequirement;
use App\Models\Pickup;
use App\Models\Receivable;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\User;
use App\Services\FinanceService;
use App\Services\MrpService;
use App\Services\Orders\OrderPresenter;
use App\Support\PickupStatus;
use App\Support\ShipmentStatus;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pedidos v2 · acciones hacia otros módulos desde Ver: «Crear envío», «Crear recolección», «MRP» y «Generar CxC».
 *
 * No duplica lógica: cada acción delega en el módulo dueño.
 *  - Envío       → ShipmentB2bController (prefill de create() + validación/alta/bitácora/Document Flow de store()).
 *  - Recolección → PickupController (orderItems() para contacto/dirección/partidas pendientes + store() → PickupService).
 *  - MRP         → MrpService::buildForSalesOrder (idempotente por origen sales_order; liga el Document Flow).
 *  - CxC         → FinanceService::createReceivableFromSalesOrder con el total del pedido (OrderPresenter::totals).
 */
class ActionsController extends Controller
{
    /** Estado de las 4 acciones (habilitada, motivo, registro existente, prellenado de los diálogos). */
    public function state(Request $request, SalesOrder $order): JsonResponse
    {
        $user = $request->user();
        $block = $this->blockReason($order);
        $canEdit = $this->can($user, 'sales-orders', 'edit');

        // Envío: prellenado y paqueterías del create() del módulo de Logística.
        $shipView = app(ShipmentB2bController::class)->create(Request::create('', 'GET', ['sales_order' => $order->id]));
        $shipData = method_exists($shipView, 'getData') ? $shipView->getData() : [];
        /** @var Shipment|null $proto */
        $proto = $shipData['shipment'] ?? null;
        $carriers = collect($shipData['carriers'] ?? [])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all();
        $shipments = $this->shipments($order);
        $openShipment = collect($shipments)->firstWhere('open', true);

        // Recolección: contacto, dirección y partidas pendientes del módulo de Recolecciones.
        $pk = $this->pickupPayload($order);
        $pickups = $this->pickups($order);
        $openPickup = collect($pickups)->firstWhere('open', true);

        $req = $this->openRequirement($order);
        $rcv = $this->activeReceivable($order);
        $preview = $this->receivableAmounts($order);

        $action = function (string $module, ?string $extraBlock = null) use ($user, $block, $canEdit) {
            $can = $canEdit && $this->can($user, $module, 'create');
            $reason = $block ?? $extraBlock ?? ($can ? null : 'No tienes permiso para esta acción');

            return ['enabled' => $reason === null, 'reason' => $reason, 'can' => $can];
        };

        return response()->json([
            'order' => [
                'id' => $order->id, 'number' => $order->order_number, 'status' => $order->status,
                'cancelled' => $order->status === 'cancelado', 'draft' => (bool) $order->is_draft,
            ],
            'shipment' => $action('shipments') + [
                'existing' => $shipments,
                'open' => $openShipment,
                'carriers' => $carriers,
                'prefill' => [
                    'recipient_name' => $proto?->recipient_name,
                    'recipient_company' => $proto?->recipient_company,
                    'recipient_phone' => $proto?->recipient_phone,
                    'recipient_email' => $proto?->recipient_email,
                    'delivery_address' => $proto?->delivery_address,
                    'fecha_envio' => today()->toDateString(),
                    'bultos' => 1,
                ],
                'url' => route('admin.orders-v2.actions.shipment', $order),
                'moduleUrl' => route('admin.shipments.create', ['sales_order' => $order->id]),
            ],
            'pickup' => $action('pickups') + [
                'existing' => $pickups,
                'open' => $openPickup,
                'carriers' => $carriers,
                'drivers' => User::orderBy('first_name')->get(['id', 'first_name', 'last_name'])
                    ->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->first_name . ' ' . $u->last_name)])->values()->all(),
                'prefill' => [
                    'contact_name' => $pk['contact_name'] ?? null,
                    'contact_phone' => $pk['contact_phone'] ?? null,
                    'address' => $pk['address'] ?? null,
                    'scheduled_date' => today()->addDay()->toDateString(),
                    'lines' => count($pk['items'] ?? []),
                ],
                'url' => route('admin.orders-v2.actions.pickup', $order),
                'moduleUrl' => route('admin.pickups.create', ['sales_order' => $order->id]),
            ],
            'mrp' => $action('mrp') + [
                'existing' => $req ? $this->requirementRow($req) : null,
                'url' => route('admin.orders-v2.actions.mrp', $order),
            ],
            'receivable' => $action('receivables', $rcv ? "Ya tiene la cuenta por cobrar {$rcv->number}"
                : ($preview['total'] === null ? 'La requisición no tiene precios ni cotización con monto' : null)) + [
                'existing' => $rcv ? $this->receivableRow($rcv) : null,
                'preview' => $preview,
                'url' => route('admin.orders-v2.actions.receivable', $order),
            ],
        ]);
    }

    /** «Crear envío»: alta por el flujo B2B de Logística. Con un envío abierto pide force=1 (envío parcial adicional). */
    public function shipment(Request $request, SalesOrder $order): JsonResponse
    {
        if ($r = $this->refuse($order)) {
            return $r;
        }
        $open = collect($this->shipments($order))->firstWhere('open', true);
        if ($open && ! $request->boolean('force')) {
            return response()->json([
                'message' => "La requisición ya tiene el envío abierto {$open['label']}. Confirma para registrar otro envío (parcial).",
                'existing' => $open,
            ], 409);
        }

        $order->loadMissing('quote');
        $payload = array_merge(
            $request->only(['carrier_id', 'guia', 'recipient_name', 'recipient_company', 'delivery_address', 'origin_address',
                'recipient_phone', 'recipient_email', 'fecha_envio', 'eta', 'bultos', 'peso', 'costo']),
            [
                'source' => 'sales_order:' . $order->id,
                'customer_id' => $order->customer_id,
                'order_number_ref' => $order->order_number,
                'quote_id' => $order->quote_id,
            ]
        );
        $response = app(ShipmentB2bController::class)->store($this->subRequest($request, $payload));
        $shipment = Shipment::find($this->idFromRedirect($response))
            ?? Shipment::where('shippable_type', 'sales_order')->where('shippable_id', $order->id)->latest('id')->firstOrFail();

        return response()->json([
            'ok' => true, 'id' => $shipment->id, 'number' => $shipment->guia,
            'href' => route('admin.shipments.show', $shipment),
            'message' => "Envío {$shipment->guia} registrado para la requisición {$order->order_number}.",
        ]);
    }

    /** «Crear recolección»: alta por el módulo de Recolecciones con las partidas pendientes del pedido. */
    public function pickup(Request $request, SalesOrder $order): JsonResponse
    {
        if ($r = $this->refuse($order)) {
            return $r;
        }
        $open = collect($this->pickups($order))->firstWhere('open', true);
        if ($open && ! $request->boolean('force')) {
            return response()->json([
                'message' => "La requisición ya está en la recolección abierta {$open['label']}. Confirma para programar otra.",
                'existing' => $open,
            ], 409);
        }

        $pk = $this->pickupPayload($order);
        $items = $pk['items'] ?: [['description' => 'Requisición ' . $order->order_number, 'quantity' => 1, 'unit' => 'pedido', 'sales_order_id' => $order->id]];
        $payload = array_merge(
            ['contact_name' => $pk['contact_name'], 'contact_phone' => $pk['contact_phone'], 'address' => $pk['address']],
            array_filter($request->only(['contact_name', 'contact_phone', 'address', 'scheduled_date', 'time_window',
                'driver_user_id', 'carrier_id', 'notes']), fn ($v) => $v !== null && $v !== ''),
            ['type' => 'pedidos', 'customer_id' => $order->customer_id, 'items' => $items]
        );
        $response = app(PickupController::class)->store($this->subRequest($request, $payload));
        $pickup = Pickup::find($this->idFromRedirect($response))
            ?? Pickup::whereHas('items', fn ($q) => $q->where('sales_order_id', $order->id))->latest('id')->firstOrFail();

        return response()->json([
            'ok' => true, 'id' => $pickup->id, 'number' => $pickup->number,
            'href' => route('admin.pickups.show', $pickup),
            'message' => "Recolección {$pickup->number} programada para la requisición {$order->order_number}.",
        ]);
    }

    /** «MRP»: calcula (o recalcula el abierto) el requerimiento de materiales del pedido. */
    public function mrp(Request $request, SalesOrder $order, MrpService $mrp): JsonResponse
    {
        if ($r = $this->refuse($order)) {
            return $r;
        }
        $had = $this->openRequirement($order);
        $req = $mrp->buildForSalesOrder($order, ['user_id' => $request->user()?->id]);
        $row = $this->requirementRow($req->fresh());

        return response()->json([
            'ok' => true, 'id' => $req->id, 'number' => $req->number, 'href' => $row['href'], 'created' => ! $had,
            'requirement' => $row,
            'message' => ($had ? "Requerimiento {$req->number} recalculado" : "Requerimiento {$req->number} calculado")
                . " para la requisición {$order->order_number}.",
        ]);
    }

    /** «Generar CxC»: una sola cuenta por cobrar (no cancelada) por pedido, con el total del pedido. */
    public function receivable(Request $request, SalesOrder $order, FinanceService $finance): JsonResponse
    {
        $request->validate(['credit_days' => ['nullable', 'integer', 'min:0', 'max:3650']]);
        if ($r = $this->refuse($order)) {
            return $r;
        }
        if ($existing = $this->activeReceivable($order)) {
            return response()->json([
                'message' => "La requisición ya tiene la cuenta por cobrar {$existing->number}.",
                'existing' => $this->receivableRow($existing),
            ], 409);
        }

        $amounts = $this->receivableAmounts($order);
        $overrides = $amounts['source'] === 'order' ? [
            'currency' => $amounts['currency'],
            'subtotal' => $amounts['subtotal'],
            'tax_total' => $amounts['tax'],
            'total' => $amounts['total'],
        ] : [];

        try {
            $doc = $finance->createReceivableFromSalesOrder(
                $order,
                $request->filled('credit_days') ? (int) $request->input('credit_days') : null,
                $overrides,
                $request->user()?->id
            );
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true, 'id' => $doc->id, 'number' => $doc->number,
            'href' => route('admin.receivables.show', $doc->id),
            'receivable' => $this->receivableRow($doc),
            'message' => "Cuenta por cobrar {$doc->number} generada desde {$order->order_number}.",
        ]);
    }

    // ───────────────────────── apoyo ─────────────────────────

    private function blockReason(SalesOrder $order): ?string
    {
        if ($order->status === 'cancelado') {
            return 'La requisición está cancelada';
        }
        if ($order->status === 'rechazado') {
            return 'La requisición está rechazada: el flujo se detuvo';
        }
        if ($order->is_draft) {
            return 'La requisición está en borrador';
        }

        return null;
    }

    private function refuse(SalesOrder $order): ?JsonResponse
    {
        $reason = $this->blockReason($order);

        return $reason ? response()->json(['message' => $reason . '; no se puede ejecutar la acción.'], 409) : null;
    }

    private function can(?User $user, string $module, string $action): bool
    {
        return $user !== null && ($user->isAdmin() || $user->hasPermission($module, $action));
    }

    /** Request interno para reutilizar la validación y el alta del controlador del módulo. */
    private function subRequest(Request $request, array $payload): Request
    {
        $sub = Request::create($request->getRequestUri(), 'POST', $payload);
        $sub->headers->set('Accept', 'application/json');
        $sub->setUserResolver($request->getUserResolver());
        if ($request->hasSession()) {
            $sub->setLaravelSession($request->session());
        }

        return $sub;
    }

    /** Id del registro creado (redirect del módulo a su show) y sin dejar el flash para la siguiente página. */
    private function idFromRedirect($response): ?int
    {
        if (session()->has('success')) {
            session()->forget('success');
        }
        if ($response instanceof RedirectResponse && preg_match('~/(\d+)(?:[/?#].*)?$~', $response->getTargetUrl(), $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function pickupPayload(SalesOrder $order): array
    {
        $res = app(PickupController::class)->orderItems($order);

        return (array) ($res->getData(true)['data'] ?? []);
    }

    private function shipments(SalesOrder $order): array
    {
        return Shipment::where('shippable_type', 'sales_order')->where('shippable_id', $order->id)->orderByDesc('id')->get()
            ->map(fn (Shipment $s) => [
                'id' => $s->id,
                'label' => $s->guia ?: ('#' . $s->id),
                'status' => $s->status,
                'status_label' => ShipmentStatus::META[$s->status]['label'] ?? $s->status,
                'open' => $s->status !== 'entregado',
                'href' => route('admin.shipments.show', $s),
            ])->values()->all();
    }

    private function pickups(SalesOrder $order): array
    {
        return Pickup::whereHas('items', fn ($q) => $q->where('sales_order_id', $order->id))->orderByDesc('id')->get()
            ->map(fn (Pickup $p) => [
                'id' => $p->id,
                'label' => $p->number,
                'status' => $p->status,
                'status_label' => PickupStatus::META[$p->status]['label'] ?? $p->status,
                'open' => PickupStatus::isOpen($p->status),
                'href' => route('admin.pickups.show', $p),
            ])->values()->all();
    }

    private function openRequirement(SalesOrder $order): ?MaterialRequirement
    {
        return MaterialRequirement::where('origin_type', 'sales_order')->where('origin_id', $order->id)
            ->where('status', '!=', 'cancelado')->latest('id')->first();
    }

    private function requirementRow(MaterialRequirement $r): array
    {
        return ['id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'href' => route('admin.mrp.show', $r)];
    }

    private function activeReceivable(SalesOrder $order): ?Receivable
    {
        return Receivable::where('source_type', 'sales_order')->where('source_id', $order->id)
            ->where('status', '!=', 'cancelada')->latest('id')->first();
    }

    private function receivableRow(Receivable $r): array
    {
        return [
            'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'total' => (float) $r->total,
            'currency' => $r->currency, 'href' => route('admin.receivables.show', $r->id),
        ];
    }

    /**
     * Importe de la CxC: Σ(precio × cantidad − descuento) de las partidas del pedido + IVA (tasa de la cotización
     * o la general), con el mismo cálculo que muestra Pedidos (OrderPresenter::totals). Si ninguna partida tiene
     * precio, FinanceService usa los totales de la cotización origen (source = 'quote').
     */
    private function receivableAmounts(SalesOrder $order): array
    {
        $order->loadMissing(['items', 'quote']);
        $t = OrderPresenter::totals($order, OrderPresenter::legacyPrices(collect([$order])));
        $currency = $order->currency ?: ($order->quote?->currency ?: 'MXN');
        if ($t['total'] !== null && $t['total'] > 0) {
            return ['source' => 'order', 'currency' => $currency, 'subtotal' => $t['subtotal'], 'tax' => $t['tax'],
                'tax_rate' => $t['tax_rate'], 'total' => $t['total']];
        }
        $q = $order->quote;
        if ($q && (float) $q->total > 0) {
            return ['source' => 'quote', 'currency' => $q->currency ?: 'MXN', 'subtotal' => round((float) $q->subtotal - (float) ($q->discount_total ?? 0), 2),
                'tax' => (float) $q->tax_total, 'tax_rate' => (float) $q->tax_rate, 'total' => (float) $q->total];
        }

        return ['source' => null, 'currency' => $currency, 'subtotal' => null, 'tax' => null, 'tax_rate' => $t['tax_rate'], 'total' => null];
    }
}
