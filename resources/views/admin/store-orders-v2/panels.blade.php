{{-- Órdenes v2 · paneles de la ficha (Ecommerce-orders-ver.dc.html). Variables de StoreOrdersV2\FichaController::render. --}}
@php
    $P = 'admin.logistics-v2.partials.';
    $F = $P . '_field';
    $D = \App\Support\SapDate::class;
    $m = fn ($n) => \App\Support\LogisticsV2\Grid::money($n);
    $ship = (float) $o->shipping_total > 0 ? $m($o->shipping_total) . ($o->shipping_pending_quote ? ' + por cotizar' : '') : ($o->shipping_pending_quote ? 'Por cotizar' : 'Gratis');
    $totals = array_values(array_filter([
        ['Subtotal', $m($o->subtotal)], (float) $o->discount_total > 0 ? ['Descuento', '−' . $m($o->discount_total), '#b91c1c'] : null,
        ['IVA', $m($o->tax_total)], ['Envío', $ship], ['Total', $m($o->total) . ' ' . ($o->currency ?: 'MXN'), '#c2410c'],
    ]));
    $sent = $emails->where('status', 'sent')->count();
    $failed = $emails->where('status', 'failed')->count();
    $approved = $payments->where('status', 'Aprobado')->count();
@endphp

{{-- ===== Resumen ===== --}}
<div class="pyf-secs" data-sap-tab-panel="resumen">
    @if ($ro)
        <div class="sto-tiles">
            @foreach ([
                ['partidas', 'Total', $m($o->total), $o->currency ?: 'MXN'],
                ['partidas', 'Partidas', $o->items->count(), $o->items->sum('quantity') . ' piezas'],
                ['registro', 'Estatus', $row['status_label'], $step ? 'Paso ' . $step . ' de 5' : 'Fuera del flujo normal'],
                ['pago', 'Pago', $o->paymentMethod?->name ?? 'Sin método', $payments->count() ? $approved . ' de ' . $payments->count() . ' cobros aprobados' : 'Se confirma a mano'],
                ['envio', 'Envío', $shipLabel ?? 'Sin registrar', $o->shipment?->carrier?->name ?? $ship],
                ['correos', 'Correos', $sent . ' enviados', $failed ? $failed . ' con falla' : 'Sin fallas'],
            ] as [$tab, $l, $v, $d])
                <button type="button" class="sto-tile" data-sto-tab="{{ $tab }}"><span class="sto-tile__l">{{ $l }}</span><b class="sto-tile__v" title="{{ $v }}">{{ $v }}</b><span class="sto-tile__d">{{ $d }}</span></button>
            @endforeach
        </div>
        <section class="pyf-sec pyf-sec--main" aria-label="Datos generales">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Datos generales</span></div>
            @include($P . '_kv', ['rows' => array_values(array_filter([
                ['Folio', $o->order_number], ['Estatus', $row['status_label']], ['Creada', $row['date']], ['Tipo de cliente', $o->customer_id ? 'Con cuenta' : 'Invitado'],
                ['Método de pago', $row['pay']], ['Requiere factura', $o->requires_invoice ? 'Sí' : 'No'],
                ['Aceptó términos', $D::dt($o->terms_accepted_at) ?: 'Sin registro'], $o->notes ? ['Notas', $o->notes] : null,
            ]))])
        </section>
    @else
        <section class="pyf-sec pyf-sec--main" aria-label="Estatus de la orden">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Estatus de la orden</span></div>
            <input type="hidden" name="status_from" value="{{ $o->status }}">
            <div class="pyf-grid">
                @include($F, ['fid' => 'status', 'label' => 'Estatus', 'type' => 'select', 'tab' => 'resumen', 'options' => $statusOpts, 'value' => $o->status, 'lock' => count($statusOpts) < 2, 'hint' => count($statusOpts) < 2 ? 'Esta orden ya no cambia de estatus' : 'Solo los pasos permitidos'])
                @if (in_array('cancelado', $row['next'], true))
                    @include($F, ['fid' => 'motivo', 'label' => 'Motivo de cancelación', 'type' => 'select', 'tab' => 'resumen', 'options' => ['' => 'Sin motivo'] + \App\Support\StoreOrderStatus::MOTIVOS, 'value' => '', 'hint' => 'Obligatorio solo si pasa a Cancelado'])
                @endif
                @include($F, ['fid' => 'note', 'label' => 'Nota interna', 'type' => 'area', 'full' => true, 'tab' => 'resumen', 'maxlength' => 2000, 'value' => '', 'hint' => 'Se guarda con el cambio de estatus; obligatoria al regresar un paso. El cliente no la ve.'])
            </div>
            @foreach ($row['cancel_notes'] as $n)<p class="pyf-note">Si la cancelas: {{ $n }}</p>@endforeach
        </section>
    @endif
    <section class="pyf-sec pyf-sec--side" aria-label="Totales">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Totales</span></div>
        @include($P . '_kv', ['rows' => $totals])
    </section>
    <section class="pyf-sec pyf-sec--main" aria-label="Cliente y contacto">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Cliente y contacto</span>
            @if ($client)<a class="lgx-btn" href="{{ $client }}">Ver ficha de cliente</a>@endif</div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'contact_name', 'label' => 'Nombre', 'req' => true, 'full' => true, 'tab' => 'resumen', 'maxlength' => 150, 'value' => $o->contact_name])
            @include($F, ['fid' => 'contact_email', 'label' => 'Correo', 'req' => true, 'tab' => 'resumen', 'maxlength' => 150, 'inputmode' => 'email', 'value' => $o->contact_email, 'hint' => $ro ? '' : 'Ahí llegan los avisos de la orden'])
            @include($F, ['fid' => 'contact_phone', 'label' => 'Teléfono', 'req' => true, 'tab' => 'resumen', 'maxlength' => 30, 'inputmode' => 'tel', 'value' => $o->contact_phone])
        </div>
        @if ($reviewUrl)<span data-rv-request="{{ $reviewUrl }}" hidden></span>{{-- lo abre «Pedir reseña» de la barra --}}@endif
    </section>
</div>

{{-- ===== Partidas ===== --}}
<div class="pyf-secs" data-sap-tab-panel="partidas" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Partidas">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Partidas</span><span class="pyf-sec__meta">{{ $o->items->count() }}</span></div>
        <div class="pyf-tbl-wrap"><table class="pyf-tbl">
            <thead><tr><th>#</th><th>SKU</th><th>Producto</th><th class="is-r">Cantidad</th><th class="is-r">Precio unitario</th><th class="is-r">Importe</th></tr></thead>
            <tbody>
                @foreach ($o->items as $i)
                    <tr><td>{{ $loop->iteration }}</td><td class="pyf-mono">{{ $i->product_sku ?: '—' }}</td>
                        <td>@if ($i->product && ! $i->product->trashed())<a class="pyf-lnk" href="{{ route('admin.products-v2.show', $i->product_id) }}">{{ $i->product_name }}</a>@else{{ $i->product_name }}@endif</td>
                        <td class="is-r">{{ $i->quantity }}</td><td class="is-r">{{ $m($i->unit_price) }}</td><td class="is-r"><b>{{ $m($i->line_total) }}</b></td></tr>
                @endforeach
            </tbody>
        </table></div>
        @unless ($ro)<p class="pyf-note">Las partidas y los importes son los que pagó el cliente: no se editan.</p>@endunless
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Totales de las partidas">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Totales</span></div>
        @include($P . '_kv', ['rows' => $totals])
    </section>
</div>

{{-- ===== Pago ===== --}}
<div class="pyf-secs" data-sap-tab-panel="pago" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Datos de facturación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos de facturación</span>
            @if ($certificate)<a class="lgx-btn" href="{{ $certificate }}">Descargar constancia</a>@else<span class="pyf-sec__meta">Sin constancia fiscal</span>@endif</div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'requires_invoice', 'label' => 'Factura', 'type' => 'switch', 'tab' => 'pago', 'value' => (bool) $o->requires_invoice, 'onT' => 'Requiere factura', 'offT' => 'No la pidió'])
            @include($F, ['fid' => 'rfc', 'label' => 'RFC', 'mono' => true, 'tab' => 'pago', 'maxlength' => 13, 'value' => $o->rfc])
            @include($F, ['fid' => 'razon_social', 'label' => 'Razón social', 'full' => true, 'tab' => 'pago', 'maxlength' => 150, 'value' => $o->razon_social])
            @include($F, ['fid' => 'regimen_fiscal', 'label' => 'Régimen fiscal', 'type' => 'select', 'tab' => 'pago', 'options' => $regimenes, 'value' => $o->regimen_fiscal])
            @include($F, ['fid' => 'uso_cfdi', 'label' => 'Uso de CFDI', 'type' => 'select', 'tab' => 'pago', 'options' => $usos, 'value' => $o->uso_cfdi])
            @include($F, ['fid' => 'cp_fiscal', 'label' => 'C.P. fiscal', 'tab' => 'pago', 'maxlength' => 5, 'inputmode' => 'numeric', 'value' => $o->cp_fiscal])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Pago">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Pago</span></div>
        @include($P . '_kv', ['rows' => [['Método', $row['pay']], ['Total', $m($o->total) . ' ' . ($o->currency ?: 'MXN')], ['Cobros en línea', (string) $payments->count()]]])
    </section>
    <section class="pyf-sec pyf-sec--wide" aria-label="Cobros">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Cobros de Mercado Pago</span><span class="pyf-sec__meta">{{ $payments->count() }}</span></div>
        @if ($payments->isEmpty())
            <p class="pyf-empty">Este método no cobra en línea: el pago se confirma a mano pasando la orden a «Pagado».</p>
        @else
            <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                <thead><tr><th>Id del pago</th><th>Medio</th><th>Plazo</th><th class="is-r">Importe</th><th>Estado</th><th>Detalle</th><th>Pagado</th></tr></thead>
                <tbody>
                    @foreach ($payments as $p)
                        <tr><td class="pyf-mono">{{ $p['id'] }}</td><td>{{ $p['method'] }}</td><td>{{ $p['months'] }}</td><td class="is-r"><b>{{ $p['amount'] }}</b></td>
                            <td><span class="pv-pill pv-pill--{{ $p['tone'] }}">{{ $p['status'] }}</span></td><td>{{ $p['detail'] }}</td><td>{{ $D::dt($p['paid'], '—') }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
            <p class="pyf-note">Las devoluciones se hacen en Mercado Pago; aquí solo se registra el estatus.</p>
        @endif
    </section>
</div>

{{-- ===== Envío ===== --}}
<div class="pyf-secs" data-sap-tab-panel="envio" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Dirección de envío">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Dirección de envío</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'shipping_address_line1', 'label' => 'Calle y número', 'req' => true, 'tab' => 'envio', 'maxlength' => 255, 'value' => $o->shipping_address_line1])
            @include($F, ['fid' => 'shipping_address_line2', 'label' => 'Colonia', 'tab' => 'envio', 'maxlength' => 255, 'value' => $o->shipping_address_line2])
            @include($F, ['fid' => 'shipping_city', 'label' => 'Ciudad', 'req' => true, 'tab' => 'envio', 'maxlength' => 100, 'value' => $o->shipping_city])
            @include($F, ['fid' => 'shipping_state', 'label' => 'Estado', 'req' => true, 'type' => 'select', 'tab' => 'envio', 'options' => $estados, 'value' => $o->shipping_state])
            @include($F, ['fid' => 'shipping_postal_code', 'label' => 'Código postal', 'req' => true, 'tab' => 'envio', 'maxlength' => 5, 'inputmode' => 'numeric', 'value' => $o->shipping_postal_code])
            @include($F, ['fid' => 'shipping_reference', 'label' => 'Referencias', 'tab' => 'envio', 'maxlength' => 255, 'value' => $o->shipping_reference])
        </div>
    </section>
    @if ($o->shipment)
        @php $s = $o->shipment; @endphp
        <section class="pyf-sec pyf-sec--side" aria-label="Envío">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Envío</span>@if ($shipUrl)<a class="lgx-btn" href="{{ $shipUrl }}">Abrir en Envíos</a>@endif</div>
            @include($P . '_kv', ['rows' => [
                ['Estatus', $shipLabel], ['Paquetería', $s->carrier?->name ?? 'Sin paquetería'], ['Guía', $s->guia], ['Fecha de envío', $D::d($s->fecha_envio, '—')],
                ['Entrega estimada', $D::d($s->eta, '—')], ['Bultos', (string) $s->bultos], ['Peso', $s->peso !== null ? (float) $s->peso . ' kg' : '—'], ['Costo', $s->costo !== null ? $m($s->costo) : '—'],
            ]])
        </section>
        <section class="pyf-sec pyf-sec--wide" aria-label="Seguimiento del envío">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Seguimiento del envío</span></div>
            <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                <thead><tr><th>Fecha</th><th>Estatus</th><th>Nota</th><th>Quién</th></tr></thead>
                <tbody>
                    @foreach ($s->statusLogs as $l)
                        <tr><td>{{ $D::dt($l->created_at) }}</td><td>{{ \App\Support\ShipmentStatus::META[$l->to_status]['label'] ?? $l->to_status }}</td><td>{{ $l->note ?: '—' }}</td>
                            <td>{{ \App\Support\LogisticsV2\Grid::userName($l->changedBy) ?: 'Sistema' }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </section>
    @elseif (! $ro && $can['ship'])
        <section class="pyf-sec pyf-sec--side" aria-label="Registrar envío">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Registrar envío</span><span class="pyf-sec__meta">Opcional</span></div>
            <div class="pyf-grid pyf-grid--1">
                @include($F, ['fid' => 'carrier_id', 'label' => 'Paquetería', 'type' => 'select', 'tab' => 'envio', 'options' => $carriers, 'value' => ''])
                @include($F, ['fid' => 'guia', 'label' => 'Número de guía', 'mono' => true, 'tab' => 'envio', 'maxlength' => 80, 'value' => '', 'hint' => 'Mínimo 8 caracteres'])
                @include($F, ['fid' => 'fecha_envio', 'label' => 'Fecha de envío', 'type' => 'date', 'tab' => 'envio', 'value' => now()->toDateString()])
                @include($F, ['fid' => 'eta', 'label' => 'Entrega estimada', 'type' => 'date', 'tab' => 'envio', 'value' => null])
                @include($F, ['fid' => 'bultos', 'label' => 'Bultos', 'tab' => 'envio', 'inputmode' => 'numeric', 'value' => '1'])
                @include($F, ['fid' => 'peso', 'label' => 'Peso (kg)', 'tab' => 'envio', 'inputmode' => 'decimal', 'value' => ''])
                @include($F, ['fid' => 'costo', 'label' => 'Costo del envío', 'tab' => 'envio', 'inputmode' => 'decimal', 'value' => ''])
            </div>
            <p class="pyf-note">Se registra solo si eliges paquetería y escribes la guía. Para avisar al cliente, pasa la orden a «Enviado».</p>
        </section>
    @else
        <section class="pyf-sec pyf-sec--side" aria-label="Envío">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Envío</span></div>
            <p class="pyf-empty">Aún no se registra el envío.{{ $ro && $can['ship'] && $can['edit'] ? ' Hazlo con «Editar».' : '' }}</p>
        </section>
    @endif
</div>

{{-- ===== Correos ===== --}}
<div class="pyf-secs" data-sap-tab-panel="correos" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Correos de la orden">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Correos de la orden</span><span class="pyf-sec__meta">{{ $emails->count() }}</span><a class="lgx-btn" href="{{ route('admin.order-emails-v2.index') }}">Configurar correos</a></div>
        @include('admin.order-emails-v2._log', ['logs' => $emails, 'withOrder' => false, 'canResend' => $ro && $can['edit']])
    </section>
</div>

{{-- ===== Registro ===== --}}
<div class="pyf-secs" data-sap-tab-panel="registro" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Historial de estatus">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de estatus</span><span class="pyf-sec__meta">{{ $o->statusLogs->count() }}</span></div>
        @include($P . '_timeline', ['empty' => 'Sin cambios de estatus desde que se creó.', 'items' => $o->statusLogs->map(fn ($l) => [
            $D::dt($l->created_at), \App\Support\LogisticsV2\Grid::userName($l->changedBy) ?: 'Sistema',
            ($l->from_status ? \App\Http\Controllers\Backend\StoreOrdersV2\OrderCatalog::label($l->from_status) . ' → ' : '') . \App\Http\Controllers\Backend\StoreOrdersV2\OrderCatalog::label($l->to_status)
                . ($l->motivo ? ' · ' . (\App\Support\StoreOrderStatus::MOTIVOS[$l->motivo] ?? $l->motivo) : '') . ($l->note ? ' · ' . $l->note : ''),
            \App\Support\StoreOrderStatus::META[$l->to_status]['color'] ?? '#9ca3af',
        ])->all()])
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Datos del registro">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos del registro</span></div>
        @include($P . '_kv', ['rows' => [['Folio', $o->order_number], ['Creada', $row['date']], ['Última modificación', $D::dt($o->updated_at)], ['Origen', 'Checkout de la tienda']]])
    </section>
    <section class="pyf-sec pyf-sec--wide" aria-label="Actividad">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Actividad</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
        @include($P . '_timeline', ['items' => $history])
    </section>
</div>

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/store-orders.css') }}?v={{ @filemtime(public_path('css/admin/sap/store-orders.css')) }}">
    @if ($reviewUrl)<link rel="stylesheet" href="{{ asset('css/admin/sap/product-reviews.css') }}?v={{ @filemtime(public_path('css/admin/sap/product-reviews.css')) }}">@endif
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/store-orders.js') }}?v={{ @filemtime(public_path('js/admin/sap/store-orders.js')) }}"></script>
    @if ($reviewUrl)<script defer src="{{ asset('js/admin/product-reviews-request.js') }}?v={{ @filemtime(public_path('js/admin/product-reviews-request.js')) }}"></script>@endif
@endpush
