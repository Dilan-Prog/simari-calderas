{{-- Encabezado del registro (porte literal de VentasCRM-deals.dc.html, «FICHA (Object Page)»): mosaico 72 px con el
     ícono «flow», eyebrow «NEGOCIO · <PIPELINE>», nombre 24 px, chip de estado, chip de modo, renglón Folio + datos
     clave, cifras (Ver / Editar) o AVANCE (Crear) y las pestañas de 42 px. Los ids dv2fH* los actualiza deals-ficha.js. --}}
@php
    $tones = ['open' => ['Abierto', '#1d4ed8', '#e8effd', '#2563eb'], 'won' => ['Ganado', '#15803d', '#e6f4ea', '#16a34a'], 'lost' => ['Perdido', '#b91c1c', '#fde8e8', '#dc2626']];
    $st = $isCreate ? ['Borrador sin guardar', '#4b5563', '#f0f1f3', '#9ca3af'] : ($tones[$deal->status ?: 'open'] ?? $tones['open']);
    $modeLabel = $isCreate ? 'Creando' : ($isView ? 'Modo ver' : 'Editando');
    $modeIcon = $isCreate ? 'M5 12h14M12 5v14' : ($isView ? 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z' : 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4');
    $editing = ! $isView;
    $headCustomer = $customerLabel ?: ($deal->company_snapshot ?: ($deal->contact_snapshot_name ?: '—'));
    $money = fn ($v) => '$' . number_format((float) $v, 0, '.', ',');
@endphp
<section class="dv2f-head" id="dv2fHead" aria-label="Encabezado del registro">
    <div class="dv2f-head__row">
        <div class="dv2f-head__tile" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM18 15a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM6 9v3a3 3 0 0 0 3 3h6"></path></svg></div>
        <div class="dv2f-head__main">
            <span class="dv2f-head__eyebrow" id="dv2fHEyebrow">NEGOCIO · {{ $pipelineName ? mb_strtoupper($pipelineName) : 'PIPELINE' }}</span>
            <div class="dv2f-head__titlebar">
                <h1 class="dv2f-head__title" id="dv2fHName">{{ $deal->name ?: 'Nuevo negocio' }}</h1>
                <span class="dv2f-chip" id="dv2fHStatus" style="color: {{ $st[1] }}; background: {{ $st[2] }};"><span class="dv2f-chip__dot" style="background: {{ $st[3] }};"></span><span data-t>{{ $st[0] }}</span></span>
                <span class="dv2f-chip" style="color: {{ $editing ? '#c2410c' : '#1d4ed8' }}; background: {{ $editing ? '#fff4ec' : '#e8effd' }}; gap: 5px;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
            </div>
            <div class="dv2f-head__keys">
                <span>Folio <b class="dv2f-mono" id="dv2fHFolio">{{ $deal->folio ?: 'Se asigna al guardar' }}</b></span>
                <span>Etapa <b id="dv2fHStage">{{ $stage ? $stage->name . ' · ' . $prob . ' %' : '—' }}</b></span>
                <span>Cliente <b id="dv2fHCustomer">{{ $headCustomer }}</b></span>
                <span>Responsable <b id="dv2fHOwner">{{ $ownerName ?: 'Sin asignar' }}</b></span>
                <span>Cierre estimado <b id="dv2fHClose">{{ $closeLabel }}</b></span>
            </div>
        </div>
        @unless ($isCreate)
            <div class="dv2f-head__chips">
                <div class="dv2f-kpi"><span class="dv2f-kpi__l">MONTO</span><span class="dv2f-kpi__v" id="dv2fHAmount" style="color: #15803d;">{{ $money($amount) }}</span></div>
                <div class="dv2f-kpi"><span class="dv2f-kpi__l">PONDERADO</span><span class="dv2f-kpi__v" id="dv2fHWeighted">{{ $money($weighted) }}</span></div>
                <div class="dv2f-kpi"><span class="dv2f-kpi__l">COTIZACIONES</span><span class="dv2f-kpi__v">{{ count($quoteRows) }}</span></div>
                <div class="dv2f-kpi"><span class="dv2f-kpi__l">TAREAS</span><span class="dv2f-kpi__v" id="dv2fHTasks">{{ $openTasks }}</span></div>
            </div>
        @else
            <div class="dv2f-prog" id="dv2fProg" aria-label="Avance de las secciones obligatorias">
                <span class="dv2f-prog__top"><span class="dv2f-kpi__l">AVANCE</span><span class="dv2f-prog__right" id="dv2fProgRight">Faltan 1</span></span>
                <span class="dv2f-prog__text"><span class="dv2f-prog__n" id="dv2fProgText">0 de 1</span> secciones obligatorias completas</span>
                <span class="dv2f-prog__bar" aria-hidden="true" style="grid-template-columns: repeat(1, minmax(0, 1fr));"><span id="dv2fProgSeg0" title="Detalle"></span></span>
            </div>
        @endunless
    </div>

    <x-sap.tabs class="dv2f-tabs" :tabs="$tabDefs" active="detalle" page-key="deals-ficha" />

    @if ($isCreate)
        <span class="dv2f-legend" aria-hidden="true">
            <span><span class="dv2f-legend__ok"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span>Completa</span>
            <span><span class="dv2f-legend__dot"></span>Faltan obligatorios</span>
            <span><span class="dv2f-legend__req">*</span>Campo obligatorio</span>
        </span>
    @endif
</section>
