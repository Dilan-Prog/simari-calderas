{{-- Zona 1 · Cabecera del pedido (Pedido-crear.dc.html): franja «Datos de cabecera» con estado, avance de entrega y FLUJO;
     dos líneas compactas (folio, cliente, fecha doc., entrega solicitada, vendedor / contacto, cot. origen, OC del cliente,
     almacén, estado) y las pestañas de cabecera. Lo anima orders-doc.js. --}}
@php
    $cust = $o['customer'] ?? null;
    $contact = $o['contact'] ?? null;
    $po = $o['customer_purchase_order'] ?? null;
    $wh = $o['warehouse'] ?? null;
    $whId = $o['warehouse_id'] ?? ($wh['id'] ?? null);
    if (! $wh && $whId) {
        $wh = collect($cat['warehouses'] ?? [])->firstWhere('id', $whId);
    }
    $whLabel = $wh ? trim((($wh['code'] ?? '') !== '' ? $wh['code'] . ' · ' : '') . ($wh['name'] ?? '')) : ($whId ? 'Almacén #' . $whId : null);
    $custParams = $cust ? ['customer_id' => $cust['id']] : [];
    $mon = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $fmtD = function ($iso) use ($mon) {
        if (! $iso || ! preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $iso)) return null;
        $iso = substr((string) $iso, 0, 10);
        return substr($iso, 8, 2) . ' ' . $mon[(int) substr($iso, 5, 2) - 1] . ' ' . substr($iso, 0, 4);
    };
    $docDate = $o['created_at'] ?? ($doc['today'] ?? now()->toDateString());
    $createdBy = $o['created_by'] ?? null;
    $sellerName = is_array($createdBy) ? ($createdBy['name'] ?? null) : $createdBy;
    if ($isCreate) $sellerName = \App\Services\Quotes\QuoteV2Presenter::userName(auth()->user());
    $sellerName = $sellerName ?: '—';

    [$chipText, $chipTone] = $isCreate ? ['Nuevo', 'warn'] : [($o['status_label'] ?? $status ?? '—'), ($o['status_tone'] ?? 'neu')];
    $quote = $o['quote'] ?? null;
    $quoteId = $quote['id'] ?? ($o['quote_id'] ?? null);
    $quoteNum = $quote['number'] ?? ($quote['quote_number'] ?? null);
    $quoteUrl = $quoteId && ! empty($u['quoteShowTpl']) ? str_replace('__ID__', $quoteId, $u['quoteShowTpl']) : null;

    // Avance de entrega y entregas registradas (para el FLUJO).
    $qtyO = 0; $qtyD = 0; $nDlv = 0;
    foreach (($o['items'] ?? []) as $it) {
        $qtyO += (int) ($it['qty_ordered'] ?? 0);
        $qtyD += (int) ($it['qty_delivered'] ?? 0);
        $nDlv += count($it['deliveries'] ?? []) + (! empty($it['legacy_delivered']) ? 1 : 0);
    }
    $pct = $qtyO > 0 ? (int) floor($qtyD * 100 / $qtyO) : 0;
    $cancelled = $status === 'cancelado';
@endphp
<section class="qd-head" id="odHead" aria-label="Cabecera del pedido">
    <div class="qd-head__bar">
        <button type="button" class="qd-zt" id="odHeadToggle" aria-expanded="true" aria-label="Plegar cabecera" title="Plegar cabecera">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 15-6-6-6 6"/></svg>
        </button>
        <b class="qd-head__title">Datos de cabecera</b>
        <span class="qd-chip" data-tone="{{ $chipTone }}" id="odStatusChip" title="Estado del pedido"><span class="qd-chip__dot"></span><span data-text>{{ $chipText }}</span></span>
        @unless ($isCreate)
            <span class="od-prog" title="Avance de entrega: entregada ÷ pedida">
                <span class="od-prog__bar"><i id="odDlvBar" style="width: {{ $pct }}%"></i></span>
                <span class="qd-muted" id="odDlvPct">{{ $pct }} % entregado</span>
            </span>
        @endunless
        <span class="qd-muted" id="odFolded" hidden>· pestañas plegadas</span>
        <nav class="qd-flow" aria-label="Flujo de documentos" id="odFlow">
            <span class="qd-flow__lbl">FLUJO</span>
            <button type="button" class="qd-fstep is-done" id="odFlowQuote" data-tab="comercial" @if ($quoteUrl) data-url="{{ $quoteUrl }}" @endif @unless ($quoteId) hidden @endunless
                    title="Cotización de referencia — abrir Datos comerciales (Ctrl+clic abre la cotización)">
                <span class="qd-fstep__dot"></span><span class="qd-fstep__t">Cotización</span><span class="qd-fstep__f">{{ $quoteNum }}</span>
            </button>
            <span class="qd-flow__arr" id="odFlowQuoteArr" aria-hidden="true" @unless ($quoteId) hidden @endunless>›</span>
            <button type="button" class="qd-fstep is-cur" data-tab="status" title="Pedido {{ $folio ?: 'nuevo' }} · {{ $chipText }}">
                <span class="qd-fstep__dot"></span><span class="qd-fstep__t">Pedido</span><span class="qd-fstep__f">{{ $folio ?: 'Nuevo' }}</span>
            </button>
            <span class="qd-flow__arr" aria-hidden="true">›</span>
            <button type="button" class="qd-fstep {{ $nDlv ? 'is-done' : 'is-future' }}" data-tab="entrega"
                    title="{{ $nDlv ? 'Entregas registradas: ' . $nDlv . ' · ' . $pct . ' % entregado' : ($cancelled ? 'Pedido cancelado: sin entregas' : 'Se generan al registrar entregas') }}">
                <span class="qd-fstep__dot"></span><span class="qd-fstep__t">Entrega</span><span class="qd-fstep__f">{{ $nDlv ? $nDlv . ' · ' . $pct . ' %' : 'ENT-…' }}</span>
            </button>
            @unless ($cancelled)
                <span class="qd-flow__arr" aria-hidden="true">›</span>
                <button type="button" class="qd-fstep is-future" data-tab="status" title="Se generará al facturar el pedido">
                    <span class="qd-fstep__dot"></span><span class="qd-fstep__t">Factura / CxC</span><span class="qd-fstep__f">CXC-…</span>
                </button>
            @endunless
        </nav>
    </div>

    @if ($isEdit)
        <div class="qd-editband" id="odEditBand">
            <b>Editando {{ $folio }}</b>
            <span class="qd-editband__txt" data-text>Sin cambios · las partidas con entregas no se borran y su cantidad no baja de lo entregado.</span>
            <span class="qd-chip" data-tone="warn" data-count hidden><span class="qd-chip__dot"></span><span>Cambios sin guardar</span></span>
        </div>
    @endif

    <div class="qd-line" id="odLine">
        <span class="qd-lf">
            <span class="qd-lf__l">FOLIO</span>
            <span class="qd-ro qd-mono {{ $folio ? '' : 'is-empty' }}" id="odFolio">{{ $folio ?: 'Se asigna al guardar' }}</span>
        </span>
        <span class="qd-lf qd-lf--client" id="fld-customer_id" data-field="customer_id" data-tab="line">
            <x-sap.f4-field class="qd-inl" id="f4-customer_id" name="customer_id" label="CLIENTE" entity="customers" :url="$f4('customers')"
                :value="$cust['id'] ?? null" :display="$cust['label'] ?? ($cust['name'] ?? null)" required :disabled="$ro"
                placeholder="Buscar cliente por nombre o RFC…" clear-label="Limpiar cliente" title="Seleccionar cliente" />
            <span class="qd-rfcchip {{ ($cust['rfc'] ?? '') ? '' : 'is-bad' }}" id="odRfcChip" title="RFC del cliente" @unless ($cust) hidden @endunless>{{ ($cust['rfc'] ?? '') ?: 'Sin RFC' }}</span>
        </span>
        <span class="qd-lf">
            <span class="qd-lf__l">FECHA DOC.</span>
            <span class="qd-ro">{{ $fmtD($docDate) ?? '—' }}</span>
        </span>
        <span class="qd-lf" id="fld-delivery_date" data-field="delivery_date" data-tab="line">
            <label class="qd-lf__l" for="od-delivery">ENTREGA SOL. <span class="qd-req" aria-hidden="true">*</span></label>
            @include('admin.quotes-v2.partials.date', ['name' => 'delivery_date', 'id' => 'od-delivery', 'title' => 'Fecha de entrega general', 'value' => $o['delivery_date'] ?? null, 'minToday' => false, 'disabled' => $ro, 'required' => false])
        </span>
        <span class="qd-lf">
            <span class="qd-lf__l">VENDEDOR</span>
            <span class="qd-ro" title="{{ $isCreate ? 'Se asigna con la cuenta que crea el pedido' : 'Creó el pedido' }}"><b>{{ $sellerName }}</b></span>
        </span>
    </div>
    <div class="qd-line od-line2" id="odLine2">
        <span class="qd-lf" id="fld-contact_id" data-field="contact_id" data-tab="line">
            <x-sap.f4-field class="qd-inl" id="f4-contact_id" name="contact_id" label="CONTACTO" entity="contacts" :url="$f4('contacts')"
                :value="$contact['id'] ?? null" :display="$contact['label'] ?? ($contact['name'] ?? null)" :params="$custParams" :disabled="$ro"
                placeholder="Elegir… (F4)" clear-label="Limpiar contacto" title="Seleccionar contacto" />
        </span>
        <span class="qd-lf" id="fld-quote_id" data-field="quote_id" data-tab="line">
            <span class="qd-lf__l">COT. ORIGEN</span>
            <span class="qd-ro od-ref" id="odQuoteRef">
                @if ($quoteId)
                    @if ($quoteUrl)<a class="qd-link qd-mono" href="{{ $quoteUrl }}" target="_blank" rel="noopener">{{ $quoteNum }}</a>@else<b class="qd-mono">{{ $quoteNum }}</b>@endif
                @else
                    <span class="qd-muted">Sin referencia</span>
                @endif
            </span>
            @if ($isCreate && ! $ro)
                <button type="button" class="qd-lnk od-reflnk" data-od-act="ref" title="Crear con referencia a una cotización aceptada">Elegir…</button>
            @endif
            <input type="hidden" name="quote_id" value="{{ $quoteId }}">
        </span>
        <span class="qd-lf" id="fld-customer_purchase_order_id" data-field="customer_purchase_order_id" data-tab="line">
            <x-sap.f4-field class="qd-inl" id="f4-customer_purchase_order_id" name="customer_purchase_order_id" label="OC CLIENTE" entity="purchase-orders" :url="$f4('purchase-orders')"
                :value="$po['id'] ?? ($o['customer_purchase_order_id'] ?? null)" :display="$po['label'] ?? ($po['po_number'] ?? null)" :params="$custParams" :disabled="$ro"
                placeholder="Elegir… (F4)" clear-label="Limpiar OC" title="Seleccionar orden de compra del cliente" />
        </span>
        <span class="qd-lf" id="fld-warehouse_id" data-field="warehouse_id" data-tab="line" title="Almacén que surte el pedido; las posiciones sin almacén propio toman este.">
            <x-sap.f4-field class="qd-inl" id="f4-warehouse_id" name="warehouse_id" label="ALMACÉN" entity="warehouses" :url="$f4('warehouses')"
                :value="$whId" :display="$whLabel" :disabled="$ro"
                placeholder="Elegir… (F4)" clear-label="Limpiar almacén" title="Seleccionar almacén" />
        </span>
        <span class="qd-lf">
            <span class="qd-lf__l">ESTADO</span>
            <span class="qd-ro">
                <span class="qd-chip" data-tone="{{ $chipTone }}"><span class="qd-chip__dot"></span>{{ $chipText }}</span>
                @unless ($isCreate)<span class="qd-muted">{{ $pct }} % entregado</span>@endunless
                @if ($isEdit && ! $cancelled && ($can['edit'] ?? true))
                    <button type="button" class="qd-lnk" data-od-act="status" title="Pendiente → En preparación · Cancelar pide motivo">Cambiar…</button>
                @endif
            </span>
        </span>
    </div>
    <div class="qd-lineerr" id="odLineErr" hidden></div>

    <div class="qd-tabsrow" id="odTabsRow">
        <div class="qd-tabs" id="odTabs" role="tablist" aria-label="Pestañas de cabecera">
            @foreach ($tabs as [$tk, $tl, $ti])
                <button type="button" class="qd-tab" role="tab" id="od-tab-{{ $tk }}" data-qd-tab="{{ $tk }}"
                        aria-selected="{{ $tk === $activeTab ? 'true' : 'false' }}" tabindex="{{ $tk === $activeTab ? '0' : '-1' }}" aria-controls="od-panel-{{ $tk }}">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $ti }}"/></svg>
                    {{ $tl }}
                    <span class="qd-tab__count" data-count hidden></span>
                    <span class="qd-tab__err" data-err hidden title="Errores en esta pestaña"></span>
                </button>
            @endforeach
        </div>
    </div>

    <div class="qd-panels" id="odPanels">
        @include('admin.orders-v2.partials.tabs')
    </div>
</section>
