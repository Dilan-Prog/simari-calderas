@props([
    'tabs' => [],        // [['key'=>'informacion','label'=>'Información básica','badge'=>null|['type'=>'count','value'=>3], 'count'=>?int]] · 'count' agrega un contador aparte del estado
    'active' => null,
    'pageKey' => null,   // clave para recordar la última pestaña (localStorage)
])
@php
    /*
     * Pestañas compactas (30 px). Paneles: [data-sap-tab-panel="clave"] en
     * cualquier parte de la página. ?tab= en la URL; SAP.tabs.show(clave).
     */
    $keys = collect($tabs)->pluck('key')->all();
    $current = request('tab');
    if (! in_array($current, $keys, true)) $current = $active && in_array($active, $keys, true) ? $active : ($keys[0] ?? null);
    $fromUrl = in_array(request('tab'), $keys, true);
@endphp
<div {{ $attributes->merge(['class' => 'sap-tabs']) }} role="tablist" data-sap-tabs
     data-active="{{ $current }}" @if ($pageKey) data-page-key="{{ $pageKey }}" @endif data-from-url="{{ $fromUrl ? '1' : '0' }}">
    @foreach ($tabs as $t)
        @php $b = $t['badge'] ?? null; @endphp
        <button type="button" class="sap-tab" role="tab" id="sap-tab-{{ $t['key'] }}"
                data-sap-tab="{{ $t['key'] }}"
                aria-selected="{{ $t['key'] === $current ? 'true' : 'false' }}"
                tabindex="{{ $t['key'] === $current ? '0' : '-1' }}">
            <span class="sap-tab__label">{{ $t['label'] }}</span>
            <span class="sap-tab__badge" data-sap-tab-badge
                  @if ($b) data-type="{{ $b['type'] }}" @else hidden @endif>@if ($b){{ $b['type'] === 'ok' ? '✓' : ($b['type'] === 'pending' ? '' : ($b['value'] ?? '')) }}@endif</span>
            @if (array_key_exists('count', $t))
                @php $cn = (int) ($t['count'] ?? 0); @endphp
                <span class="sap-tab__count" data-sap-tab-count @if ($cn <= 0) hidden @endif>{{ $cn > 0 ? $cn : '' }}</span>
            @endif
        </button>
    @endforeach
</div>
