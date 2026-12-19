{{-- Encabezado de objeto de la ficha de Almacenes (M.head del diseño): ícono layers con tinte, eyebrow «ALMACÉN»,
     nombre o «Nuevo almacén», Activo/Inactivo, modo, claves (ID, Ubicación, Alta), cifras MOVIMIENTOS · PRODUCTOS ·
     UBICACIONES y las pestañas con ícono y contador. Los ids wvfHead* los actualiza warehouses-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\WarehousesV2\WarehouseCatalog as Cat;
    $IC = [
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'box' => 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.3 7l8.7 5 8.7-5',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'layers' => 'm12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83ZM2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'plus' => 'M5 12h14M12 5v14',
    ];
    $st = $warehouse->is_active ? ['Activo', 'ok'] : ['Inactivo', 'neu'];
    $tone = Cat::TONES[$st[1]];
    $modeLabel = $isCreate ? 'Creando' : ($isEdit ? 'Editando' : 'Modo ver');
    $modeIcon = $isCreate ? $IC['plus'] : ($isEdit ? $IC['pencil'] : $IC['eye']);
    $counts = ['ubicaciones' => $stats['locs'], 'existencias' => $stats['skus']];
@endphp
<section class="pvf-head" aria-label="Encabezado del registro" id="wvfHead">
    <div class="pvf-head__row">
        <div class="pvf-head__icon" aria-hidden="true" style="background: {{ Cat::tint($warehouse->id) }};"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['layers'] }}"></path></svg></div>
        <div class="pvf-head__main">
            <span class="pvf-head__eyebrow">ALMACÉN</span>
            <div class="pvf-head__titlebar">
                <h1 class="pvf-head__title" id="wvfHeadTitle">{{ $label }}</h1>
                <span class="pvf-pill" id="wvfHeadStatus" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pvf-pill__dot" style="background: {{ $tone[2] }};"></span><span data-text>{{ $st[0] }}</span></span>
                <span class="pvf-pill pvf-pill--mode {{ $isView ? 'is-view' : 'is-edit' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
            </div>
            <div class="pvf-head__keys">
                <span>ID <b>{{ $warehouse->id ? $warehouse->code : '—' }}</b></span>
                <span>Ubicación <b id="wvfHeadLoc">{{ $warehouse->location ?: '—' }}</b></span>
                <span>Alta <b>{{ $created }}</b></span>
            </div>
        </div>
        <div class="pvf-head__chips">
            <div class="pvf-numchip"><span class="pvf-numchip__l">MOVIMIENTOS</span><span class="pvf-numchip__v">{{ number_format($stats['movs']) }}</span></div>
            <div class="pvf-numchip"><span class="pvf-numchip__l">PRODUCTOS</span><span class="pvf-numchip__v">{{ number_format($stats['skus']) }}</span></div>
            <div class="pvf-numchip"><span class="pvf-numchip__l">UBICACIONES</span><span class="pvf-numchip__v">{{ number_format($stats['locs']) }}</span></div>
        </div>
    </div>
    <div class="pvf-head__tabsrow">
        <div class="pvf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="warehouses-ficha"
             data-from-url="{{ $isCreate || (request()->filled('tab') && array_key_exists(request('tab'), $tabs)) ? '1' : '0' }}">
            @foreach ($tabs as $slug => [$tlabel, $icon])
                @php $cnt = (int) ($counts[$slug] ?? 0); @endphp
                <button type="button" class="pvf-tab" role="tab" id="sap-tab-{{ $slug }}" data-sap-tab="{{ $slug }}"
                        aria-selected="{{ $slug === $activeTab ? 'true' : 'false' }}" tabindex="{{ $slug === $activeTab ? '0' : '-1' }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC[$icon] }}"></path></svg>
                    {{ $tlabel }}
                    @if (isset($counts[$slug]))<span class="pvf-tab__count" data-tab-count @if ($cnt === 0) hidden @endif>{{ $cnt }}</span>@endif
                    <span class="pvf-tab__err" data-tab-err hidden role="img"></span>
                    <span data-sap-tab-badge hidden></span>
                </button>
            @endforeach
        </div>
    </div>
</section>
