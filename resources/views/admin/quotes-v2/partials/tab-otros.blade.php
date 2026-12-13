{{-- Pestañas 9-12 · Aprobación («Próximamente»), Status (calculado), Documentos (PDF) e Historial. --}}
@php
    $mon2 = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $when = function ($iso) use ($mon2) {
        if (! $iso) return null;
        try { $c = \Carbon\Carbon::parse($iso); } catch (\Throwable $e) { return null; }
        return $c->format('d') . ' ' . $mon2[$c->month - 1] . ' ' . $c->format('Y') . ($c->format('H:i') !== '00:00' ? ' · ' . $c->format('H:i') : '');
    };
    $events = [];
    if (! $isCreate) {
        if ($q['created_at'] ?? null) $events[] = [$when($q['created_at']), 'Creada por ' . ($q['created_by']['name'] ?? '—') . ' como Borrador'];
        if ($q['sent_at'] ?? null) $events[] = [$when($q['sent_at']), 'Enviada al cliente'];
        if ($q['accepted_at'] ?? null) $events[] = [$when($q['accepted_at']), 'Aceptada'];
        foreach (($q['flow'] ?? []) as $n) {
            if (! empty($n['current'])) continue;
            $events[] = [null, 'Documento ligado: ' . $n['label'] . ' ' . $n['number'] . ($n['status'] ? ' (' . $n['status'] . ')' : '')];
        }
        if ($q['updated_at'] ?? null) $events[] = [$when($q['updated_at']), 'Último guardado'];
        // Bitácora real (system_logs), si la hay: va primero y reemplaza la línea genérica de «Último guardado».
        if (! empty($q['history'])) {
            $events = array_merge(array_map(fn ($h) => [$when($h['at']), $h['description'] . ($h['by'] ? ' · ' . $h['by'] : '')], $q['history']),
                array_values(array_filter($events, fn ($e) => $e[1] !== 'Último guardado')));
        }
    }
@endphp
<section class="qd-panel" data-qd-panel="aprobacion" id="qd-panel-aprobacion" role="tabpanel" aria-labelledby="qd-tab-aprobacion" @if ($activeTab !== 'aprobacion') hidden @endif>
    <section class="qd-card is-soon">
        <div class="qd-card__h"><span>Liberación</span><span class="qd-badge">Próximamente</span></div>
        <div class="qd-card__b qd-soon">
            <b>Próximamente</b>
            <span>La estrategia de liberación (vendedor, gerente, dirección y finanzas) llegará en una próxima versión. Hoy la cotización no pide autorizaciones.</span>
        </div>
    </section>
</section>

<section class="qd-panel" data-qd-panel="status" id="qd-panel-status" role="tabpanel" aria-labelledby="qd-tab-status" @if ($activeTab !== 'status') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.2fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Status general</span></div>
            <div class="qd-card__b" id="qdStatusGeneral"></div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Secciones obligatorias</span></div>
            <div class="qd-card__b" id="qdStatusSections"></div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Documentos generados</span></div>
            <div class="qd-card__b">
                @php $linked = collect($q['flow'] ?? [])->reject(fn ($n) => ! empty($n['current'])); @endphp
                @forelse ($linked as $n)
                    <div class="qd-fixed">{{ $n['label'] }}
                        @if (! empty($n['url']))<a class="qd-link qd-mono" href="{{ $n['url'] }}" data-sap-nav>{{ $n['number'] }}</a>@else<b class="qd-mono">{{ $n['number'] }}</b>@endif
                        @if ($n['status'])<span class="qd-muted">· {{ $n['status'] }}</span>@endif
                    </div>
                @empty
                    @forelse (($q['sales_orders'] ?? []) as $so)
                        <div class="qd-fixed">Pedido <b class="qd-mono">{{ $so['number'] }}</b> <span class="qd-muted">· {{ $so['status'] }}</span></div>
                    @empty
                        <span class="qd-muted">{{ $isCreate ? 'Se generarán al aceptar: pedido, entrega, cuenta por cobrar y servicio.' : 'Aún no hay documentos generados.' }}</span>
                    @endforelse
                @endforelse
            </div>
        </section>
    </div>
</section>

<section class="qd-panel" data-qd-panel="documentos" id="qd-panel-documentos" role="tabpanel" aria-labelledby="qd-tab-documentos" @if ($activeTab !== 'documentos') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>PDF de la cotización</span>
                <button type="button" class="qd-btn qd-btn--sm" data-qd-act="pdf">Ampliar</button></div>
            <div class="qd-card__b">
                @if (! empty($u['pdfPreview']))
                    <iframe class="qd-pdfthumb" id="qdPdfThumb" title="PDF de la cotización" data-src="{{ $u['pdfPreview'] }}"></iframe>
                @else
                    <span class="qd-muted">La vista previa del PDF guardado aparece al guardar; «Vista previa PDF» muestra el borrador actual.</span>
                @endif
            </div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Descargas</span></div>
            <div class="qd-card__b">
                @if (! empty($u['pdf']))
                    <a class="qd-link" href="{{ $u['pdf'] }}?descargar=1">Descargar PDF de {{ $folio }}</a>
                @endif
                <span class="qd-note">El PDF lleva partidas, condiciones (garantía, forma de pago, entrega), notas para el cliente y términos.</span>
            </div>
        </section>
    </div>
</section>

<section class="qd-panel" data-qd-panel="historial" id="qd-panel-historial" role="tabpanel" aria-labelledby="qd-tab-historial" @if ($activeTab !== 'historial') hidden @endif>
    <section class="qd-card">
        <div class="qd-card__h"><span>Actividad y documentos</span>
            @if (! empty($u['history']))<a class="qd-link" href="{{ $u['history'] }}" target="_blank" rel="noopener">Ver bitácora completa</a>@endif</div>
        <div class="qd-card__b">
            @if ($isCreate)
                <div class="qd-soon"><b>Aún no hay historial</b>
                    <span>El historial empieza al guardar: cada guardado, envío al cliente, aceptación y documento generado aparecerá aquí.</span></div>
            @else
                <ul class="qd-timeline">
                    @foreach ($events as [$w, $t])
                        <li><span class="qd-mono">{{ $w ?? '—' }}</span><span>{{ $t }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
</section>
