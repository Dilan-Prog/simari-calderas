{{-- Encabezado de objeto de la ficha de Respuestas rápidas (porte de «Encabezado del registro» de
     VentasCRM-leads-inbox--respuestas-rapidas.dc.html, mismo motor que Clientes y Pipelines): ícono msg 44 px,
     eyebrow «RESPUESTA RÁPIDA · BANDEJA DE LEADS», nombre o «Nueva respuesta rápida», Activa/Inactiva (Crear:
     «Borrador sin guardar»), modo, claves (Orden, Canales, Actualizó, Fecha), cifras CARACTERES · VARIABLES · USOS
     (Ver/Editar) o AVANCE (Crear), y las pestañas con ícono, contador y «propuesta». Los ids rrfHead* los
     actualiza leads-replies-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\LeadsV2\QuickReplyListController as L;
    $IC = [
        'msg' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'plus' => 'M5 12h14M12 5v14',
    ];
    $st = $isCreate ? ['Borrador sin guardar', 'neu'] : ($reply->is_active ? ['Activa', 'ok'] : ['Inactiva', 'neu']);
    $tone = L::TONES[$st[1]];
    $modeLabel = $isCreate ? 'Creando' : ($isEdit ? 'Editando' : 'Modo ver');
    $modeIcon = $isCreate ? $IC['plus'] : ($isEdit ? $IC['pencil'] : $IC['eye']);
    $chText = L::channelsText($channels);
    $body = (string) $reply->body;
@endphp
<section class="rrf-head" aria-label="Encabezado del registro" id="rrfHead">
    <div class="rrf-head__row">
        <div class="rrf-head__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['msg'] }}"></path></svg></div>
        <div class="rrf-head__main">
            <span class="rrf-head__eyebrow">RESPUESTA RÁPIDA · BANDEJA DE LEADS</span>
            <div class="rrf-head__titlebar">
                <h1 class="rrf-head__title" id="rrfHeadTitle">{{ $label }}</h1>
                <span class="rrf-pill" id="rrfHeadStatus" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="rrf-pill__dot" style="background: {{ $tone[2] }};"></span><span data-text>{{ $st[0] }}</span></span>
                <span class="rrf-pill rrf-pill--mode {{ $isView ? 'is-view' : 'is-edit' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
            </div>
            <div class="rrf-head__keys">
                <span>Orden <b class="is-mono" id="rrfHeadOrder">{{ $reply->sort_order !== null && $reply->sort_order !== '' ? $reply->sort_order : 'al final' }}</b></span>
                <span>Canales <b id="rrfHeadCh">{{ $chText !== '' ? $chText : '—' }}</b></span>
                {{-- «Actualizó»: la tabla no guarda quién editó → «—». --}}
                <span>Actualizó <b>—</b></span>
                <span>Fecha <b>{{ $reply->updated_at ? L::dateLabel($reply->updated_at) : 'ahora' }}</b></span>
            </div>
        </div>
        @if (! $isCreate)
            <div class="rrf-head__chips">
                <div class="rrf-numchip"><span class="rrf-numchip__l">CARACTERES</span><span class="rrf-numchip__v" id="rrfNumChars">{{ mb_strlen($body) }}</span></div>
                <div class="rrf-numchip"><span class="rrf-numchip__l">VARIABLES</span><span class="rrf-numchip__v" id="rrfNumVars">{{ L::varCount($body) }}</span></div>
                {{-- «Usos»: no hay contador de usos → «—». --}}
                <div class="rrf-numchip" title="Sin contador de usos todavía"><span class="rrf-numchip__l">USOS</span><span class="rrf-numchip__v">—</span></div>
            </div>
        @else
            <div class="rrf-prog" id="rrfProg" aria-label="Avance de las secciones obligatorias">
                <span class="rrf-prog__top"><span class="rrf-prog__l">AVANCE</span><span class="rrf-prog__r" id="rrfProgRight">Faltan 1</span></span>
                <span class="rrf-prog__txt"><span class="rrf-prog__n" id="rrfProgText">0 de 1</span> secciones obligatorias completas</span>
                <span class="rrf-prog__segs" aria-hidden="true" style="grid-template-columns: repeat(1, minmax(0, 1fr));">
                    <span data-seg="respuesta" title="Respuesta: faltan obligatorios"></span>
                </span>
            </div>
        @endif
    </div>
    <div class="rrf-head__tabsrow">
        <div class="rrf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="leads-replies-ficha"
             data-from-url="{{ $isCreate || (request()->filled('tab') && array_key_exists(request('tab'), $tabs)) ? '1' : '0' }}">
            @foreach ($tabs as $slug => [$tlabel, $icon])
                <button type="button" class="rrf-tab" role="tab" id="sap-tab-{{ $slug }}" data-sap-tab="{{ $slug }}"
                        aria-selected="{{ $slug === $activeTab ? 'true' : 'false' }}" tabindex="{{ $slug === $activeTab ? '0' : '-1' }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC[$icon] }}"></path></svg>
                    {{ $tlabel }}
                    <span class="rrf-tab__done" data-tab-done hidden title="Sección completa" role="img" aria-label="Sección completa"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg></span>
                    <span class="rrf-tab__dot" data-tab-dot hidden role="img"></span>
                    @if ($slug === 'variables')<span class="rrf-tab__count" data-tab-count>{{ count(L::VARS) }}</span>@endif
                    <span class="rrf-tab__err" data-tab-err hidden role="img"></span>
                    @if ($slug === 'historial')<span class="rr-prop">propuesta</span>@endif
                    <span data-sap-tab-badge hidden></span>
                </button>
            @endforeach
        </div>
        @if ($isCreate)
            <span class="rrf-legend" aria-hidden="true" title="Palomita verde: sección completa · Punto naranja: faltan campos obligatorios · * campo obligatorio">
                <span><span class="rrf-legend__ok"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span>Completa</span>
                <span><span class="rrf-legend__dot"></span>Pendiente</span>
            </span>
        @endif
    </div>
</section>
