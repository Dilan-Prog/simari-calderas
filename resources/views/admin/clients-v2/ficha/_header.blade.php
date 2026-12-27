{{-- Encabezado de objeto de la ficha de Clientes (porte literal de la sección «Encabezado del registro» de
     VentasCRM-clients.dc.html): ícono tag 44 px, eyebrow, título, estado, modo, línea de claves, cifras (Ver/Editar)
     o AVANCE (Crear), y debajo las pestañas con ícono, contador, contador rojo de errores y palomita/punto (Crear).
     Las pestañas usan los atributos de sap-tabs.js ([data-sap-tabs]/[data-sap-tab]); los ids clfHead* los
     actualiza clients-ficha.js. --}}
@php
    use App\Support\ClientCatalogs;
    $IC = [
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'globe' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z',
        'msg' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
        'doc' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        'box' => 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.3 7l8.7 5 8.7-5',
        'wrench' => 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
        'flow' => 'M6 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM18 15a3 3 0 1 0 0 6 3 3 0 0 0 0-6ZM6 9v3a3 3 0 0 0 3 3h6',
        'sheet' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h8M8 17h8M10 9H8',
        'filter' => 'M22 3H2l8 9.46V19l4 2v-8.54L22 3z',
        'link' => 'M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'tag' => 'M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42zM7.5 8a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1z',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'plus' => 'M5 12h14M12 5v14',
    ];

    $h = $data['header'] ?? null;
    $st = $isCreate ? ['Borrador sin guardar', 'neu'] : ($h['status'] ?? ClientCatalogs::statusChip($customer->status));
    $tone = ClientCatalogs::TONES[$st[1]] ?? ClientCatalogs::TONES['neu'];
    $modeLabel = $isCreate ? 'Creando' : ($isEdit ? 'Editando' : 'Modo ver');
    $modeIcon = $isCreate ? $IC['plus'] : ($isEdit ? $IC['pencil'] : $IC['eye']);
    $srcLabel = $values['src'] !== '' ? ClientCatalogs::sourceLabel($values['src']) : '—';
@endphp
<section class="clf-head" aria-label="Encabezado del registro" id="clfHead">
    <div class="clf-head__row">
        @php $logoUrl = $customer->logo_url; $logoEdit = $isEdit && \App\Models\Customer::supportsLogo(); @endphp
        <div class="clf-logo {{ $logoUrl ? 'has-logo' : '' }}" id="clfLogo">
            @if ($logoEdit)
                <button type="button" class="clf-head__icon" id="clfLogoPick" title="Subir el logo del cliente (JPG, PNG o WEBP, hasta 4 MB)" aria-label="Subir o cambiar el logo del cliente">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['tag'] }}"></path></svg>
                    <img id="clfLogoImg" alt="Logo del cliente" @if ($logoUrl) src="{{ $logoUrl }}" @endif>
                    <span class="clf-logo__tip" aria-hidden="true">Logo</span>
                </button>
                <button type="button" class="clf-logo__x" id="clfLogoDel" title="Quitar el logo" aria-label="Quitar el logo del cliente">×</button>
                <input type="file" id="clfLogoFile" accept="image/jpeg,image/png,image/webp" data-url="{{ route('admin.clients-v2.logo.store', $customer->id) }}" hidden>
            @else
                <div class="clf-head__icon" @if (! $logoUrl) aria-hidden="true" @endif>
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['tag'] }}"></path></svg>
                    @if ($logoUrl)<img src="{{ $logoUrl }}" alt="Logo del cliente">@endif
                </div>
            @endif
        </div>
        <div class="clf-head__main">
            <span class="clf-head__eyebrow" id="clfHeadEyebrow">{{ ClientCatalogs::eyebrow($values['tipo'] ?: null) }}</span>
            <div class="clf-head__titlebar">
                <h1 class="clf-head__title" id="clfHeadTitle">{{ $values['company'] ?: ($values['name'] ?: 'Nuevo cliente') }}</h1>
                <span class="clf-pill" id="clfHeadStatus" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="clf-pill__dot" style="background: {{ $tone[2] }};"></span><span data-text>{{ $st[0] }}</span></span>
                <span class="clf-pill clf-pill--mode {{ $isView ? 'is-view' : 'is-edit' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
            </div>
            <div class="clf-head__keys">
                <span>RFC <b class="is-mono" id="clfHeadRfc">{{ $values['rfc'] !== '' ? $values['rfc'] : '—' }}</b></span>
                <span>Contacto <b id="clfHeadName">{{ $values['name'] !== '' ? $values['name'] : '—' }}</b></span>
                <span>Teléfono <b id="clfHeadPhone">{{ $values['phone'] !== '' ? $values['phone'] : '—' }}</b></span>
                <span>Origen <b id="clfHeadSrc">{{ $srcLabel }}</b></span>
            </div>
        </div>
        @if (! $isCreate && $h)
            <div class="clf-head__chips">
                @foreach ($h['numbers'] as [$l, $v, $c])
                    <div class="clf-numchip">
                        <span class="clf-numchip__l">{{ $l }}</span>
                        <span class="clf-numchip__v" @if ($c) style="color: {{ $c }}" @endif>{{ $v }}</span>
                    </div>
                @endforeach
            </div>
        @endif
        @if ($isCreate)
            <div class="clf-prog" id="clfProg" aria-label="Avance de las secciones obligatorias">
                <span class="clf-prog__top"><span class="clf-prog__l">AVANCE</span><span class="clf-prog__r" id="clfProgRight">Faltan 1</span></span>
                <span class="clf-prog__txt"><span class="clf-prog__n" id="clfProgText">0 de 1</span> secciones obligatorias completas</span>
                <span class="clf-prog__segs" aria-hidden="true" style="grid-template-columns: repeat(1, minmax(0, 1fr));">
                    <span data-seg="general" title="General: faltan obligatorios"></span>
                </span>
            </div>
        @endif
    </div>
    <div class="clf-head__tabsrow">
        <div class="clf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="clients-ficha"
             data-from-url="{{ $isCreate || (request()->filled('tab') && array_key_exists(request('tab'), $tabs)) ? '1' : '0' }}">
            @foreach ($tabs as $slug => [$label, $icon])
                @php $cnt = (int) ($counts[$slug] ?? 0); @endphp
                <button type="button" class="clf-tab" role="tab" id="sap-tab-{{ $slug }}" data-sap-tab="{{ $slug }}"
                        aria-selected="{{ $slug === $activeTab ? 'true' : 'false' }}" tabindex="{{ $slug === $activeTab ? '0' : '-1' }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC[$icon] }}"></path></svg>
                    {{ $label }}
                    <span class="clf-tab__done" data-tab-done hidden title="Sección completa" role="img" aria-label="Sección completa"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg></span>
                    <span class="clf-tab__dot" data-tab-dot hidden role="img"></span>
                    @if ($cnt > 0)<span class="clf-tab__count" data-tab-count>{{ $cnt }}</span>@endif
                    <span class="clf-tab__err" data-tab-err hidden role="img"></span>
                    <span data-sap-tab-badge hidden></span>
                </button>
            @endforeach
        </div>
        @if ($isCreate)
            <span class="clf-legend" aria-hidden="true" title="Palomita verde: sección completa · Punto naranja: faltan campos obligatorios · * campo obligatorio">
                <span><span class="clf-legend__ok"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span>Completa</span>
                <span><span class="clf-legend__dot"></span>Pendiente</span>
            </span>
        @endif
    </div>
</section>
