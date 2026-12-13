{{-- Encabezado de objeto de la ficha de Audiencias (M.head de Comunicacion-audiences.dc.html, mismo motor que
     Respuestas rápidas): ícono filter 44 px, eyebrow «AUDIENCIA · PERSONALIZADA MANUAL / DINÁMICA POR REGLAS», nombre
     o «Nueva audiencia», estado (Vacía · Sincronizada · Sin lista · Nueva), modo, ID «AUD-0004», claves (Creada por,
     Creada), cifras MIEMBROS · CON CORREO · CON WHATSAPP · ORIGEN · ÚLTIMA SYNC · LISTA VINCULADA (Ver/Editar) o
     AVANCE (Crear) y las pestañas. Los ids aufHead* los actualiza audiences-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\AudiencesV2\FichaController as F;
    use App\Http\Controllers\Backend\AudiencesV2\Shape as S;
    $IC = F::IC;
    $manual = $form['tipo'] === 'manual';
    $st = $isNew ? ['Nueva', 'info'] : (! $count ? ['Vacía', 'neu'] : ($audience->email_list_id ? ['Sincronizada', 'ok'] : ['Sin lista', 'info']));
    $tone = S::TONES[$st[1]];
    $modeLabel = $isCreate ? 'Creando' : ($isEdit ? 'Editando' : 'Modo ver');
    $modeIcon = $isCreate ? $IC['plus'] : ($isEdit ? $IC['pencil'] : $IC['eye']);
    $origin = S::originKey($form);
    $nOrigins = count(array_filter([$form['chEnt'], $form['chCor'], $form['chCli']]));
    $originTxt = $nOrigins > 1 ? 'Mixta' : ($nOrigins ? S::CH[$origin] : '—');
    $reqTabs = $manual ? ['general', 'origen', 'miembros'] : ['general', 'origen'];
@endphp
<section class="auf-head" aria-label="Encabezado del registro" id="aufHead">
    <div class="auf-head__row">
        <div class="auf-head__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['filter'] }}"></path></svg></div>
        <div class="auf-head__main">
            <span class="auf-head__eyebrow" id="aufHeadEyebrow">AUDIENCIA · {{ $manual ? 'PERSONALIZADA MANUAL' : 'DINÁMICA POR REGLAS' }}</span>
            <div class="auf-head__titlebar">
                <h1 class="auf-head__title" id="aufHeadTitle">{{ $label }}</h1>
                <span class="auf-pill" id="aufHeadStatus" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="auf-pill__dot" style="background: {{ $tone[2] }};"></span><span data-text>{{ $st[0] }}</span></span>
                <span class="auf-pill auf-pill--mode {{ $isView ? 'is-view' : 'is-edit' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
            </div>
            <div class="auf-head__keys">
                <span>ID <b class="is-mono">{{ $isNew ? 'AUD-nueva' : S::code($audience->id) }}</b></span>
                <span>Creada por <b>{{ $isNew ? S::userShort(auth()->user()) : S::userShort($audience->creator) }}</b></span>
                <span>Creada <b>{{ $isNew ? 'hoy' : S::date($audience->created_at) }}</b></span>
            </div>
        </div>
        @if (! $isCreate)
            <div class="auf-head__chips">
                <div class="auf-numchip"><span class="auf-numchip__l">MIEMBROS</span><span class="auf-numchip__v" id="aufNumMembers">{{ number_format($count) }}</span></div>
                <div class="auf-numchip"><span class="auf-numchip__l">CON CORREO</span><span class="auf-numchip__v">{{ number_format($counts['email'] ?? 0) }}</span></div>
                <div class="auf-numchip" title="WhatsApp solo existe en los leads"><span class="auf-numchip__l">CON WHATSAPP</span><span class="auf-numchip__v">{{ number_format($counts['wa'] ?? 0) }}</span></div>
                <div class="auf-numchip"><span class="auf-numchip__l">ORIGEN</span><span class="auf-numchip__v is-sm" id="aufNumOrigin">{{ $originTxt }}</span></div>
                {{-- ÚLTIMA SYNC: no se guarda la fecha de sincronización → «—». --}}
                <div class="auf-numchip" title="No se guarda la fecha de la última sincronización"><span class="auf-numchip__l">ÚLTIMA SYNC</span><span class="auf-numchip__v is-sm">—</span></div>
                <div class="auf-numchip"><span class="auf-numchip__l">LISTA VINCULADA</span><span class="auf-numchip__v is-sm">{{ $audience->email_list_id ? 'Sí' : 'No' }}</span></div>
            </div>
        @else
            <div class="auf-prog" id="aufProg" aria-label="Avance de las secciones obligatorias">
                <span class="auf-prog__top"><span class="auf-prog__l">AVANCE</span><span class="auf-prog__r" id="aufProgRight">Faltan {{ count($reqTabs) }}</span></span>
                <span class="auf-prog__txt"><span class="auf-prog__n" id="aufProgText">0 de {{ count($reqTabs) }}</span> secciones obligatorias completas</span>
                <span class="auf-prog__segs" aria-hidden="true" id="aufProgSegs" style="grid-template-columns: repeat({{ count($reqTabs) }}, minmax(0, 1fr));">
                    @foreach (['general', 'origen', 'miembros'] as $seg)
                        <span data-seg="{{ $seg }}" @if (! in_array($seg, $reqTabs, true)) hidden @endif></span>
                    @endforeach
                </span>
            </div>
        @endif
    </div>
    <div class="auf-head__tabsrow">
        <div class="auf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="audiences-ficha"
             data-from-url="{{ $isCreate || (request()->filled('tab') && array_key_exists(request('tab'), $tabs)) ? '1' : '0' }}">
            @foreach ($tabs as $slug => [$tlabel, $icon, $when])
                @php
                    $show = $isView ? in_array($when, ['ver', 'members'], true) : $when !== 'ver';
                    $hiddenByType = ! $isView && (($when === 'rules' && $manual) || ($when === 'members' && ! $manual));
                @endphp
                @continue(! $show)
                <button type="button" class="auf-tab" role="tab" id="sap-tab-{{ $slug }}" data-sap-tab="{{ $slug }}" data-when="{{ $when }}"
                        aria-selected="{{ $slug === $activeTab ? 'true' : 'false' }}" tabindex="{{ $slug === $activeTab ? '0' : '-1' }}" @if ($hiddenByType) hidden @endif>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC[$icon] }}"></path></svg>
                    {{ $tlabel }}
                    <span class="auf-tab__done" data-tab-done hidden title="Sección completa" role="img" aria-label="Sección completa"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg></span>
                    <span class="auf-tab__dot" data-tab-dot hidden role="img"></span>
                    @if ($slug === 'miembros' && ! $isNew && $count)<span class="auf-tab__count" data-tab-count>{{ number_format($count) }}</span>@endif
                    @if (($slug === 'reglasv' || $slug === 'reglas') && ! $isNew && count($ruleItems))<span class="auf-tab__count">{{ count($ruleItems) }}</span>@endif
                    <span class="auf-tab__err" data-tab-err hidden role="img"></span>
                    @if ($slug === 'registro')<span class="au-prop">propuesta</span>@endif
                    <span data-sap-tab-badge hidden></span>
                </button>
            @endforeach
        </div>
        @if ($isCreate)
            <span class="auf-legend" aria-hidden="true" title="Palomita verde: sección completa · Punto naranja: faltan campos obligatorios · * campo obligatorio">
                <span><span class="auf-legend__ok"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span>Completa</span>
                <span><span class="auf-legend__dot"></span>Pendiente</span>
            </span>
        @endif
    </div>
</section>
