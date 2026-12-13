{{-- Encabezado de objeto de la ficha de Pipelines (porte de «Encabezado del registro» de VentasCRM-pipeline.dc.html,
     mismo motor que Clientes): ícono layers 44 px, eyebrow «PIPELINE · NEGOCIOS|CHATS», nombre o «Nuevo pipeline»,
     Activo/Inactivo, modo, claves (Tipo, Predeterminado, Etapas), cifras ETAPAS · NEGOCIOS · PONDERADO (Ver/Editar)
     o AVANCE (Crear), y las pestañas con ícono y contador. Los ids pvfHead* los actualiza pipelines-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\PipelinesV2\PipelineCatalog as Cat;
    $IC = [
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'flow' => 'M6 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM18 15a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM6 9v3a3 3 0 0 0 3 3h6',
        'filter' => 'M22 3H2l8 9.46V19l4 2v-8.54L22 3z',
        'warn' => 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        'box' => 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.3 7l8.7 5 8.7-5',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'layers' => 'm12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83ZM2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'plus' => 'M5 12h14M12 5v14',
    ];
    $isChat = $pipeline->channel === \App\Models\Pipeline::CHANNEL_WHATSAPP;
    $st = $isCreate ? ['Borrador sin guardar', 'neu'] : ($pipeline->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu']);
    $tone = Cat::TONES[$st[1]];
    $modeLabel = $isCreate ? 'Creando' : ($isEdit ? 'Editando' : 'Modo ver');
    $modeIcon = $isCreate ? $IC['plus'] : ($isEdit ? $IC['pencil'] : $IC['eye']);
    $counts = ['etapas' => count($stages), 'negocios' => $deals ? count($deals['rows']) : 0];
@endphp
<section class="pvf-head" aria-label="Encabezado del registro" id="pvfHead">
    <div class="pvf-head__row">
        <div class="pvf-head__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['layers'] }}"></path></svg></div>
        <div class="pvf-head__main">
            <span class="pvf-head__eyebrow" id="pvfHeadEyebrow">PIPELINE · {{ $isChat ? 'CHATS' : 'NEGOCIOS' }}</span>
            <div class="pvf-head__titlebar">
                <h1 class="pvf-head__title" id="pvfHeadTitle">{{ $pipeline->name !== '' && $pipeline->name !== null ? $pipeline->name : 'Nuevo pipeline' }}</h1>
                <span class="pvf-pill" id="pvfHeadStatus" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pvf-pill__dot" style="background: {{ $tone[2] }};"></span><span data-text>{{ $st[0] }}</span></span>
                <span class="pvf-pill pvf-pill--mode {{ $isView ? 'is-view' : 'is-edit' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
            </div>
            <div class="pvf-head__keys">
                <span>Tipo <b id="pvfHeadTipo">{{ $isChat ? 'Chats (Embudo de Venta)' : 'Negocios' }}</b></span>
                <span>Predeterminado <b id="pvfHeadDef">{{ $pipeline->is_default ? 'Sí' : 'No' }}</b></span>
                <span>Etapas <b id="pvfHeadStages">{{ count($stages) }}</b></span>
            </div>
        </div>
        @if (! $isCreate)
            <div class="pvf-head__chips">
                <div class="pvf-numchip"><span class="pvf-numchip__l">ETAPAS</span><span class="pvf-numchip__v" id="pvfNumStages">{{ $stats['stages'] }}</span></div>
                <div class="pvf-numchip"><span class="pvf-numchip__l">NEGOCIOS</span><span class="pvf-numchip__v">{{ number_format($stats['deals']) }}</span></div>
                <div class="pvf-numchip"><span class="pvf-numchip__l">PONDERADO</span><span class="pvf-numchip__v" style="color: #15803d">{{ Cat::moneyCompact($stats['weighted']) }}</span></div>
            </div>
        @else
            <div class="pvf-prog" id="pvfProg" aria-label="Avance de las secciones obligatorias">
                <span class="pvf-prog__top"><span class="pvf-prog__l">AVANCE</span><span class="pvf-prog__r" id="pvfProgRight">Faltan 2</span></span>
                <span class="pvf-prog__txt"><span class="pvf-prog__n" id="pvfProgText">0 de 2</span> secciones obligatorias completas</span>
                <span class="pvf-prog__segs" aria-hidden="true" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                    <span data-seg="general" title="Datos generales: faltan obligatorios"></span>
                    <span data-seg="etapas" title="Etapas: faltan obligatorios"></span>
                </span>
            </div>
        @endif
    </div>
    <div class="pvf-head__tabsrow">
        <div class="pvf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="pipelines-ficha"
             data-from-url="{{ $isCreate || (request()->filled('tab') && array_key_exists(request('tab'), $tabs)) ? '1' : '0' }}">
            @foreach ($tabs as $slug => [$label, $icon])
                @continue($isCreate && in_array($slug, ['negocios', 'historial'], true))
                @php $cnt = (int) ($counts[$slug] ?? 0); @endphp
                <button type="button" class="pvf-tab" role="tab" id="sap-tab-{{ $slug }}" data-sap-tab="{{ $slug }}"
                        aria-selected="{{ $slug === $activeTab ? 'true' : 'false' }}" tabindex="{{ $slug === $activeTab ? '0' : '-1' }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC[$icon] }}"></path></svg>
                    {{ $label }}
                    <span class="pvf-tab__done" data-tab-done hidden title="Sección completa" role="img" aria-label="Sección completa"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg></span>
                    <span class="pvf-tab__dot" data-tab-dot hidden role="img"></span>
                    @if (in_array($slug, ['etapas', 'negocios'], true))<span class="pvf-tab__count" data-tab-count @if ($cnt === 0) hidden @endif>{{ $cnt }}</span>@endif
                    <span class="pvf-tab__err" data-tab-err hidden role="img"></span>
                    <span data-sap-tab-badge hidden></span>
                </button>
            @endforeach
        </div>
        @if ($isCreate)
            <span class="pvf-legend" aria-hidden="true" title="Palomita verde: sección completa · Punto naranja: faltan campos obligatorios · * campo obligatorio">
                <span><span class="pvf-legend__ok"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span>Completa</span>
                <span><span class="pvf-legend__dot"></span>Pendiente</span>
            </span>
        @endif
    </div>
</section>
