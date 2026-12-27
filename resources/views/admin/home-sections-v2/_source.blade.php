{{-- Origen de productos. $p = prefijo de los campos ('' | 'pcb_' | 'pc_'), $w = valores guardados, $opts, $picked, $ro. --}}
@php
    $calc = $p === 'pc_';
    $src = $w[$p . 'source'] ?? ($calc ? 'collection' : 'featured');
    $sources = $calc ? ['collection' => 'Por colección', 'manual' => 'Selección manual'] : $sourceLabels;
    if (! isset($sources[$src])) { $sources[$src] = $src . ' (no disponible aquí)'; }
    $show = fn ($k) => ! $ro || $src === $k;
@endphp
@include($F, ['fid' => $p . 'source', 'label' => 'Origen de productos', 'type' => 'select', 'tab' => 'config', 'value' => $src, 'options' => $sources])
@if (! $calc)
    @include($F, ['fid' => $p . 'limit', 'label' => 'Límite de productos', 'tab' => 'config', 'inputmode' => 'numeric', 'maxlength' => 4, 'value' => $w[$p . 'limit'] ?? null, 'hint' => 'De 1 a 50; vacío = 12'])
@endif
@foreach ($calc ? ['collection' => ['collection_id', 'Colección']] : ['category' => ['category_id', 'Categoría (incluye sus subcategorías)'], 'brand' => ['brand_id', 'Marca'], 'collection' => ['collection_id', 'Colección']] as $k => [$field, $l])
    @if ($show($k))
        <div class="hsx-when" data-hs-when="{{ $p }}source" data-is="{{ $k }}" @if ($src !== $k) hidden @endif>
            @include($F, ['fid' => $p . $field, 'label' => $l, 'type' => 'select', 'tab' => 'config', 'value' => $w[$p . $field] ?? '', 'options' => $opts[$p . $field]])
        </div>
    @endif
@endforeach
@if (! $calc && $show('tag'))
    <div class="hsx-when" data-hs-when="{{ $p }}source" data-is="tag" data-hs-tag @if ($src !== 'tag') hidden @endif>
        @include($F, ['fid' => $p . 'tag', 'label' => 'Etiqueta', 'tab' => 'config', 'value' => $w[$p . 'tag'] ?? null, 'maxlength' => 255, 'hint' => 'Etiqueta exacta del producto; al escribir salen sugerencias'])
    </div>
@endif
@if ($show('manual'))
    <div class="hsx-when is-full" data-hs-when="{{ $p }}source" data-is="manual" @if ($src !== 'manual') hidden @endif>
        @include('admin.home-sections-v2._picked', ['name' => $p . 'product_ids', 'label' => 'Productos', 'kind' => 'products', 'rows' => $picked[$p . 'product_ids'], 'empty' => 'Todavía no hay productos elegidos.'])
    </div>
@endif
@if (! $calc)
    <div class="hsx-when" data-hs-pages="product product_template product_custom" @unless (in_array($s->page, ['product', 'product_template', 'product_custom'], true)) hidden @endunless>
        @include($F, ['fid' => $p . 'exclude_current', 'label' => 'Producto que se está viendo', 'type' => 'switch', 'tab' => 'config', 'value' => ($w[$p . 'exclude_current'] ?? '1') === '1', 'onT' => 'No se repite en el carrusel', 'offT' => 'También puede salir'])
    </div>
@endif
