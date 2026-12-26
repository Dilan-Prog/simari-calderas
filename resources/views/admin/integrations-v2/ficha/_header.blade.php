{{-- Encabezado de objeto de la ficha de Integraciones (M.head del diseño): grupo, nombre, estado real y pestañas. --}}
@php
    $IC = [
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'card' => 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM2 10h20M6 15h4',
        'link' => 'M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71',
        'globe' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z',
        'mail' => 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM22 7l-10 6L2 7',
        'sliders' => 'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6',
    ];
    $tones = \App\Http\Controllers\Backend\IntegrationsV2\IntegrationsCatalog::TONES;
    $tone = $tones[$status[1]];
    $svg = fn ($d, $s = 15) => '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"></path></svg>';
    $headIcon = ['Pagos' => 'card', 'Sistemas' => 'link'][$item[2]] ?? 'mail';
@endphp
<section class="pvf-head" aria-label="Encabezado del registro">
    <div class="pvf-head__row">
        <div class="pvf-head__icon" aria-hidden="true">{!! $svg($IC[$headIcon], 22) !!}</div>
        <div class="pvf-head__main">
            <span class="pvf-head__eyebrow">INTEGRACIÓN · {{ mb_strtoupper($item[2]) }}</span>
            <div class="pvf-head__titlebar">
                <h1 class="pvf-head__title">{{ $item[1] }}</h1>
                <span class="pvf-pill" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pvf-pill__dot" style="background: {{ $tone[2] }};"></span>{{ $status[0] }}</span>
                <span class="pvf-pill pvf-pill--mode {{ $editing ? 'is-edit' : 'is-view' }}">{!! $svg($IC[$editing ? 'pencil' : 'eye'], 12) !!}{{ $editing ? 'Editando' : 'Modo ver' }}</span>
            </div>
            <div class="pvf-head__keys">
                <span>Detalle <b>{{ $detail }}</b></span>
                <span>Último cambio <b>{{ $historyItems ? $historyItems[0]['when_label'] . ' · ' . $historyItems[0]['who'] : '—' }}</b></span>
            </div>
        </div>
        @isset($apps)
            <div class="pvf-head__chips">
                @foreach ($apps as $a)
                    <div class="pvf-numchip"><span class="pvf-numchip__l">{{ mb_strtoupper($a['name']) }}</span><span class="pvf-numchip__v" @unless ($a['ready']) style="color: {{ $tones['warn'][0] }}" @endunless>{{ $a['ready'] ? $a['mode_label'] : 'Faltan claves' }}</span></div>
                @endforeach
            </div>
        @endisset
    </div>
    <div class="pvf-head__tabsrow">
        <div class="pvf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="integrations-{{ $slug }}"
             data-from-url="{{ request()->filled('tab') && array_key_exists((string) request('tab'), $tabs) ? '1' : '0' }}">
            @foreach ($tabs as $ts => [$tlabel, $icon])
                <button type="button" class="pvf-tab" role="tab" id="sap-tab-{{ $ts }}" data-sap-tab="{{ $ts }}" aria-selected="{{ $ts === $activeTab ? 'true' : 'false' }}" tabindex="{{ $ts === $activeTab ? '0' : '-1' }}">
                    {!! $svg($IC[$icon]) !!}
                    {{ $tlabel }}
                    <span class="pvf-tab__err" data-tab-err hidden role="img"></span>
                    <span data-sap-tab-badge hidden></span>
                </button>
            @endforeach
        </div>
    </div>
</section>
