{{-- Encabezado de objeto de la ficha del lead (porte de «Encabezado del registro» de VentasCRM-leads-inbox.dc.html,
     M.head): ícono msg 44 px, eyebrow «LEAD · ORIGEN», nombre o «Nuevo lead», chip de estado, modo, «Teléfono» +
     claves (Empresa, Responsable, Última actividad, Conversación), cifras NOTAS · NEGOCIOS · COTIZACIONES · TAREAS
     (Ver/Editar) o AVANCE (Crear), y las pestañas con ícono y contador. Los ids lvfHead* los actualiza leads-ficha.js. --}}
@php
    use App\Support\LeadsV2\LeadRow;
    $IC = [
        'msg' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
        'tag' => 'M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42zM7.5 8a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1z',
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'flow' => 'M6 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM18 15a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM6 9v3a3 3 0 0 0 3 3h6',
        'doc' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        'ok' => 'M20 6 9 17l-5-5',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'plus' => 'M5 12h14M12 5v14',
    ];
    $stKey = $values['status'] ?: 'nuevo';
    $tone = LeadRow::TONES[LeadRow::STATUS_TONES[$stKey] ?? 'neu'];
    $modeLabel = $isCreate ? 'Creando' : ($isEdit ? 'Editando' : 'Modo ver');
    $modeIcon = $isCreate ? $IC['plus'] : ($isEdit ? $IC['pencil'] : $IC['eye']);
    $ownerLabel = $values['owner'] !== '' ? ($owners[$values['owner']] ?? 'Sin asignar') : 'Sin asignar';
    $tabCounts = ['negocio' => $counts['negocios'] + $counts['cotizaciones'], 'notas' => $counts['notas'], 'tareas' => $counts['tareas']];
@endphp
<section class="lvf-head" aria-label="Encabezado del registro" id="lvfHead">
    <div class="lvf-head__row">
        <div class="lvf-head__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['msg'] }}"></path></svg></div>
        <div class="lvf-head__main">
            <span class="lvf-head__eyebrow" id="lvfHeadEyebrow">LEAD · {{ mb_strtoupper(\App\Models\Lead::SOURCES[$values['src']] ?? 'Manual') }}</span>
            <div class="lvf-head__titlebar">
                <h1 class="lvf-head__title" id="lvfHeadTitle">{{ $values['name'] !== '' ? $values['name'] : 'Nuevo lead' }}</h1>
                <span class="lvf-pill" id="lvfHeadStatus" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="lvf-pill__dot" style="background: {{ $tone[2] }};"></span><span data-text>{{ \App\Models\Lead::STATUSES[$stKey] ?? $stKey }}</span></span>
                <span class="lvf-pill lvf-pill--mode {{ $isView ? 'is-view' : 'is-edit' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
            </div>
            <div class="lvf-head__keys">
                <span>Teléfono <b class="is-mono" id="lvfHeadPhone">{{ $values['phone'] !== '' ? $values['phone'] : '—' }}</b></span>
                <span>Empresa <b id="lvfHeadCompany">{{ $values['company'] !== '' ? $values['company'] : '—' }}</b></span>
                <span>Responsable <b id="lvfHeadOwner">{{ $ownerLabel }}</b></span>
                <span>Última actividad <b>{{ $row ? ($row['last'] ?: '—') : 'ahora' }}</b></span>
                <span>Conversación <b id="lvfHeadClosed">{{ $values['closed'] ? 'Cerrada' : 'Abierta' }}</b></span>
            </div>
        </div>
        @if (! $isCreate)
            <div class="lvf-head__chips">
                <div class="lvf-numchip"><span class="lvf-numchip__l">NOTAS</span><span class="lvf-numchip__v">{{ number_format($counts['notas']) }}</span></div>
                <div class="lvf-numchip"><span class="lvf-numchip__l">NEGOCIOS</span><span class="lvf-numchip__v">{{ number_format($counts['negocios']) }}</span></div>
                <div class="lvf-numchip"><span class="lvf-numchip__l">COTIZACIONES</span><span class="lvf-numchip__v">{{ number_format($counts['cotizaciones']) }}</span></div>
                <div class="lvf-numchip"><span class="lvf-numchip__l">TAREAS</span><span class="lvf-numchip__v">{{ number_format($counts['tareas']) }}</span></div>
            </div>
        @else
            <div class="lvf-prog" id="lvfProg" aria-label="Avance de las secciones obligatorias">
                <span class="lvf-prog__top"><span class="lvf-prog__l">AVANCE</span><span class="lvf-prog__r" id="lvfProgRight">Faltan 1</span></span>
                <span class="lvf-prog__txt"><span class="lvf-prog__n" id="lvfProgText">0 de 1</span> secciones obligatorias completas</span>
                <span class="lvf-prog__segs" aria-hidden="true" style="grid-template-columns: repeat(1, minmax(0, 1fr));">
                    <span data-seg="contacto" title="Contacto: faltan obligatorios"></span>
                </span>
            </div>
        @endif
    </div>
    <div class="lvf-head__tabsrow">
        <div class="lvf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="leads-ficha"
             data-from-url="{{ $isCreate || (request()->filled('tab') && array_key_exists(request('tab'), $tabs)) ? '1' : '0' }}">
            @foreach ($tabs as $slug => [$label, $icon])
                @php $cnt = (int) ($tabCounts[$slug] ?? 0); @endphp
                <button type="button" class="lvf-tab" role="tab" id="sap-tab-{{ $slug }}" data-sap-tab="{{ $slug }}"
                        aria-selected="{{ $slug === $activeTab ? 'true' : 'false' }}" tabindex="{{ $slug === $activeTab ? '0' : '-1' }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC[$icon] }}"></path></svg>
                    {{ $label }}
                    <span class="lvf-tab__done" data-tab-done hidden title="Sección completa" role="img" aria-label="Sección completa"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg></span>
                    <span class="lvf-tab__dot" data-tab-dot hidden role="img"></span>
                    @if (array_key_exists($slug, $tabCounts))<span class="lvf-tab__count" data-tab-count @if ($cnt === 0) hidden @endif>{{ $cnt }}</span>@endif
                    <span class="lvf-tab__err" data-tab-err hidden role="img"></span>
                    <span data-sap-tab-badge hidden></span>
                </button>
            @endforeach
        </div>
        @if ($isCreate)
            <span class="lvf-legend" aria-hidden="true" title="Palomita verde: sección completa · Punto naranja: faltan campos obligatorios · * campo obligatorio">
                <span><span class="lvf-legend__ok"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span>Completa</span>
                <span><span class="lvf-legend__dot"></span>Pendiente</span>
            </span>
        @endif
    </div>
</section>
