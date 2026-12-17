{{-- Pestañas de cabecera del pedido (CQ_TORDER de Pedido-crear.dc.html, solo las que tienen datos en el pedido):
     Datos comerciales · Entrega · Servicio técnico · Notas · Status · Registro. Recibe las variables de document/head. --}}
@php
    $whTxt = $whLabel ?? null;
    $history = $o['history'] ?? [];
    $currency = $o['currency'] ?? 'MXN';
    $totals = $o['totals'] ?? null;
@endphp
<section class="qd-panel" data-qd-panel="comercial" id="od-panel-comercial" role="tabpanel" aria-labelledby="od-tab-comercial" @if ($activeTab !== 'comercial') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Referencia</span></div>
            <div class="qd-card__b">
                <div class="qd-f"><span class="qd-f__l">Cotización origen</span>
                    <span class="qd-ro" data-od-mirror="quote">
                        @if ($quoteId)
                            @if ($quoteUrl)<a class="qd-link qd-mono" href="{{ $quoteUrl }}" target="_blank" rel="noopener">{{ $quoteNum }}</a>@else<b class="qd-mono">{{ $quoteNum }}</b>@endif
                        @else<span class="qd-muted">Sin referencia</span>@endif
                    </span></div>
                <div class="qd-f"><span class="qd-f__l">OC del cliente</span><span class="qd-ro qd-mono">{{ $po['label'] ?? ($po['po_number'] ?? '—') }}</span></div>
                <span class="qd-note">{{ $isCreate ? 'Con referencia se copian cliente, contacto, partidas, cantidades, precios, almacén, fechas de entrega y técnicos de la cotización aceptada; una cotización solo genera un pedido.' : 'El cliente, el contacto y la OC se cambian en la línea de cabecera (F4).' }}</span>
            </div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Condiciones</span></div>
            <div class="qd-card__b">
                <div class="qd-f"><span class="qd-f__l">Moneda</span><span class="qd-ro" data-od-mirror="currency">{{ $currency }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Vendedor</span><span class="qd-ro">{{ $sellerName }}</span></div>
                @if ($totals && isset($totals['total']))
                    <div class="qd-f"><span class="qd-f__l">Total guardado</span><span class="qd-ro qd-mono">${{ number_format((float) $totals['total'], 2) }} {{ $currency !== 'MXN' ? $currency : '' }}</span></div>
                @endif
                <span class="qd-note">Precios sin IVA por partida, copiados de la cotización. Las partidas viejas sin precio muestran «—».</span>
            </div>
        </section>
    </div>
</section>

<section class="qd-panel" data-qd-panel="entrega" id="od-panel-entrega" role="tabpanel" aria-labelledby="od-tab-entrega" @if ($activeTab !== 'entrega') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Entrega general</span></div>
            <div class="qd-card__b">
                <div class="qd-f"><span class="qd-f__l">Almacén de la cabecera</span><span class="qd-ro">{{ $whTxt ?: '—' }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Fecha de entrega solicitada</span><span class="qd-ro">{{ $fmtD($o['delivery_date'] ?? null) ?? '—' }}</span></div>
                <span class="qd-note">Almacén y fecha se cambian en la línea de cabecera. Las posiciones sin almacén o fecha propia toman estos.</span>
            </div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Avance de entrega</span>
                @if ($isEdit)<button type="button" class="qd-btn qd-btn--sm" data-od-act="deliver" title="Registrar entrega de la posición seleccionada en la rejilla">Registrar entrega…</button>@endif
            </div>
            <div class="qd-card__b">
                <div class="qd-kpis od-kpis">
                    <div class="qd-kpi"><span class="qd-f__l">Pedida</span><b data-od-k="qty">{{ $qtyO }}</b></div>
                    <div class="qd-kpi"><span class="qd-f__l">Entregada</span><b data-od-k="dlv">{{ $qtyD }}</b></div>
                    <div class="qd-kpi"><span class="qd-f__l">Pendiente</span><b data-od-k="pen">{{ max(0, $qtyO - $qtyD) }}</b></div>
                    <div class="qd-kpi"><span class="qd-f__l">Avance</span><b data-od-k="pct">{{ $pct }} %</b></div>
                </div>
                <span class="qd-note">{{ $isCreate ? 'Las entregas se registran después de guardar el pedido.' : 'Selecciona una posición en la rejilla y usa «Registrar entrega…»: el estado cambia solo a Parcialmente entregado o Entregado. El detalle de cada posición (pestaña Entrega) lista sus entregas.' }}</span>
            </div>
        </section>
    </div>
</section>

<section class="qd-panel" data-qd-panel="servicio" id="od-panel-servicio" role="tabpanel" aria-labelledby="od-tab-servicio" @if ($activeTab !== 'servicio') hidden @endif>
    @php
        $svcDoc = $o['service'] ?? null;
        $svcUrl = $u['service'] ?? null;
    @endphp
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Técnicos</span></div>
            <div class="qd-card__b">
                {{-- Chips de los asignados (× quita); se asignan en la lista de técnicos de abajo. Payload: technician_ids[]. --}}
                <div class="qd-f" id="fld-technician_ids" data-field="technician_ids" data-tab="servicio">
                    <span class="qd-f__l" id="odTechsL">Técnicos asignados</span>
                    <div class="od-techs qd-techchips" id="odTechs" role="list" aria-labelledby="odTechsL"><span class="qd-muted">Sin técnicos asignados.</span></div>
                </div>
                <span class="qd-note" id="odSvcNote" hidden></span>
                <span class="qd-note">{{ $isCreate ? 'Con referencia, los técnicos de la cotización pasan al pedido.' : 'Los técnicos se guardan en el pedido y pasan al servicio técnico al generarlo.' }} Los servicios no entran como partidas: se programan en Servicio técnico.</span>
            </div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Servicio técnico</span>
                @if ($isEdit && $svcUrl && ! $svcDoc && ! $cancelled && ($can['edit'] ?? true))
                    <button type="button" class="qd-btn qd-btn--sm" data-od-act="service" title="Crea la orden de servicio técnico del pedido con sus técnicos (guarda antes los cambios)"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9a5 5 0 0 1 10 0M5 9h14M12 4v2.5M8.5 9.5a3.5 3.5 0 0 0 7 0M4 21v-1a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v1"/></svg> Generar servicio</button>
                @endif
            </div>
            <div class="qd-card__b" id="odSvcDoc">
                @if ($svcDoc)
                    <div class="qd-f"><span class="qd-f__l">Orden de servicio</span>
                        <span class="qd-ro">@if (! empty($svcDoc['href']))<a class="qd-link qd-mono" href="{{ $svcDoc['href'] }}" target="_blank" rel="noopener">{{ $svcDoc['number'] }}</a>@else<b class="qd-mono">{{ $svcDoc['number'] }}</b>@endif
                            · {{ $svcDoc['status_label'] ?? '' }}</span></div>
                @else
                    <span class="qd-muted">{{ $isCreate ? 'El servicio se genera después de guardar el pedido.' : 'Sin servicio técnico generado.' }}</span>
                @endif
            </div>
        </section>
    </div>
    {{-- Lista de técnicos (mismo patrón que Cotizaciones v2, partials/techs): filas de la ayuda F4 «technicians». Lógica: orders-doc.js. --}}
    <section class="qt" id="odTechList" aria-label="Técnicos disponibles" style="margin-top: 10px;">
        <div class="qt-head">
            <b class="qt-title" data-qt-title>Técnicos disponibles</b>
            <span class="qt-sub" data-qt-sub>Abre la pestaña para cargar la lista.</span>
        </div>
        <div class="qt-scroll">
            <table class="qt-tbl" role="grid" aria-label="Técnicos disponibles">
                <colgroup><col style="width:62px"><col style="width:84px"><col><col><col style="width:104px"><col style="width:104px"><col style="width:104px"></colgroup>
                <thead><tr>
                    <th scope="col" class="qt-c" title="Marca para asignar el técnico al pedido">Asignar</th>
                    <th scope="col" title="users.id del técnico">Clave</th>
                    <th scope="col">Técnico</th>
                    <th scope="col" title="Puesto del técnico (users.position)">Especialidad</th>
                    <th scope="col">Zona</th>
                    <th scope="col" class="qt-r" title="Servicios técnicos asignados esa semana">Serv. semana</th>
                    <th scope="col" title="Disponible · Ocupado (tiene servicio hoy) · Inactivo">Estado</th>
                </tr></thead>
                <tbody data-qt-body><tr><td colspan="7" class="qd-muted">Cargando técnicos…</td></tr></tbody>
            </table>
        </div>
    </section>
</section>

<section class="qd-panel" data-qd-panel="notas" id="od-panel-notas" role="tabpanel" aria-labelledby="od-tab-notas" @if ($activeTab !== 'notas') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);">
        <div class="qd-f qd-f--wide" id="fld-notes" data-field="notes" data-tab="notas">
            <label class="qd-f__l" for="od-notes">Notas del pedido</label>
            <textarea class="qd-ta" id="od-notes" name="notes" rows="4" maxlength="5000" placeholder="Indicaciones de entrega, acceso, horarios…" @if ($ro) disabled @endif>{{ $o['notes'] ?? '' }}</textarea>
        </div>
        <div class="qd-f qd-f--wide" id="fld-internal_note" data-field="internal_note" data-tab="notas">
            <label class="qd-f__l" for="od-internal">Nota interna <span class="qd-opt">· no la ve el cliente</span></label>
            <textarea class="qd-ta" id="od-internal" name="internal_note" rows="4" maxlength="5000" placeholder="Solo para el equipo: almacén, logística, cobranza…" @if ($ro) disabled @endif>{{ $o['internal_note'] ?? '' }}</textarea>
        </div>
    </div>
</section>

<section class="qd-panel" data-qd-panel="status" id="od-panel-status" role="tabpanel" aria-labelledby="od-tab-status" @if ($activeTab !== 'status') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Status general</span>
                @if ($isEdit && ! $cancelled && ($can['edit'] ?? true))<button type="button" class="qd-btn qd-btn--sm" data-od-act="status">Cambiar estado…</button>@endif
            </div>
            <div class="qd-card__b">
                <div class="qd-f"><span class="qd-f__l">Documento</span><span class="qd-ro">{{ $isCreate ? 'Nuevo · sin guardar' : (($folio ?: '') . ' · ' . $chipText) }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Origen</span><span class="qd-ro">{{ $quoteId ? 'Cotización ' . $quoteNum . ' (aceptada)' : 'Sin referencia' }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Entrega</span><span class="qd-ro">{{ $isCreate ? 'Se registra después de guardar' : ($pct . ' % entregado · ' . $qtyD . ' de ' . $qtyO) }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Facturación</span><span class="qd-ro">Se factura desde el pedido</span></div>
                @if (! empty($o['cancel_reason']))
                    <div class="qd-f"><span class="qd-f__l">Motivo de cancelación</span><span class="qd-ro qd-bad">{{ $o['cancel_reason'] }}</span></div>
                @endif
            </div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Estados del pedido</span></div>
            <div class="qd-card__b">
                <span class="qd-note">Pendiente → En preparación se cambian a mano («Cambiar estado»). Parcialmente entregado y Entregado los calcula el sistema con las entregas registradas. Cancelar pide motivo y el pedido deja de surtirse. «Guardar borrador» deja el pedido como Borrador hasta guardarlo.</span>
            </div>
        </section>
    </div>
</section>

<section class="qd-panel" data-qd-panel="registro" id="od-panel-registro" role="tabpanel" aria-labelledby="od-tab-registro" @if ($activeTab !== 'registro') hidden @endif>
    <section class="qd-card">
        <div class="qd-card__h"><span>Actividad</span></div>
        <div class="qd-card__b">
            @if ($isCreate)
                <div class="qd-soon"><b>Aún no hay registro</b><span>El registro empieza al guardar: cada guardado, cambio de estado y entrega aparecerá aquí.</span></div>
            @else
                <ul class="qd-timeline">
                    @foreach ($history as $h)
                        <li><span class="qd-mono">{{ $fmtD($h['at'] ?? null) ?? '—' }}</span><span>{{ $h['description'] ?? '' }}{{ ! empty($h['by']) ? ' · ' . $h['by'] : '' }}</span></li>
                    @endforeach
                    @if (! count($history))
                        @if (! empty($o['created_at']))<li><span class="qd-mono">{{ $fmtD($o['created_at']) }}</span><span>Creado por {{ $sellerName }}{{ $quoteId ? ' con referencia a ' . $quoteNum : '' }}</span></li>@endif
                        @foreach (($o['items'] ?? []) as $i => $it)
                            @foreach (($it['deliveries'] ?? []) as $d)
                                <li><span class="qd-mono">{{ $fmtD($d['delivered_on'] ?? null) ?? '—' }}</span><span>Entrega pos. {{ ($i + 1) * 10 }} · {{ $d['quantity'] ?? 0 }} {{ $it['unit'] ?? '' }}{{ ! empty($d['remision']) ? ' · ' . $d['remision'] : '' }}{{ ! empty($d['user']) ? ' · ' . $d['user'] : '' }}</span></li>
                            @endforeach
                        @endforeach
                        @if (! empty($o['updated_at']))<li><span class="qd-mono">{{ $fmtD($o['updated_at']) }}</span><span>Último guardado</span></li>@endif
                    @endif
                </ul>
            @endif
        </div>
    </section>
</section>
