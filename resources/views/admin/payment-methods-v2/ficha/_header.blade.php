{{-- Encabezado de la ficha de Métodos de Pago (M.head del diseño). Los data-h-* los actualiza payment-methods-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\PaymentMethodsV2\PaymentMethodsData as Data;

    $IC = [
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'sliders' => 'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6',
        'filter' => 'M10 20a1 1 0 0 0 .553.895l2 1A1 1 0 0 0 14 21v-7a2 2 0 0 1 .517-1.341L21.74 4.67A1 1 0 0 0 21 3H3a1 1 0 0 0-.742 1.67l7.225 7.989A2 2 0 0 1 10 14z',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'card' => 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM2 10h20M6 15h4',
    ];
    $tone = Data::TONES[$method->is_active ? 'ok' : 'neu'];
    $svg = fn ($d, $s = 15) => '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"></path></svg>';
@endphp
<section class="pvf-head" aria-label="Encabezado del registro">
    <div class="pvf-head__row">
        <div class="pvf-head__icon" aria-hidden="true" style="background: #e6f4ea;">{!! $svg($IC['card'], 22) !!}</div>
        <div class="pvf-head__main">
            <span class="pvf-head__eyebrow">MÉTODO DE PAGO · <span data-h-type>{{ mb_strtoupper(Data::TYPES[$method->type] ?? $method->type) }}</span></span>
            <div class="pvf-head__titlebar">
                <h1 class="pvf-head__title" data-h-name>{{ $method->name ?: 'Nuevo método de pago' }}</h1>
                <span class="pvf-pill" data-h-status style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pvf-pill__dot" style="background: {{ $tone[2] }};"></span><span data-text>{{ $method->is_active ? 'Activo' : 'Inactivo' }}</span></span>
                <span class="pvf-pill pvf-pill--mode {{ $editing ? 'is-edit' : 'is-view' }}">{{ ['crear' => 'Creando', 'editar' => 'Editando', 'ver' => 'Modo ver'][$mode] }}</span>
            </div>
            <div class="pvf-head__keys">
                <span>Orden <b>{{ $method->sort_order }}</b></span>
                <span>Detalle <b>{{ $method->exists ? Data::detail($method) : '—' }}</b></span>
            </div>
        </div>
        @if ($method->exists)
            <div class="pvf-head__chips">
                <div class="pvf-numchip"><span class="pvf-numchip__l">EN LA TIENDA</span><span class="pvf-numchip__v" @if (in_array($shop[0], ['claves', 'sin-cobro'], true)) style="color: {{ Data::TONES['warn'][0] }}" @endif>{{ $shop[1] }}</span></div>
                <div class="pvf-numchip"><span class="pvf-numchip__l">PEDIDOS</span><span class="pvf-numchip__v">{{ number_format($orders) }}</span></div>
            </div>
        @endif
    </div>
    <div class="pvf-head__tabsrow">
        <div class="pvf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="payment-methods-ficha"
             data-from-url="{{ $mode === 'crear' || isset($tabs[(string) request('tab')]) ? '1' : '0' }}">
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
