{{-- Pestaña 8 · Seguimiento (solo lectura): negocio en el embudo y su etapa; las tareas viven en el lead.
     Recordatorios = «Próximamente». --}}
@php
    $deal = $q['deal'] ?? null;
    $stages = ['Nuevo', 'Contactado', 'Cotización enviada', 'Negociación', 'Ganado'];
    $curStage = $deal['stage'] ?? null;
    $curIdx = $curStage !== null ? array_search($curStage, $stages, true) : false;
    $origin = $q['origin'] ?? null;
@endphp
<section class="qd-panel" data-qd-panel="seguimiento" id="qd-panel-seguimiento" role="tabpanel" aria-labelledby="qd-tab-seguimiento" @if ($activeTab !== 'seguimiento') hidden @endif>
    {{-- Origen de la cotización (18 dic 2026): de dónde llegó (tienda en línea, orgánico, pagado…). Lupa con Crear / Editar / Eliminar. --}}
    @if (\App\Models\QuoteOrigin::tableExists())
    <section class="qd-card" style="margin-bottom: 10px;">
        <div class="qd-card__h"><span>Origen de la cotización</span><span class="qd-muted">Se toma de «Llegó por» del cliente; aquí lo puedes cambiar</span></div>
        <div class="qd-card__b">
            <div class="qd-grid" style="grid-template-columns: minmax(0, 2fr) minmax(0, .8fr) minmax(0, .9fr) minmax(0, 1.3fr); gap: 3px 12px; align-items: end;">
                <div class="qd-fw" id="fld-quote_origin_id" data-field="quote_origin_id" data-tab="seguimiento" title="De dónde llegó esta cotización. Con la lupa (F4) eliges, creas, editas o eliminas orígenes.">
                    <x-sap.f4-field class="qd-f" id="f4-quote_origin_id" name="quote_origin_id" label="Origen" entity="quote-origins" :url="$f4('quote-origins')"
                        :value="$origin['id'] ?? null" :display="$origin['label'] ?? null"
                        :disabled="$ro" placeholder="Elegir origen… (F4)" clear-label="Limpiar origen"
                        title="Seleccionar origen de la cotización" />
                </div>
                <div class="qd-f"><span class="qd-f__l">ID del origen</span><span class="qd-ro qd-mono" data-qd-origin="code">{{ $origin['code'] ?? '—' }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Grupo</span><span class="qd-ro" data-qd-origin="group">{{ $origin['group'] ?? '—' }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Lo asignó</span><span class="qd-ro" data-qd-origin="set">{{ ! empty($origin['set_by']) ? $origin['set_by'] . ' · ' . \App\Support\SapDate::dt($origin['set_at'] ?? null) : '—' }}</span></div>
            </div>
        </div>
    </section>
    @endif
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, .8fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Negocio en el embudo</span></div>
            <div class="qd-card__b" id="qdFollowDeal">
                @if ($deal)
                    <div class="qd-fixed"><b class="qd-mono">{{ $deal['folio'] ?? '' }}</b> · {{ $deal['name'] ?? '' }}</div>
                    <div class="qd-stages" aria-label="Etapas del embudo">
                        @foreach ($stages as $i => $s)
                            <span class="qd-stage {{ $curIdx !== false && $i < $curIdx ? 'is-done' : '' }} {{ $curIdx === $i ? 'is-cur' : '' }}">{{ $s }}</span>
                        @endforeach
                        @if ($curIdx === false && $curStage)<span class="qd-stage is-cur">{{ $curStage }}</span>@endif
                    </div>
                    <div class="qd-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 3px 10px;">
                        <div class="qd-f"><span class="qd-f__l">Etapa</span><span class="qd-ro">{{ $curStage ?: '—' }}</span></div>
                        <div class="qd-f"><span class="qd-f__l">Cierre</span><span class="qd-ro">{{ \App\Support\SapDate::d($deal['expected_close_date'] ?? null, '—') }}</span></div>
                        <div class="qd-f"><span class="qd-f__l">Monto</span><span class="qd-ro qd-mono">${{ number_format((float) ($deal['amount'] ?? 0), 2) }}</span></div>
                        <div class="qd-f"><span class="qd-f__l">Estatus</span><span class="qd-ro">{{ $deal['status'] ?? '—' }}</span></div>
                    </div>
                @else
                    <span class="qd-muted" data-k="empty">Sin negocio ligado.@if ($isCreate) Liga un negocio abierto en «Interlocutor / Contacto».@endif</span>
                @endif
            </div>
        </section>
        <section class="qd-card">
            <div class="qd-card__h"><span>Tareas</span><span class="qd-muted">Se ligan al lead</span></div>
            <div class="qd-card__b">
                @if (! empty($q['tasks']))
                    <ul class="qd-timeline">
                        @foreach ($q['tasks'] as $t)
                            <li><span class="qd-mono">{{ \App\Support\SapDate::dt($t['due_at'] ?? null, 'Sin fecha') }}</span>
                                <span>{{ $t['title'] }} · {{ $t['status'] === 'open' ? ($t['overdue'] ? 'Vencida' : 'Abierta') : 'Cerrada' }}@if ($t['assigned_to']) · {{ $t['assigned_to'] }}@endif</span></li>
                        @endforeach
                    </ul>
                @endif
                @if (! empty($q['lead_id']))
                    <span class="qd-note">La cotización está en seguimiento: sus tareas viven en el lead de la Bandeja de leads.</span>
                @else
                    <span class="qd-note">Sin seguimiento todavía. «Dar seguimiento» crea el lead, el negocio y la tarea «Dar seguimiento» a los 3 días.</span>
                @endif
                @if (! empty($u['followUp']) && ! empty($perm['followup']) && ! $isCreate)
                    <button type="button" class="qd-btn" data-qd-act="followup-run">{{ ! empty($q['lead_id']) ? 'Abrir en la Bandeja de leads' : 'Dar seguimiento' }}</button>
                @endif
            </div>
        </section>
        <section class="qd-card is-soon">
            <div class="qd-card__h"><span>Recordatorios</span><span class="qd-badge">Próximamente</span></div>
            <div class="qd-card__b qd-soon"><b>Próximamente</b><span>Disponible en una próxima versión</span></div>
        </section>
    </div>
</section>
