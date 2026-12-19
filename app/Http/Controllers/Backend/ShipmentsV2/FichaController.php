<?php

namespace App\Http\Controllers\Backend\ShipmentsV2;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Services\Erp\DocumentFlow;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;
use App\Support\ShipmentStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Envíos v2 — Ficha (Crear / Ver / Editar) de Logistica-shipments.dc.html: pestañas General, Destinatario, Paquete,
 * Seguimiento (cambiar estatus + bitácora), Orden y Notificaciones (propuesta). Crear = envío B2B (requisición o
 * cotización), como ShipmentB2bController: registra el envío en «Preparando», su primera línea de bitácora y el enlace
 * en el flujo de documentos. Editar: en B2B todo; en tienda solo paquetería, guía, fechas y paquete (el destinatario
 * viene de la orden). Guardar responde JSON ({redirect}) o 422 con los errores por campo.
 */
class FichaController extends Controller
{
    public function create(Request $request)
    {
        $order = $request->filled('sales_order') ? SalesOrder::with(['customer.defaultAddress', 'quote'])->find($request->sales_order) : null;
        $quote = $request->filled('quote') ? Quote::with('customer.defaultAddress')->find($request->quote) : ($order?->quote);
        $s = new Shipment($this->prefill($order, $quote));
        $s->fecha_envio = now();
        $s->status = 'preparando';
        $s->bultos = 1;
        $s->origin_address = $s->origin_address ?: config('app.shipping_origin', '');

        return $this->render($s, 'crear');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        [$type, $id] = explode(':', $data['source'], 2);
        unset($data['source']);
        $order = $type === 'sales_order' ? SalesOrder::find($id) : null;
        $quote = $type === 'quote' ? Quote::find($id) : $order?->quote;
        abort_if(! $order && ! $quote, 422, 'La requisición o cotización ya no existe.');

        $s = DB::transaction(function () use ($data, $order, $quote, $type, $id) {
            $s = Shipment::create(array_merge($data, [
                'shippable_type' => $type,
                'shippable_id' => (int) $id,
                'quote_id' => $quote?->id,
                'customer_id' => $order?->customer_id ?? $quote?->customer_id,
                'order_number_ref' => $data['order_number_ref'] ?: ($order?->order_number ?? $quote?->quote_number),
                'status' => 'preparando',
                'shipped_at' => $data['fecha_envio'],
                'created_by_user_id' => auth()->id(),
            ]));
            ShipmentStatusLog::create([
                'shipment_id' => $s->id, 'from_status' => null, 'to_status' => 'preparando',
                'note' => 'Envío registrado', 'changed_by_user_id' => auth()->id(),
            ]);

            return $s;
        });
        DocumentFlow::link($order ?? $quote, $s);
        if ($order && $quote) {
            DocumentFlow::link($quote, $order);
        }

        return response()->json(['ok' => true, 'id' => $s->id, 'message' => 'Envío registrado.', 'redirect' => route('admin.shipments-v2.show', $s->id)]);
    }

    public function show(Shipment $shipment)
    {
        return $this->render($shipment, 'ver');
    }

    public function edit(Shipment $shipment)
    {
        return $this->render($shipment, 'editar');
    }

    public function update(Request $request, Shipment $shipment): JsonResponse
    {
        $data = $this->validated($request, $shipment);
        if (! $shipment->isB2b()) {
            $data = array_intersect_key($data, array_flip(['carrier_id', 'guia', 'fecha_envio', 'eta', 'bultos', 'peso', 'costo']));
        } else {
            $data['shipped_at'] = $data['fecha_envio'];
        }
        $shipment->update($data);

        return response()->json(['ok' => true, 'message' => 'Envío actualizado.', 'redirect' => route('admin.shipments-v2.show', $shipment->id)]);
    }

    private function validated(Request $request, ?Shipment $s): array
    {
        foreach (['fecha_envio', 'eta'] as $d) {
            if ($request->filled($d)) {
                $request->merge([$d => SapDate::parse($request->input($d)) ?? $request->input($d)]);
            }
        }
        $tienda = $s && ! $s->isB2b();
        $rules = [
            'carrier_id' => ['nullable', 'exists:carriers,id'],
            'guia' => ['required', 'string', 'max:80'],
            'fecha_envio' => ['required', 'date'],
            'eta' => ['nullable', 'date', 'after_or_equal:fecha_envio'],
            'bultos' => ['required', 'integer', 'min:1'],
            'peso' => ['nullable', 'numeric', 'min:0'],
            'costo' => ['nullable', 'numeric', 'min:0'],
        ];
        if (! $tienda) {
            $rules += [
                'order_number_ref' => ['nullable', 'string', 'max:60'],
                'recipient_name' => ['required', 'string', 'max:160'],
                'recipient_company' => ['nullable', 'string', 'max:160'],
                'recipient_phone' => ['nullable', 'string', 'max:40'],
                'recipient_email' => ['nullable', 'email', 'max:160'],
                'origin_address' => ['nullable', 'string', 'max:1000'],
                'delivery_address' => ['required', 'string', 'max:1000'],
            ];
        }
        if (! $s) {
            $rules['source'] = ['required', 'string', 'regex:/^(sales_order|quote):\d+$/'];
        }

        return $request->validate($rules, [
            'guia.required' => 'La guía es obligatoria.',
            'fecha_envio.required' => 'La fecha de envío es obligatoria (dd/mm/aaaa).',
            'fecha_envio.date' => 'La fecha de envío es obligatoria (dd/mm/aaaa).',
            'eta.date' => 'La entrega estimada debe ser una fecha (dd/mm/aaaa).',
            'eta.after_or_equal' => 'La entrega estimada no puede ser antes de la fecha de envío.',
            'bultos.required' => 'Indica al menos 1 bulto.',
            'bultos.integer' => 'Indica al menos 1 bulto.',
            'bultos.min' => 'Indica al menos 1 bulto.',
            'peso.numeric' => 'El peso debe ser un número.',
            'costo.numeric' => 'El costo debe ser un número.',
            'recipient_name.required' => 'La persona que recibe es obligatoria.',
            'delivery_address.required' => 'La dirección de entrega es obligatoria.',
            'recipient_email.email' => 'El correo no tiene un formato válido.',
            'source.required' => 'Elige la requisición B2B o cotización del envío.',
            'source.regex' => 'Elige la requisición B2B o cotización del envío.',
            'carrier_id.exists' => 'La paquetería ya no existe.',
        ]);
    }

    private function prefill(?SalesOrder $order, ?Quote $quote): array
    {
        $customer = $order?->customer ?? $quote?->customer;
        $addr = $customer?->defaultAddress;

        return [
            'shippable_type' => $order ? 'sales_order' : ($quote ? 'quote' : null),
            'shippable_id' => $order?->id ?? $quote?->id,
            'order_number_ref' => $order?->order_number ?? $quote?->quote_number,
            'recipient_name' => $customer ? trim($customer->first_name . ' ' . $customer->last_name) : $quote?->guest_name,
            'recipient_company' => $customer?->company ?? $quote?->guest_company,
            'recipient_phone' => $addr?->phone ?? $customer?->phone ?? $quote?->guest_phone,
            'recipient_email' => $customer?->email ?? $quote?->guest_email,
            'delivery_address' => $addr ? trim(implode(', ', array_filter([$addr->address_line1, $addr->address_line2, $addr->city, $addr->state, $addr->postal_code]))) : null,
        ];
    }

    private function render(Shipment $s, string $mode)
    {
        $s->loadMissing(['carrier', 'storeOrder', 'statusLogs.changedBy', 'createdBy', 'authorizedBy']);
        $create = $mode === 'crear';
        $b2b = $s->isB2b();
        [$who, $comp, $email, $phone] = ShipmentCatalog::who($s);
        $number = $create ? '' : ($s->documentNumber() ?: 'ENV-' . $s->id);
        $base = $create ? null : route('admin.shipments-v2.show', $s->id);
        $index = route('admin.shipments-v2.index');
        $canEdit = Grid::can('shipments', 'edit');
        $canDelete = Grid::can('shipments', 'delete');
        $track = $create ? null : ShipmentCatalog::trackingUrl($s);
        $source = $create ? null : ShipmentCatalog::sourceUrl($s);
        $statusLabel = ShipmentCatalog::label($s->status ?: 'preparando');
        $carrierName = $s->carrier?->name;

        if ($create || $mode === 'editar') {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        } else {
            $actions = [
                ['id' => 'create', 'label' => 'Envío B2B', 'icon' => 'create', 'group' => 0, 'href' => route('admin.shipments-v2.create'), 'permission' => ['shipments', 'create'], 'tooltip' => 'Nuevo envío B2B'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['shipments', 'edit'], 'tooltip' => 'Editar el envío'],
                ['id' => 'status', 'label' => 'Cambiar estatus', 'icon' => 'flow', 'group' => 2, 'permission' => ['shipments', 'edit'], 'enabled' => (bool) ShipmentStatus::allowedTransitions($s->status),
                    'tooltip' => 'Pestaña Seguimiento: nuevo estatus, motivo y nota'],
                ['id' => 'track', 'label' => 'Rastrear', 'icon' => 'preview', 'group' => 2, 'enabled' => (bool) $track, 'tooltip' => $track ? 'Abrir el rastreo de la paquetería' : 'Sin paquetería con URL de rastreo o sin guía'],
                ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'permission' => ['shipments', 'delete'], 'tooltip' => 'Eliminar (solo en preparando o enviado)'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la ficha'],
            ];
        }

        $logs = $create ? collect() : $s->statusLogs;
        $timeline = $logs->map(fn ($l) => [
            SapDate::dt($l->created_at),
            $l->changedBy ? Grid::userName($l->changedBy) : 'Sistema',
            ShipmentCatalog::label($l->to_status) . ($l->motivo ? ' · ' . (ShipmentStatus::MOTIVOS[$l->motivo] ?? $l->motivo) : '') . ($l->note ? ': ' . $l->note : ''),
            ShipmentStatus::meta($l->to_status)['color'] ?? '#9ca3af',
        ])->all();

        $sources = [];
        if ($create) {
            $sources = ['' => 'Selecciona la requisición o cotización…'];
            foreach (SalesOrder::with('customer:id,first_name,last_name,company')->where('status', '!=', 'cancelado')->latest('id')->limit(200)->get(['id', 'order_number', 'customer_id']) as $o) {
                $sources['sales_order:' . $o->id] = $o->order_number . ' · Requisición' . ($o->customer ? ' · ' . ($o->customer->company ?: trim($o->customer->first_name . ' ' . $o->customer->last_name)) : '');
            }
            foreach (Quote::latest('id')->limit(200)->get(['id', 'quote_number', 'guest_company', 'guest_name']) as $q) {
                $sources['quote:' . $q->id] = $q->quote_number . ' · Cotización' . (($q->guest_company ?: $q->guest_name) ? ' · ' . ($q->guest_company ?: $q->guest_name) : '');
            }
        }
        $carriers = ['' => 'Sin transportista'];
        foreach (ShipmentCatalog::carrierOptions(true) as $c) {
            $carriers[$c['value']] = $c['label'];
        }
        if ($s->carrier_id && ! isset($carriers[(string) $s->carrier_id])) {
            $carriers[(string) $s->carrier_id] = ($carrierName ?? 'Paquetería') . ' (inactiva)';
        }

        $tabs = [
            ['key' => 'general', 'label' => 'General'],
            ['key' => 'destinatario', 'label' => 'Destinatario'],
            ['key' => 'paquete', 'label' => 'Paquete'],
        ];
        if (! $create) {
            $tabs[] = ['key' => 'seguimiento', 'label' => 'Seguimiento', 'count' => count($timeline)];
            $tabs[] = ['key' => 'orden', 'label' => 'Orden', 'count' => $source ? 1 : 0];
            $tabs[] = ['key' => 'notificaciones', 'label' => 'Notificaciones'];
        }

        $f = [
            'mode' => $mode,
            'title' => $create ? 'Nuevo envío B2B' : 'Envío ' . $number,
            'crumb' => 'Envíos',
            'indexUrl' => $index,
            'classic' => $create ? route('admin.shipments.create') : ($b2b ? route('admin.shipments.show', $s->id) : route('admin.orders.show', $s->store_order_id)),
            'actions' => $actions,
            'pageKey' => 'shipments-v2-ficha',
            'tabs' => $tabs,
            'head' => [
                'eyebrow' => 'ENVÍO · ' . ($b2b ? 'B2B' : 'TIENDA'),
                'name' => ($comp ?: $who) ?: 'Nuevo envío',
                'status' => [$statusLabel, ShipmentCatalog::TONES[$s->status ?: 'preparando'] ?? 'neu'],
                'idLabel' => 'Guía', 'id' => $s->guia ?: '—',
                'keys' => [['Requisición / referencia', $number ?: ($s->order_number_ref ?: '—')], ['Paquetería', $carrierName ?: '—'], ['Envío / ETA', SapDate::d($s->fecha_envio, '—') . ' → ' . SapDate::d($s->eta, '—')]],
                'chips' => [['BULTOS', (string) ($s->bultos ?? 0)], ['COSTO', Grid::money($s->costo)]],
            ],
            'band' => $s->status === 'incidencia' ? ['Incidencia', (ShipmentStatus::MOTIVOS[$s->motivo] ?? $s->motivo ?? '') . ($s->incidencia_note ? ' · ' . $s->incidencia_note : '')] : null,
            'panels' => 'admin.logistics-v2.shipments.panels',
            'data' => [
                's' => $s, 'mode' => $mode, 'ro' => $mode === 'ver', 'create' => $create, 'b2b' => $b2b, 'who' => $who, 'comp' => $comp, 'email' => $email, 'phone' => $phone,
                'number' => $number, 'sources' => $sources, 'carriers' => $carriers, 'timeline' => $timeline, 'track' => $track, 'source' => $source,
                'next' => collect(ShipmentStatus::allowedTransitions($s->status ?: 'preparando'))->mapWithKeys(fn ($k) => [$k => ShipmentCatalog::label($k)])->all(),
                'motivos' => ShipmentStatus::MOTIVOS, 'canEdit' => $canEdit,
            ],
            'config' => [
                'mode' => $mode, 'id' => $s->id, 'label' => $number ?: 'Nuevo envío',
                'noun' => ['one' => 'envío', 'many' => 'envíos'],
                'saveUrl' => $create ? route('admin.shipments-v2.store') : route('admin.shipments-v2.update', $s->id),
                'method' => $create ? 'POST' : 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base ? $base . '/editar' : null,
                'statusUrl' => route('admin.shipments-v2.status'),
                'deps' => route('admin.shipments-v2.dependencies'), 'destroy' => route('admin.shipments-v2.destroy'),
                'trackUrl' => $track,
                'tabLabels' => ['general' => 'General', 'destinatario' => 'Destinatario', 'paquete' => 'Paquete', 'seguimiento' => 'Seguimiento'],
                'requireNote' => ['incidencia'], 'requireMotivo' => ['incidencia'],
                'canDelete' => $canDelete,
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }
}
