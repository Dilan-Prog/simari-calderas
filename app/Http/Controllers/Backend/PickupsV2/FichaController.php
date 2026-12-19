<?php

namespace App\Http\Controllers\Backend\PickupsV2;

use App\Http\Controllers\Backend\PickupController;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Pickup;
use App\Models\PickupEvidence;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Services\PickupService;
use App\Support\LogisticsV2\Grid;
use App\Support\PickupStatus;
use App\Support\SapDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Recolecciones v2 — Ficha (Crear / Ver / Editar) de Logistica-pickups.dc.html: pestañas General (+ Programación),
 * Partidas, Evidencia (fotos y firma), Seguimiento (cambiar estatus + bitácora) y Movimientos (propuesta).
 * Guardar usa PickupService::create / update (folio REC-AAAA-NNNN, partidas y flujo de documentos, como el clásico).
 * Solo se editan las recolecciones abiertas (programada, en ruta, recolectada, incidencia).
 */
class FichaController extends Controller
{
    public function __construct(private PickupService $service)
    {
    }

    public function create(Request $request)
    {
        $p = new Pickup(['type' => 'pedidos', 'scheduled_date' => now()->addDay(), 'status' => 'programada']);
        $items = [];
        if ($request->filled('sales_order') && ($order = SalesOrder::find($request->sales_order))) {
            $payload = app(PickupController::class)->orderItems($order)->getData(true)['data'];
            $p->customer_id = $payload['customer_id'];
            $p->contact_name = $payload['contact_name'];
            $p->contact_phone = $payload['contact_phone'];
            $p->address = $payload['address'];
            $items = $payload['items'] ?: [['description' => 'Pedido ' . $order->order_number, 'quantity' => 1, 'unit' => 'pedido', 'sales_order_id' => $order->id]];
        }

        return $this->render($p, 'crear', $items);
    }

    public function store(Request $request): JsonResponse
    {
        [$data, $items] = $this->validated($request);
        $p = $this->service->create($data, $items, auth()->id());

        return response()->json(['ok' => true, 'id' => $p->id, 'message' => "Recolección {$p->number} creada.", 'redirect' => route('admin.pickups-v2.show', $p->id)]);
    }

    public function show(Pickup $pickup)
    {
        return $this->render($pickup, 'ver');
    }

    public function edit(Pickup $pickup)
    {
        if (! PickupStatus::isOpen($pickup->status)) {
            return redirect()->route('admin.pickups-v2.show', $pickup->id);
        }

        return $this->render($pickup, 'editar');
    }

    public function update(Request $request, Pickup $pickup): JsonResponse
    {
        if (! PickupStatus::isOpen($pickup->status)) {
            return response()->json(['message' => 'Esta recolección ya está cerrada: no se edita.', 'errors' => ['status' => ['Esta recolección ya está cerrada: no se edita.']]], 422);
        }
        [$data, $items] = $this->validated($request);
        $this->service->update($pickup, $data, $items);

        return response()->json(['ok' => true, 'message' => 'Recolección actualizada.', 'redirect' => route('admin.pickups-v2.show', $pickup->id)]);
    }

    /** Evidencia: subir foto (PickupService::addEvidence, la misma de la captura móvil). */
    public function storeEvidence(Request $request, Pickup $pickup): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'image', 'max:10240'],
            'caption' => ['nullable', 'string', 'max:255'],
        ], ['photo.required' => 'Elige una foto.', 'photo.image' => 'El archivo debe ser una imagen.', 'photo.max' => 'La foto pesa más de 10 MB.']);
        $ev = $this->service->addEvidence($pickup, $request->file('photo'), $request->input('caption'), auth()->id());
        if (! $ev) {
            return response()->json(['message' => 'No se pudo procesar la imagen.'], 422);
        }

        return response()->json(['ok' => true, 'message' => 'Foto agregada.']);
    }

    public function destroyEvidence(Pickup $pickup, PickupEvidence $evidence): JsonResponse
    {
        abort_unless($evidence->pickup_id === $pickup->id, 404);
        $evidence->delete();

        return response()->json(['ok' => true, 'message' => 'Foto eliminada.']);
    }

    private function validated(Request $request): array
    {
        if ($request->filled('scheduled_date')) {
            $request->merge(['scheduled_date' => SapDate::parse($request->input('scheduled_date')) ?? $request->input('scheduled_date')]);
        }
        $items = collect($request->input('items', []))->filter(fn ($i) => is_array($i) && trim((string) ($i['description'] ?? '')) !== '')->values()->all();
        $request->merge(['items' => $items]);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(PickupStatus::TYPES))],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'contact_name' => ['nullable', 'string', 'max:160'],
            'contact_phone' => ['nullable', 'regex:/^\D*(\d\D*){10}$/'],
            'address' => ['required', 'string', 'max:1000'],
            'scheduled_date' => ['required', 'date'],
            'time_window' => ['nullable', 'regex:/^\s*([01]?\d|2[0-3]):[0-5]\d\s*-\s*([01]?\d|2[0-3]):[0-5]\d\s*$/'],
            'driver_user_id' => ['nullable', 'exists:users,id'],
            'carrier_id' => ['nullable', 'exists:carriers,id'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'items' => ['nullable', 'array'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.sales_order_id' => ['nullable', 'exists:sales_orders,id'],
            'items.*.product_id' => ['nullable', 'integer'],
        ], [
            'type.required' => 'Elige el tipo de recolección.',
            'type.in' => 'Elige el tipo de recolección.',
            'address.required' => 'La dirección de recolección es obligatoria.',
            'scheduled_date.required' => 'La fecha programada es obligatoria (dd/mm/aaaa).',
            'scheduled_date.date' => 'La fecha programada es obligatoria (dd/mm/aaaa).',
            'contact_phone.regex' => 'El teléfono debe tener 10 dígitos.',
            'time_window.regex' => 'La ventana debe ser como 09:00 - 13:00.',
            'items.*.quantity.numeric' => 'La cantidad debe ser un número.',
            'items.*.sales_order_id.exists' => 'La requisición de la partida ya no existe.',
            'customer_id.exists' => 'El cliente ya no existe.',
            'supplier_id.exists' => 'El proveedor ya no existe.',
            'driver_user_id.exists' => 'El chofer ya no existe.',
            'carrier_id.exists' => 'La paquetería ya no existe.',
        ]);
        if (! empty($data['time_window'])) {
            $data['time_window'] = preg_replace('/\s*-\s*/', ' - ', trim($data['time_window']));
        }
        $items = array_map(fn ($i) => $i + ['quantity' => 1], $data['items'] ?? []);
        unset($data['items'], $data['sales_order_id']);

        return [$data, $items];
    }

    private function render(Pickup $p, string $mode, array $items = [])
    {
        $create = $mode === 'crear';
        if (! $create) {
            $p->loadMissing(['customer', 'supplier', 'driver', 'carrier', 'items.salesOrder', 'evidences', 'statusLogs.changedBy', 'createdBy']);
            $items = $p->items->map(fn ($i) => $i->only(['description', 'quantity', 'unit', 'sales_order_id', 'product_id']) + ['order' => $i->salesOrder?->order_number])->all();
        }
        $ro = $mode === 'ver';
        $open = PickupStatus::isOpen($p->status);
        $base = $create ? null : route('admin.pickups-v2.show', $p->id);
        $index = route('admin.pickups-v2.index');
        $canEdit = Grid::can('pickups', 'edit');
        $statusLabel = PickupStatus::label($p->status ?: 'programada');
        $who = $create ? 'Nueva recolección' : $p->counterpartLabel();

        if (! $ro) {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Nueva recolección', 'icon' => 'create', 'group' => 0, 'href' => route('admin.pickups-v2.create'), 'permission' => ['pickups', 'create'], 'tooltip' => 'Programar una recolección'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'enabled' => $open, 'permission' => ['pickups', 'edit'], 'tooltip' => $open ? 'Editar la recolección' : 'Recolección cerrada: ya no se edita'],
                ['id' => 'status', 'label' => 'Cambiar estatus', 'icon' => 'flow', 'group' => 2, 'permission' => ['pickups', 'edit'], 'enabled' => (bool) PickupStatus::allowedTransitions($p->status), 'tooltip' => 'Pestaña Seguimiento'],
                ['id' => 'mobile', 'label' => 'Captura móvil', 'icon' => 'phone', 'group' => 2, 'permission' => ['pickups', 'edit'], 'tooltip' => 'Abrir la captura del chofer (foto y firma)'],
                ['id' => 'route', 'label' => 'Ruta del día', 'icon' => 'print', 'group' => 2, 'tooltip' => 'Ruta del día de esta recolección'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['pickups', 'delete'], 'tooltip' => 'Eliminar (solo programadas o canceladas)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }

        $timeline = $create ? [] : $p->statusLogs->sortByDesc('id')->map(fn ($l) => [
            SapDate::dt($l->created_at),
            $l->changedBy ? Grid::userName($l->changedBy) : 'Sistema',
            PickupStatus::label($l->to_status) . ($l->note ? ': ' . $l->note : ''),
            PickupCatalog::DOTS[$l->to_status] ?? '#9ca3af',
        ])->values()->all();

        $opt = fn ($rows, $blank) => ['' => $blank] + $rows;
        $customers = $opt(Customer::orderBy('first_name')->limit(500)->get(['id', 'first_name', 'last_name', 'company'])
            ->mapWithKeys(fn ($c) => [(string) $c->id => ($c->company ? $c->company . ' · ' : '') . trim($c->first_name . ' ' . $c->last_name)])->all(), 'Sin cliente');
        $suppliers = $opt(Supplier::orderBy('company_name')->limit(500)->pluck('company_name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all(), 'Sin proveedor');
        $drivers = $opt(collect(PickupCatalog::driverOptions())->pluck('label', 'value')->all(), 'Sin chofer');
        $carriers = $opt(Delivery::where('is_active', true)->orWhere('id', $p->carrier_id)->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all(), 'Sin paquetería');
        $orders = $opt(SalesOrder::with('customer:id,first_name,last_name,company')->whereNotIn('status', ['entregado', 'cancelado'])
            ->orWhereIn('id', collect($items)->pluck('sales_order_id')->filter()->all())
            ->orderByDesc('id')->limit(300)->get(['id', 'order_number', 'customer_id'])
            ->mapWithKeys(fn ($o) => [(string) $o->id => $o->order_number . ($o->customer ? ' · ' . ($o->customer->company ?: trim($o->customer->first_name . ' ' . $o->customer->last_name)) : '')])->all(), 'Selecciona la requisición…');

        $evCount = $create ? 0 : $p->evidences->count();
        $tabs = [
            ['key' => 'general', 'label' => 'General'],
            ['key' => 'partidas', 'label' => 'Partidas', 'count' => count($items)],
        ];
        if (! $create) {
            $tabs[] = ['key' => 'evidencia', 'label' => 'Evidencia', 'count' => $evCount];
            $tabs[] = ['key' => 'seguimiento', 'label' => 'Seguimiento', 'count' => count($timeline)];
            $tabs[] = ['key' => 'movimientos', 'label' => 'Movimientos'];
        }

        $f = [
            'mode' => $mode,
            'title' => $create ? 'Nueva recolección' : 'Recolección ' . $p->number,
            'crumb' => 'Recolecciones',
            'indexUrl' => $index,
            'classic' => $create ? route('admin.pickups.create') : route('admin.pickups.show', $p->id),
            'actions' => $actions,
            'pageKey' => 'pickups-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'tint' => '#eef4ff', 'tileColor' => '#1d4ed8',
                'eyebrow' => 'RECOLECCIÓN · ' . mb_strtoupper(PickupCatalog::TYPE_LABELS[$p->type] ?? 'Pedidos'),
                'name' => $who,
                'status' => [$statusLabel, PickupCatalog::TONES[$p->status ?: 'programada'] ?? 'neu'],
                'idLabel' => 'Folio', 'id' => $p->number ?: 'Se asigna al guardar',
                'keys' => [
                    ['Programada', SapDate::d($p->scheduled_date, '—') . ' · ' . ($p->time_window ?: '—')],
                    ['Chofer / paquetería', $create ? '—' : PickupCatalog::crew($p)],
                    ['Contacto', trim(($p->contact_name ?? '') . ' ' . ($p->contact_phone ?? '')) ?: '—'],
                ],
                'chips' => [['PARTIDAS', (string) count($items)], ['FOTOS', (string) $evCount], ['FIRMA', $p->signed_at ? 'Sí' : 'Pendiente']],
            ],
            'band' => $p->status === 'incidencia' ? ['Incidencia', (string) $p->incident_note] : null,
            'panels' => 'admin.logistics-v2.pickups.panels',
            'data' => [
                'p' => $p, 'mode' => $mode, 'ro' => $ro, 'create' => $create, 'items' => $items, 'customers' => $customers, 'suppliers' => $suppliers,
                'drivers' => $drivers, 'carriers' => $carriers, 'orders' => $orders, 'timeline' => $timeline, 'canEdit' => $canEdit,
                'canDeleteEv' => Grid::can('pickups', 'delete'),
                'next' => collect(PickupStatus::allowedTransitions($p->status ?: 'programada'))->mapWithKeys(fn ($k) => [$k => PickupStatus::label($k)])->all(),
            ],
            'config' => [
                'mode' => $mode, 'id' => $p->id, 'label' => $p->number ?: 'Nueva recolección',
                'noun' => ['one' => 'recolección', 'many' => 'recolecciones'],
                'saveUrl' => $create ? route('admin.pickups-v2.store') : route('admin.pickups-v2.update', $p->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'statusUrl' => route('admin.pickups-v2.status'),
                'deps' => route('admin.pickups-v2.dependencies'), 'destroy' => route('admin.pickups-v2.destroy'),
                'mobileUrl' => $create ? null : route('admin.pickups.mobile', $p->id),
                'routeUrl' => route('admin.pickups.route', array_filter(['date' => $p->scheduled_date?->toDateString()])),
                'tabLabels' => ['general' => 'General', 'partidas' => 'Partidas', 'seguimiento' => 'Seguimiento'],
                'requireNote' => ['incidencia'], 'requireMotivo' => [],
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}
