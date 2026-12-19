{{-- Envíos v2 · paneles de la ficha (M.tabs de Logistica-shipments.dc.html). Variables de ShipmentsV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $lockRecipient = ! $b2b; // en envíos de tienda el destinatario viene de la orden
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Requisición y paquetería">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Requisición y paquetería</span></div>
        <div class="pyf-grid">
            @if ($create)
                @include($F, ['fid' => 'source', 'label' => 'Requisición B2B o cotización', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $s->shippable_type ? $s->shippable_type . ':' . $s->shippable_id : '',
                    'options' => $sources, 'hint' => 'Buscar PED-… o COT-… (los envíos de tienda se crean desde la orden)'])
            @else
                @include($F, ['fid' => 'source_ro', 'label' => $b2b ? 'Requisición B2B o cotización' : 'Orden de tienda', 'tab' => 'general', 'value' => $number, 'mono' => true, 'lock' => true])
            @endif
            @include($F, ['fid' => 'order_number_ref', 'label' => 'Número de requisición / referencia', 'tab' => 'general', 'mono' => true, 'maxlength' => 60, 'value' => $s->order_number_ref, 'ro' => $ro, 'lock' => $lockRecipient,
                'hint' => $create ? 'Vacío: se usa el folio de la requisición o cotización' : ''])
            @include($F, ['fid' => 'carrier_id', 'label' => 'Paquetería', 'type' => 'select', 'tab' => 'general', 'value' => (string) $s->carrier_id, 'options' => $carriers, 'ro' => $ro, 'display' => $s->carrier?->name ?? 'Sin transportista'])
            @include($F, ['fid' => 'guia', 'label' => 'Guía', 'req' => true, 'tab' => 'general', 'mono' => true, 'maxlength' => 80, 'value' => $s->guia, 'ro' => $ro])
            @include($F, ['fid' => 'fecha_envio', 'label' => 'Fecha de envío', 'type' => 'date', 'req' => true, 'tab' => 'general', 'value' => $s->fecha_envio, 'ro' => $ro, 'hint' => $ro ? '' : 'DD/MM/AAAA · F4 abre el calendario'])
            @include($F, ['fid' => 'eta', 'label' => 'Entrega estimada', 'type' => 'date', 'tab' => 'general', 'value' => $s->eta, 'ro' => $ro])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Origen">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Origen</span></div>
        @include('admin.logistics-v2.partials._kv', ['rows' => [
            ['Creado desde', $create ? 'Envío B2B' : ($b2b ? 'Envío B2B (' . ($s->shippable_type === 'quote' ? 'cotización' : 'requisición') . ')' : 'Orden de tienda')],
            ['Autorizó', $s->authorizedBy ? \App\Support\LogisticsV2\Grid::userName($s->authorizedBy) : '—'],
            ['Creó', $s->createdBy ? \App\Support\LogisticsV2\Grid::userName($s->createdBy) : ($create ? \App\Support\LogisticsV2\Grid::userName(auth()->user()) : '—')],
            ['Registrado', $create ? 'Al guardar' : \App\Support\SapDate::dt($s->created_at)],
        ]])
        <p class="pyf-note">Al cambiar el estatus del envío a «Entregado» la orden de tienda también avanza si aplica.</p>
    </section>
</div>

{{-- ===== Destinatario ===== --}}
<div class="pyf-secs" data-sap-tab-panel="destinatario" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Quién recibe">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Quién recibe</span>@if ($lockRecipient)<span class="pyf-sec__meta">Datos de la orden de tienda (se cambian en la orden)</span>@endif</div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'recipient_name', 'label' => 'Persona que recibe', 'req' => true, 'tab' => 'destinatario', 'maxlength' => 160, 'value' => $who, 'ro' => $ro, 'lock' => $lockRecipient])
            @include($F, ['fid' => 'recipient_company', 'label' => 'Empresa que recibe', 'tab' => 'destinatario', 'maxlength' => 160, 'value' => $comp, 'ro' => $ro, 'lock' => $lockRecipient])
            @include($F, ['fid' => 'recipient_phone', 'label' => 'Teléfono', 'tab' => 'destinatario', 'mono' => true, 'maxlength' => 40, 'value' => $phone, 'ro' => $ro, 'lock' => $lockRecipient])
            @include($F, ['fid' => 'recipient_email', 'label' => 'Correo', 'tab' => 'destinatario', 'maxlength' => 160, 'value' => $email, 'ro' => $ro, 'lock' => $lockRecipient])
            @include($F, ['fid' => 'origin_address', 'label' => 'Dirección de salida', 'type' => 'area', 'full' => true, 'tab' => 'destinatario', 'maxlength' => 1000, 'value' => $s->origin_address, 'ro' => $ro, 'lock' => $lockRecipient])
            @include($F, ['fid' => 'delivery_address', 'label' => 'Dirección de entrega', 'type' => 'area', 'req' => true, 'full' => true, 'tab' => 'destinatario', 'maxlength' => 1000,
                'value' => $b2b ? $s->delivery_address : implode(', ', array_filter([$s->storeOrder?->shipping_address_line1, $s->storeOrder?->shipping_address_line2, $s->storeOrder?->shipping_city, $s->storeOrder?->shipping_state, $s->storeOrder?->shipping_postal_code])),
                'ro' => $ro, 'lock' => $lockRecipient])
        </div>
    </section>
</div>

{{-- ===== Paquete ===== --}}
<div class="pyf-secs" data-sap-tab-panel="paquete" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Bultos, peso y costo">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Bultos, peso y costo</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'bultos', 'label' => 'Bultos', 'req' => true, 'tab' => 'paquete', 'mono' => true, 'inputmode' => 'numeric', 'value' => $s->bultos, 'ro' => $ro])
            @include($F, ['fid' => 'peso', 'label' => 'Peso (kg)', 'tab' => 'paquete', 'mono' => true, 'inputmode' => 'decimal', 'value' => $s->peso !== null ? rtrim(rtrim(number_format((float) $s->peso, 2, '.', ''), '0'), '.') : '', 'ro' => $ro])
            @include($F, ['fid' => 'costo', 'label' => 'Costo del envío (MXN)', 'tab' => 'paquete', 'mono' => true, 'inputmode' => 'decimal', 'value' => $s->costo !== null ? number_format((float) $s->costo, 2, '.', '') : '', 'ro' => $ro])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side lgx-soon" aria-label="Contenido">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Contenido</span><span class="sap-soon lgx-soon__chip">Propuesta</span></div>
        <p class="pyf-empty">Propuesta: listar las partidas de la orden que van en el envío. Hoy el envío no guarda sus partidas.</p>
    </section>
</div>

@unless ($create)
    {{-- ===== Seguimiento ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="seguimiento" hidden>
        <section class="pyf-sec pyf-sec--main" aria-label="Actualizar estatus" data-lgx-status>
            <div class="pyf-sec__h"><span class="pyf-sec__t">Actualizar estatus</span><span class="pyf-sec__meta">Actual: {{ \App\Http\Controllers\Backend\ShipmentsV2\ShipmentCatalog::label($s->status) }}</span></div>
            @if (! $next)
                <p class="pyf-empty">El envío ya fue entregado: no cambia de estatus.</p>
            @elseif (! $canEdit)
                <p class="pyf-empty">Tu rol no puede cambiar el estatus del envío.</p>
            @else
                <div class="pyf-grid">
                    <div class="pyf-fld" data-fid="st_status" data-tab="seguimiento">
                        <label class="pyf-fld__l" for="fld-st_status">Nuevo estatus</label>
                        <select id="fld-st_status" class="pyf-in" data-f4 data-f4-block data-st="status">
                            @foreach ($next as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select>
                        <span class="pyf-fld__msg" id="msg-st_status" role="alert" hidden></span>
                    </div>
                    <div class="pyf-fld" data-fid="st_motivo" data-tab="seguimiento">
                        <label class="pyf-fld__l" for="fld-st_motivo">Motivo (solo incidencia)</label>
                        <select id="fld-st_motivo" class="pyf-in" data-f4 data-f4-block data-st="motivo">
                            <option value="">Sin motivo</option>
                            @foreach ($motivos as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select>
                        <span class="pyf-fld__msg" id="msg-st_motivo" role="alert" hidden></span>
                    </div>
                    <div class="pyf-fld is-full" data-fid="st_note" data-tab="seguimiento">
                        <label class="pyf-fld__l" for="fld-st_note">Nota</label>
                        <textarea id="fld-st_note" class="pyf-in pyf-in--area" rows="2" maxlength="2000" data-st="note"></textarea>
                        <span class="pyf-fld__hint">Obligatoria para marcar incidencia</span>
                        <span class="pyf-fld__msg" id="msg-st_note" role="alert" hidden></span>
                    </div>
                </div>
                <div class="lgx-actrow"><button type="button" class="pyf-act lgx-act--pri" data-lgx-status-go>Cambiar estatus</button></div>
            @endif
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Bitácora de estatus">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Bitácora de estatus</span><span class="pyf-sec__meta">{{ count($timeline) }}</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $timeline])
            <p class="pyf-note">@if ($track)Rastreo: <a class="pyf-lnk" href="{{ $track }}" target="_blank" rel="noopener">{{ $track }}</a>@else Sin paquetería con URL de rastreo o sin guía no hay enlace de rastreo.@endif</p>
        </section>
    </div>

    {{-- ===== Orden ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="orden" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Documento relacionado">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Documento relacionado</span></div>
            @include('admin.logistics-v2.partials._kv', ['rows' => [
                ['Tipo', $b2b ? ($s->shippable_type === 'quote' ? 'Cotización' : 'Requisición B2B') : 'Orden de tienda'],
                ['Folio', $number ?: '—', null, $source],
                ['Cliente', ($comp ?: $who) ?: '—'],
                ['Estatus de la orden', $s->storeOrder ? ucfirst(str_replace('_', ' ', (string) $s->storeOrder->status)) : ($s->status === 'entregado' ? 'Entregada' : 'En envío')],
            ]])
        </section>
    </div>

    {{-- ===== Notificaciones (propuesta) ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="notificaciones" hidden>
        @include('admin.logistics-v2.partials._soon', ['title' => 'Avisos al cliente', 'text' => 'Propuesta: ver aquí los avisos que recibió el cliente sobre este envío (correo con guía y rastreo, WhatsApp de entrega). Hoy no existe en el sistema.'])
    </div>
@endunless
