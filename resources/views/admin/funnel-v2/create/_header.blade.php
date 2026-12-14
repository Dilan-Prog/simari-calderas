{{-- Encabezado del registro de Embudo · Crear (M.head del diseño en modo crear): ícono msg, eyebrow «EMBUDO DE VENTA ·
     WHATSAPP <CUENTA>», «Nueva conversación», chip «Borrador sin guardar», «Creando», WhatsApp + claves (Etapa, Agente,
     Ventana 24 h, Último), AVANCE de las 2 secciones obligatorias (Ficha del lead, Negocio) y las pestañas.
     Los ids fvcHead* los actualiza funnel-create.js. --}}
@php
    $IC = [
        'msg' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
        'tag' => 'M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42zM7.5 8a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1z',
        'flow' => 'M6 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM18 15a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM6 9v3a3 3 0 0 0 3 3h6',
        'doc' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'plus' => 'M5 12h14M12 5v14',
    ];
    $reqTabs = ['lead' => 'Ficha del lead', 'negocio' => 'Negocio'];
@endphp
<section class="fvc-head" aria-label="Encabezado del registro" id="fvcHead">
    <div class="fvc-head__row">
        <div class="fvc-head__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['msg'] }}"></path></svg></div>
        <div class="fvc-head__main">
            <span class="fvc-head__eyebrow" id="fvcHeadEyebrow">EMBUDO DE VENTA</span>
            <div class="fvc-head__titlebar">
                <h1 class="fvc-head__title" id="fvcHeadTitle">Nueva conversación</h1>
                <span class="fvc-pill" id="fvcHeadStatus" style="color: #4b5563; background: #f0f1f3;"><span class="fvc-pill__dot" style="background: #9ca3af;"></span><span data-text>Borrador sin guardar</span></span>
                <span class="fvc-pill fvc-pill--mode is-edit"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC['plus'] }}"></path></svg>Creando</span>
            </div>
            <div class="fvc-head__keys">
                <span>WhatsApp <b class="is-mono" id="fvcHeadPhone">—</b></span>
                <span>Etapa <b id="fvcHeadStage">—</b></span>
                <span>Agente <b id="fvcHeadAgent">Sin asignar</b></span>
                <span>Ventana 24 h <b id="fvcHeadWin">—</b></span>
                <span>Último <b id="fvcHeadLast">—</b></span>
            </div>
        </div>
        {{-- h.chips del diseño: VALOR, PONDERADO (valor × probabilidad de la etapa) y SIN LEER --}}
        <div class="fvc-head__chips">
            <div class="fvc-numchip"><span class="fvc-numchip__l">VALOR</span><span class="fvc-numchip__v" id="fvcHeadValue" style="color: #15803d;">—</span></div>
            <div class="fvc-numchip"><span class="fvc-numchip__l">PONDERADO</span><span class="fvc-numchip__v" id="fvcHeadWeighted">$0</span></div>
            <div class="fvc-numchip"><span class="fvc-numchip__l">SIN LEER</span><span class="fvc-numchip__v" id="fvcHeadUnread">0</span></div>
        </div>
        <div class="fvc-prog" id="fvcProg" aria-label="Avance de las secciones obligatorias">
            <span class="fvc-prog__top"><span class="fvc-prog__l">AVANCE</span><span class="fvc-prog__r" id="fvcProgRight">Faltan 2</span></span>
            <span class="fvc-prog__txt"><span class="fvc-prog__n" id="fvcProgText">0 de 2</span> secciones obligatorias completas</span>
            <span class="fvc-prog__segs" aria-hidden="true" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                @foreach ($reqTabs as $slug => $name)
                    <span data-seg="{{ $slug }}" title="{{ $name }}: faltan obligatorios"></span>
                @endforeach
            </span>
        </div>
    </div>
    <div class="fvc-head__tabsrow">
        <div class="fvc-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="funnel-create" data-from-url="1">
            @foreach ($tabs as $slug => [$label, $icon])
                <button type="button" class="fvc-tab" role="tab" id="sap-tab-{{ $slug }}" data-sap-tab="{{ $slug }}"
                        aria-selected="{{ $slug === $activeTab ? 'true' : 'false' }}" tabindex="{{ $slug === $activeTab ? '0' : '-1' }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC[$icon] }}"></path></svg>
                    {{ $label }}
                    <span class="fvc-tab__done" data-tab-done hidden title="Sección completa" role="img" aria-label="Sección completa"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg></span>
                    <span class="fvc-tab__dot" data-tab-dot hidden role="img"></span>
                    <span class="fvc-tab__err" data-tab-err hidden role="img"></span>
                    <span data-sap-tab-badge hidden></span>
                </button>
            @endforeach
        </div>
        <span class="fvc-legend" aria-hidden="true">
            <span><span class="fvc-legend__ok"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span>Completa</span>
            <span><span class="fvc-legend__dot"></span>Faltan obligatorios</span>
            <span><span class="fvc-f__req" style="font-weight:700">*</span>Campo obligatorio</span>
        </span>
    </div>
</section>
