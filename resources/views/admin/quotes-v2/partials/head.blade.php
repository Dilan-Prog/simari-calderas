{{-- Zona 1 · Cabecera (Cotizacion-crear.dc.html §1a-1c): franja «Datos de cabecera» con estatus, avance y flujo de
     documentos; línea compacta (folio, cliente, contacto, fecha, vigencia, vendedor) y las 13 pestañas de cabecera.
     Se omite «Clase» (decisión aprobada). --}}
@php
    $cust = $q['customer'] ?? null;
    $contact = $q['contact'] ?? null;
    $custParams = $cust ? ['customer_id' => $cust['id']] : [];
    $mon = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $docDate = $q['created_at'] ?? $doc['today'];
    $docDateTxt = substr($docDate, 8, 2) . ' ' . $mon[(int) substr($docDate, 5, 2) - 1] . ' ' . substr($docDate, 0, 4);
    $sellerName = $isCreate ? $doc['seller']['name'] : ($q['created_by']['name'] ?? '—');

    [$chipText, $chipTone] = $isCreate ? ['Borrador sin guardar', 'warn'] : [($q['status_label'] ?? $status), ($q['status_tone'] ?? 'neu')];

    // Flujo de documentos: la cotización y lo que generó (DocumentFlow) + pasos futuros punteados.
    $typeTab = ['quote' => 'status', 'sales_order' => 'pedido', 'material_delivery' => 'pedido', 'shipment' => 'envio', 'pickup' => 'envio',
        'receivable' => 'cxc', 'payment' => 'cxc', 'technical_service' => 'servicio', 'project' => 'proyecto'];
    $steps = [[
        'label' => 'Cotización', 'folio' => $isCreate ? 'Nueva' : $folio,
        'sub' => $isCreate ? 'Sin guardar' : ($q['status_label'] ?? ''), 'tab' => 'status', 'state' => 'cur', 'url' => null,
    ]];
    $seen = [];
    foreach (($q['flow'] ?? []) as $n) {
        if (! empty($n['current']) || ($n['type'] ?? '') === 'quote') continue;
        $seen[$n['type']] = true;
        $steps[] = ['label' => $n['label'], 'folio' => $n['number'], 'sub' => (string) ($n['status'] ?? ''), 'tab' => $typeTab[$n['type']] ?? 'status', 'state' => 'done', 'url' => $n['url'] ?? null];
    }
    if (empty($seen['sales_order'])) {
        foreach (($q['sales_orders'] ?? []) as $so) {
            $seen['sales_order'] = true;
            $steps[] = ['label' => 'Pedido', 'folio' => $so['number'], 'sub' => (string) $so['status'], 'tab' => 'pedido', 'state' => 'done', 'url' => null];
        }
    }
    $closed = in_array($status, ['rejected', 'expired'], true);
    foreach ([['sales_order', 'Pedido', 'PED-…', 'pedido'], ['material_delivery', 'Entrega', 'ENT-…', 'pedido'], ['receivable', 'Factura / CxC', 'CXC-…', 'cxc'], ['technical_service', 'Servicio', 'SVC-…', 'servicio']] as [$t, $l, $f, $tab]) {
        if (empty($seen[$t]) && ! $closed) {
            $steps[] = ['label' => $l, 'folio' => $f, 'sub' => 'Se generará al aceptar', 'tab' => $tab, 'state' => 'future', 'url' => null, 'type' => $t];
        }
    }
@endphp
<section class="qd-head" id="qdHead" aria-label="Cabecera de la cotización">
    <div class="qd-head__bar">
        <button type="button" class="qd-zt" id="qdHeadToggle" aria-expanded="true" aria-label="Plegar cabecera" title="Plegar cabecera">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 15-6-6-6 6"/></svg>
        </button>
        <b class="qd-head__title">Datos de cabecera</b>
        <span class="qd-chip" data-tone="{{ $chipTone }}" id="qdStatusChip" title="Estatus del documento"><span class="qd-chip__dot"></span><span data-text>{{ $chipText }}</span></span>
        <span class="qd-prog" id="qdProgress" title="Secciones obligatorias completas">
            <span class="qd-prog__segs">
                @foreach (['Cabecera (cliente y vigencia)' => 'line', 'Partidas' => 'items', 'Condiciones comerciales' => 'condiciones', 'Facturación (CFDI)' => 'facturacion', 'Cuentas por cobrar' => 'cxc'] as $sl => $sk)
                    <button type="button" class="qd-prog__seg" data-sec="{{ $sk }}" title="{{ $sl }}" aria-label="{{ $sl }}"></button>
                @endforeach
            </span><span data-n>0 de 5</span>
        </span>
        <span class="qd-muted" id="qdFolded" hidden>· pestañas plegadas</span>
        <nav class="qd-flow" aria-label="Flujo de documentos" id="qdFlow">
            <span class="qd-flow__lbl">FLUJO</span>
            @foreach ($steps as $i => $s)
                @if ($i)<span class="qd-flow__arr" aria-hidden="true">›</span>@endif
                <button type="button" class="qd-fstep is-{{ $s['state'] }}" data-tab="{{ $s['tab'] }}" @if (! empty($s['type'])) data-type="{{ $s['type'] }}" @endif
                        title="{{ $s['label'] }} {{ $s['folio'] }} · {{ $s['sub'] }} — abrir en la cabecera">
                    <span class="qd-fstep__dot"></span><span class="qd-fstep__t">{{ $s['label'] }}</span><span class="qd-fstep__f" @if ($s['state'] === 'cur') id="qdFlowFolio" @endif>{{ $s['folio'] }}</span>
                </button>
            @endforeach
        </nav>
    </div>

    @if ($isEdit)
        {{-- Banda «Modo edición» (solo Editar). --}}
        <div class="qd-editband" id="qdEditBand">
            <b>Editando {{ $folio }}</b>
            <span class="qd-editband__txt" data-text>Sin cambios: lo que edites aquí se guarda sobre {{ $folio }}.</span>
            <span class="qd-chip" data-tone="warn" data-count hidden><span class="qd-chip__dot"></span><span>Cambios sin guardar</span></span>
        </div>
    @endif

    <div class="qd-line" id="qdLine">
        <span class="qd-lf">
            <span class="qd-lf__l">FOLIO</span>
            <span class="qd-ro qd-mono {{ $folio ? '' : 'is-empty' }}" id="qdFolio">{{ $folio ?: 'Se asigna al guardar' }}</span>
        </span>
        <span class="qd-lf qd-lf--client" id="fld-customer_id" data-field="customer_id" data-tab="line">
            <x-sap.f4-field class="qd-inl" id="f4-customer_id" name="customer_id" label="CLIENTE" entity="customers" :url="$f4('customers')"
                :value="$cust['id'] ?? null" :display="$cust['label'] ?? null" required :disabled="$ro" :allow-create="! empty($perm['create_customer'])"
                placeholder="Buscar cliente por nombre o RFC…" clear-label="Limpiar cliente" title="Seleccionar cliente" />
            <span class="qd-rfcchip {{ ($cust['rfc'] ?? '') ? '' : 'is-bad' }}" id="qdRfcChip" title="RFC del cliente">{{ ($cust['rfc'] ?? '') ?: 'Sin RFC' }}</span>
            <span class="qd-credit" id="qdCreditIcon" tabindex="0" hidden aria-label="Crédito del cliente">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 7h20v10H2zM12 12h.01"/></svg>
            </span>
        </span>
        <span class="qd-lf" id="fld-contact_id" data-field="contact_id" data-tab="line">
            <x-sap.f4-field class="qd-inl" id="f4-contact_id" name="contact_id" label="CONTACTO" entity="contacts" :url="$f4('contacts')"
                :value="$contact['id'] ?? null" :display="$contact['label'] ?? null" :params="$custParams" :disabled="$ro"
                placeholder="Elegir… (F4)" clear-label="Limpiar contacto" title="Seleccionar contacto" />
        </span>
        <span class="qd-lf">
            <span class="qd-lf__l">FECHA DOC.</span>
            <span class="qd-ro">{{ $docDateTxt }}</span>
        </span>
        <span class="qd-lf" id="fld-valid_until" data-field="valid_until" data-tab="line">
            <label class="qd-lf__l" for="qd-valid">VIGENCIA <span class="qd-req" aria-hidden="true">*</span></label>
            @include('admin.quotes-v2.partials.date', ['name' => 'valid_until', 'id' => 'qd-valid', 'title' => 'Vigencia', 'value' => $v['valid_until'], 'minToday' => ! $ro && $status !== 'accepted', 'disabled' => $ro, 'required' => true, 'bind' => 'valid_until'])
        </span>
        <span class="qd-lf">
            <span class="qd-lf__l">VENDEDOR</span>
            <span class="qd-ro" title="Se asigna solo con la cuenta que creó la cotización; no se elige otro vendedor."><b>{{ $sellerName }}</b></span>
        </span>
    </div>
    <div class="qd-lineerr" id="qdLineErr" hidden></div>

    {{-- Datos del destinatario que guarda la cotización (guest_*): se llenan del cliente y del contacto. --}}
    <input type="hidden" name="guest_name" value="{{ $q['guest_name'] ?? ($contact['label'] ?? ($cust['name'] ?? '')) }}">
    <input type="hidden" name="guest_email" value="{{ $q['guest_email'] ?? ($contact['email'] ?? ($cust['email'] ?? '')) }}">
    <input type="hidden" name="guest_phone" value="{{ $q['guest_phone'] ?? ($contact['phone'] ?? ($cust['phone'] ?? '')) }}">
    <input type="hidden" name="guest_company" value="{{ $q['guest_company'] ?? ($cust['company'] ?? '') }}">

    <div class="qd-tabsrow" id="qdTabsRow">
        <button type="button" class="qd-tarr" data-scroll="-1" aria-label="Pestañas anteriores" title="Pestañas anteriores">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        </button>
        <div class="qd-tabs" id="qdTabs" role="tablist" aria-label="Pestañas de cabecera">
            @foreach ($tabs as [$tk, $tl, $ti])
                <button type="button" class="qd-tab" role="tab" id="qd-tab-{{ $tk }}" data-qd-tab="{{ $tk }}"
                        aria-selected="{{ $tk === $activeTab ? 'true' : 'false' }}" tabindex="{{ $tk === $activeTab ? '0' : '-1' }}" aria-controls="qd-panel-{{ $tk }}">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $ti }}"/></svg>
                    {{ $tl }}
                    <span class="qd-tab__count" data-count hidden></span>
                    <span class="qd-tab__done" data-done hidden title="Sección completa"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></span>
                    <span class="qd-tab__dot" data-dot hidden></span>
                    <span class="qd-tab__err" data-err hidden title="Errores en esta pestaña"></span>
                    @if ($isCreate && in_array($tk, ['cxc', 'pedido', 'servicio'], true))
                        <span class="qd-tab__pre" title="Documento futuro: se preconfigura desde aquí">al aceptar</span>
                    @endif
                    @if ($tk === 'aprobacion')<span class="qd-badge">Próximamente</span>@endif
                </button>
            @endforeach
        </div>
        <button type="button" class="qd-tarr" data-scroll="1" aria-label="Más pestañas" title="Más pestañas">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
        </button>
    </div>

    <div class="qd-panels" id="qdPanels">
        @include('admin.quotes-v2.partials.tab-condiciones')
        @include('admin.quotes-v2.partials.tab-facturacion')
        @include('admin.quotes-v2.partials.tab-cxc')
        @include('admin.quotes-v2.partials.tab-envio')
        @include('admin.quotes-v2.partials.tab-interlocutor')
        @include('admin.quotes-v2.partials.tab-pedido')
        @include('admin.quotes-v2.partials.tab-servicio')
        @include('admin.quotes-v2.partials.tab-proyecto')
        @include('admin.quotes-v2.partials.tab-seguimiento')
        @include('admin.quotes-v2.partials.tab-otros')
    </div>
</section>
