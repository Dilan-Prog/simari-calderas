<?php

namespace App\Http\Controllers\Backend\StoreOrdersV2;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Frontend\Shop\CheckoutController;
use App\Models\Delivery;
use App\Models\StoreOrder;
use App\Models\StoreOrderEmail;
use App\Services\StoreOrders\StoreOrderShipmentService;
use App\Services\StoreOrders\StoreOrderStatusService;
use App\Support\LogisticsV2\Grid;
use App\Support\LogisticsV2\History;
use App\Support\MercadoPagoPaymentStatus;
use App\Support\ShipmentStatus;
use App\Support\StoreOrderStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Órdenes v2 — Ficha (Ver / Editar) de Ecommerce-orders-ver.dc.html y Ecommerce-orders.dc.html: Resumen, Partidas,
 * Pago, Envío, Correos y Registro. Editar corrige contacto, dirección y datos fiscales, registra el envío y cambia el
 * estatus; partidas, importes y cobros son de solo lectura.
 */
class FichaController extends Controller
{
    private const LABELS = [
        'contact_name' => 'el nombre', 'contact_email' => 'el correo', 'contact_phone' => 'el teléfono',
        'shipping_address_line1' => 'la calle', 'shipping_address_line2' => 'la colonia', 'shipping_reference' => 'las referencias',
        'shipping_city' => 'la ciudad', 'shipping_state' => 'el estado', 'shipping_postal_code' => 'el código postal',
        'requires_invoice' => '«Requiere factura»', 'razon_social' => 'la razón social', 'regimen_fiscal' => 'el régimen fiscal',
        'uso_cfdi' => 'el uso de CFDI', 'cp_fiscal' => 'el C.P. fiscal', 'status' => 'el estatus',
    ];

    private const FIELDS = [
        'contact_name', 'contact_email', 'contact_phone', 'shipping_address_line1', 'shipping_address_line2', 'shipping_reference',
        'shipping_city', 'shipping_state', 'shipping_postal_code', 'requires_invoice', 'rfc', 'razon_social', 'regimen_fiscal', 'uso_cfdi', 'cp_fiscal',
    ];

    public function show(StoreOrder $order)
    {
        return $this->render($order, 'ver');
    }

    public function edit(StoreOrder $order)
    {
        return $this->render($order, 'editar');
    }

    public function update(Request $request, StoreOrder $order, StoreOrderStatusService $statuses, StoreOrderShipmentService $shipments): JsonResponse
    {
        foreach (self::FIELDS as $k) {
            if ($k !== 'requires_invoice') {
                $request->merge([$k => trim((string) $request->input($k)) ?: null]);
            }
        }
        $request->merge(['rfc' => $request->rfc ? mb_strtoupper(str_replace([' ', '-'], '', $request->rfc)) : null]);
        $invoice = $request->boolean('requires_invoice');
        // El estatus solo cuenta si el usuario lo cambió respecto al que veía (Mercado Pago pudo moverlo mientras tanto).
        $from = (string) $request->input('status_from', $order->status);
        $to = (string) $request->input('status', $from);
        $newShipment = ! $order->shipment && Grid::can('shipments', 'create')
            && ($request->filled('guia') || $request->filled('carrier_id'));

        $v = Validator::make($request->all(), [
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_email' => ['required', 'email', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\s.-]{7,30}$/'],
            'shipping_address_line1' => ['required', 'string', 'max:255'],
            'shipping_address_line2' => ['nullable', 'string', 'max:255'],
            'shipping_reference' => ['nullable', 'string', 'max:255'],
            'shipping_city' => ['required', 'string', 'max:100'],
            'shipping_state' => ['required', 'string', 'max:100'],
            'shipping_postal_code' => ['required', 'digits:5'],
            'rfc' => [Rule::requiredIf($invoice), 'nullable', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u'],
            'razon_social' => [Rule::requiredIf($invoice), 'nullable', 'string', 'max:150'],
            'regimen_fiscal' => [Rule::requiredIf($invoice), 'nullable', Rule::in(array_column(CheckoutController::REGIMEN_FISCAL_OPTIONS, 'value'))],
            'uso_cfdi' => [Rule::requiredIf($invoice), 'nullable', Rule::in(array_column(CheckoutController::USO_CFDI_OPTIONS, 'value'))],
            'cp_fiscal' => [Rule::requiredIf($invoice), 'nullable', 'digits:5'],
            'note' => ['nullable', 'string', 'max:2000'],
        ] + ($newShipment ? [
            'carrier_id' => ['required', 'exists:carriers,id'],
            'guia' => ['required', 'string', 'max:80', fn ($a, $val, $fail) => StoreOrderShipmentService::guiaOk((string) $val) ? null : $fail('La guía debe tener al menos 8 caracteres (sin contar espacios).')],
            'fecha_envio' => ['required', 'date_format:Y-m-d'],
            'eta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_envio'],
            'bultos' => ['required', 'integer', 'min:1', 'max:9999'],
            'peso' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'costo' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ] : []), [
            'contact_name.required' => 'El nombre del cliente es obligatorio.',
            'contact_email.required' => 'El correo es obligatorio: ahí llegan los avisos de la orden.',
            'contact_email.email' => 'El correo no es válido.',
            'contact_phone.required' => 'El teléfono es obligatorio.',
            'contact_phone.regex' => 'El teléfono solo lleva números (10 dígitos).',
            'shipping_address_line1.required' => 'La calle y número son obligatorios.',
            'shipping_city.required' => 'La ciudad es obligatoria.',
            'shipping_state.required' => 'El estado es obligatorio.',
            'shipping_postal_code.required' => 'El código postal es obligatorio.',
            'shipping_postal_code.digits' => 'El código postal lleva 5 dígitos.',
            'rfc.required' => 'La orden requiere factura: falta el RFC.',
            'rfc.regex' => 'El RFC no tiene un formato válido (ej. XAXX010101000).',
            'razon_social.required' => 'La orden requiere factura: falta la razón social.',
            'regimen_fiscal.required' => 'La orden requiere factura: falta el régimen fiscal.',
            'uso_cfdi.required' => 'La orden requiere factura: falta el uso de CFDI.',
            'cp_fiscal.required' => 'La orden requiere factura: falta el código postal fiscal.',
            'cp_fiscal.digits' => 'El código postal fiscal lleva 5 dígitos.',
            'carrier_id.required' => 'Elige la paquetería del envío.',
            'guia.required' => 'Escribe el número de guía del envío.',
            'fecha_envio.required' => 'La fecha de envío es obligatoria.',
            'eta.after_or_equal' => 'La entrega estimada no puede ser antes del envío.',
            'bultos.required' => 'Indica cuántos bultos van.',
            'bultos.min' => 'Debe ir al menos un bulto.',
            'max' => 'Este campo es demasiado largo.',
            'numeric' => 'Escribe solo números.',
            'integer' => 'Escribe un número entero.',
            'date_format' => 'La fecha no es válida.',
        ]);
        $v->after(function ($v) use ($to, $from, $request) {
            if ($to === $from) {
                return;
            }
            try {
                StoreOrderStatusService::check($from, $to, $request->input('motivo'), $request->input('note'));
            } catch (InvalidArgumentException $e) {
                $v->errors()->add([2 => 'motivo', 3 => 'note'][$e->getCode()] ?? 'status', $e->getMessage());
            }
        });
        $data = $v->validate();

        $fields = collect($data)->only(self::FIELDS)->all() + ['requires_invoice' => $invoice];
        DB::transaction(function () use ($order, $fields, $newShipment, $shipments, $data) {
            $order->update($fields);
            if ($newShipment) {
                $shipments->register($order, $data, auth()->id());
            }
        });

        // El estatus va aparte y al final: el correo al cliente ya sale con la guía y los datos corregidos.
        if ($to !== $from) {
            try {
                $statuses->change(StoreOrder::findOrFail($order->id), $to, $request->input('motivo'), $request->input('note'), auth()->id(), $from);
            } catch (InvalidArgumentException $e) {
                $msg = 'Los datos sí se guardaron, pero el estatus no: ' . $e->getMessage();

                return response()->json(['message' => $msg, 'errors' => ['status' => [$msg]]], 422);
            }
        }

        return response()->json([
            'ok' => true,
            'message' => 'Orden actualizada' . ($newShipment ? ' y envío registrado' : '') . ($to !== $from ? '; pasó a «' . OrderCatalog::label($to) . '».' : '.'),
            'redirect' => route('admin.store-orders-v2.show', $order->id),
        ]);
    }

    private function render(StoreOrder $o, string $mode)
    {
        $o->load(['items.product', 'paymentMethod', 'customer', 'payments', 'shipment.carrier', 'shipment.statusLogs.changedBy', 'statusLogs.changedBy']);
        $ro = $mode === 'ver';
        $index = route('admin.store-orders-v2.index');
        $base = route('admin.store-orders-v2.show', $o->id);
        $canEdit = Grid::can('orders', 'edit');
        $can = ['edit' => $canEdit, 'ship' => ! $o->shipment && Grid::can('shipments', 'create') && ! in_array($o->status, ['cancelado', 'reembolsado', 'entregado'], true),
            'shipments' => Grid::can('shipments', 'view')];
        $row = OrderCatalog::row($o->loadCount('items'), $can);
        $certificate = $o->requires_invoice && $o->tax_certificate_path ? route('admin.orders.tax-certificate', $o->id) : null;
        $client = $o->customer_id ? route('admin.clients.information', $o->customer_id) : null;
        $emails = StoreOrderEmail::with('sentBy')->where('store_order_id', $o->id)->latest('id')->get();
        $flow = array_search($o->status, StoreOrderStatus::FLOW, true);
        $label = $row['status_label'];

        if ($ro) {
            $actions = [
                ['id' => 'order-status', 'label' => 'Cambiar estatus', 'icon' => 'flow', 'group' => 1, 'primary' => true, 'enabled' => (bool) $row['next'], 'permission' => ['orders', 'edit'], 'tooltip' => $row['next'] ? 'Solo transiciones válidas' : 'Esta orden ya no cambia de estatus'],
                ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 1, 'href' => $base . '/editar', 'permission' => ['orders', 'edit'], 'tooltip' => 'Editar contacto, envío y datos fiscales'],
                ['id' => 'tax', 'label' => 'Constancia fiscal', 'icon' => 'file', 'group' => 2] + ($certificate ? ['href' => $certificate, 'tooltip' => 'Descargar la constancia que subió el cliente'] : ['enabled' => false, 'tooltip' => 'El cliente no subió constancia fiscal']),
                ['id' => 'client', 'label' => 'Ver ficha de cliente', 'icon' => 'user', 'group' => 2] + ($client ? ['href' => $client, 'tooltip' => 'Abrir la ficha del cliente'] : ['enabled' => false, 'tooltip' => 'Compró como invitado: no tiene ficha']),
            ];
            if (OrderCatalog::reviewUrl($o)) {
                $actions[] = ['id' => 'rv-request', 'label' => 'Pedir reseña', 'icon' => 'star', 'group' => 2, 'tooltip' => 'Enlace para que el cliente califique los productos'];
            }
            array_push($actions,
                ['id' => 'order-cancel', 'label' => 'Cancelar orden', 'icon' => 'delete', 'danger' => true, 'group' => 3, 'shortcut' => 'Supr', 'enabled' => in_array('cancelado', $row['next'], true), 'permission' => ['orders', 'edit'],
                    'tooltip' => in_array('cancelado', $row['next'], true) ? 'Las órdenes no se eliminan: se cancelan con motivo' : 'En «' . $label . '» ya no se puede cancelar'],
                ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 4, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
                ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 4, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir la orden'],
            );
        } else {
            $actions = [
                ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 1, 'primary' => true, 'tooltip' => 'Guardar (Ctrl+S)'],
                ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ];
        }

        $off = in_array($o->status, ['cancelado', 'reembolsado'], true) ? $o->statusLogs->firstWhere('to_status', 'cancelado') : null;
        $tabLabels = ['resumen' => 'Resumen', 'partidas' => 'Partidas', 'pago' => 'Pago', 'envio' => 'Envío', 'correos' => 'Correos', 'registro' => 'Registro'];
        $counts = ['partidas' => $o->items->count(), 'correos' => $emails->count()];

        $f = [
            'mode' => $mode,
            'section' => 'Ecommerce',
            'title' => 'Orden ' . $o->order_number,
            'crumb' => 'Órdenes',
            'indexUrl' => $index,
            'classic' => route('admin.orders.show', $o->id),
            'actions' => $actions,
            'pageKey' => 'store-orders-v2-ficha',
            'tabs' => array_map(fn ($k) => ['key' => $k, 'label' => $tabLabels[$k]] + (isset($counts[$k]) ? ['count' => $counts[$k]] : []), array_keys($tabLabels)),
            'head' => [
                'tint' => '#fff4ec', 'tileColor' => '#c2410c',
                'svg' => 'M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4zM3 6h18M16 10a4 4 0 0 1-8 0',
                'eyebrow' => 'ORDEN DE TIENDA · ' . ($o->customer_id ? 'CLIENTE CON CUENTA' : 'INVITADO'),
                'name' => $o->contact_name,
                'status' => [$label, OrderCatalog::TONES[$o->status] ?? 'neu'],
                'idLabel' => 'Folio', 'id' => $o->order_number,
                'keys' => [['Creada', $row['date']], ['Pago', $row['pay']]],
                'chips' => [['TOTAL', Grid::money($o->total)], ['PARTIDAS', (string) $o->items->count()], ['FACTURA', $o->requires_invoice ? 'Sí' : 'No']],
            ],
            'band' => $off ? [$label . '.', 'Motivo: ' . (StoreOrderStatus::MOTIVOS[$off->motivo] ?? 'sin motivo registrado') . ($off->note ? '. ' . $off->note : '')] : null,
            'panels' => 'admin.store-orders-v2.panels',
            'data' => [
                'o' => $o, 'ro' => $ro, 'row' => $row, 'can' => $can, 'emails' => $emails, 'certificate' => $certificate, 'client' => $client,
                'step' => $flow === false ? null : $flow + 1, 'history' => History::timeline('store_order', $o->id, self::LABELS, 'la orden'),
                'regimenes' => ['' => 'Sin régimen'] + array_column(CheckoutController::REGIMEN_FISCAL_OPTIONS, 'label', 'value'),
                'usos' => ['' => 'Sin uso de CFDI'] + array_column(CheckoutController::USO_CFDI_OPTIONS, 'label', 'value'),
                'estados' => self::states($o->shipping_state),
                'carriers' => $ro ? [] : ['' => 'Elige paquetería'] + Delivery::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
                'statusOpts' => [$o->status => $label . ' (actual)'] + collect($row['next'])->mapWithKeys(fn ($s) => [$s => OrderCatalog::label($s)])->all(),
                'payments' => $o->payments->map(fn ($p) => ['amount' => Grid::money($p->amount), 'id' => $p->mp_payment_id ?: '—', 'method' => $p->mp_payment_method ?: '—',
                    'status' => MercadoPagoPaymentStatus::META[$p->status]['label'] ?? $p->status, 'tone' => self::payTone($p->status), 'detail' => $p->status_detail ?: '—',
                    'months' => (int) $p->installments > 1 ? $p->installments . ' meses' : '1 pago', 'paid' => $p->paid_at]),
                'shipLabel' => $o->shipment ? (ShipmentStatus::META[$o->shipment->status]['label'] ?? $o->shipment->status) : null,
                'shipUrl' => $o->shipment && $can['shipments'] ? route('admin.shipments-v2.show', $o->shipment->id) : null,
                'reviewUrl' => $ro ? OrderCatalog::reviewUrl($o) : null,
            ],
            'config' => [
                'mode' => $mode, 'id' => $o->id, 'label' => $o->order_number,
                'noun' => ['one' => 'orden', 'many' => 'órdenes'],
                'saveUrl' => route('admin.store-orders-v2.update', $o->id), 'method' => 'PUT',
                'indexUrl' => $index, 'showUrl' => $base, 'editUrl' => $base . '/editar',
                'tabLabels' => $tabLabels,
                'orderStatus' => OrderCatalog::dialogConfig(),
                'row' => array_intersect_key($row, array_flip(['id', 'name', 'status', 'status_label', 'next', 'cancel_notes'])),
            ],
        ];

        return view('admin.logistics-v2.ficha', ['f' => $f]);
    }

    private static function payTone(string $status): string
    {
        return match ($status) {
            'approved' => 'ok', 'rejected', 'charged_back' => 'bad', 'in_process', 'in_mediation' => 'warn', 'authorized', 'refunded' => 'info', default => 'neu',
        };
    }

    /** Estados del checkout; si la orden trae otro texto se conserva como opción. */
    private static function states(?string $current): array
    {
        $list = array_combine(CheckoutController::ESTADOS_MEXICO, CheckoutController::ESTADOS_MEXICO);

        return ($current && ! isset($list[$current]) ? [$current => $current] : []) + $list;
    }
}
