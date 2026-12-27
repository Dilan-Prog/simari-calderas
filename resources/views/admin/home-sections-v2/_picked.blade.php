{{-- Lista elegida a mano. Las categorías se ordenan (el sitio respeta ese orden); los productos no: el sitio los acomoda por su cuenta.
     $name (sin []), $label, $rows [[id,name,sub,st]], $ro, $kind: products | categories, $empty, $max. --}}
<div class="pyf-fld is-full" data-fid="{{ $name }}" data-tab="config" data-label="{{ $label }}">
    <span class="pyf-fld__l">{{ $label }}</span>
    <div data-hs-list data-name="{{ $name }}" @if ($kind !== 'products') data-sortable @endif @if (! empty($max)) data-max="{{ $max }}" @endif>
        @unless ($ro)
            @if ($kind === 'products')
                <div class="hsx-search">
                    <input type="search" class="pyf-in" data-hs-search placeholder="+ Agregar producto: busca por nombre o SKU…" aria-label="Agregar producto" autocomplete="off">
                    <div class="hsx-results" data-hs-results role="listbox" hidden></div>
                </div>
            @else
                <select class="pyf-in" data-f4 data-f4-block data-f4-title="Agregar categoría" data-hs-add aria-label="Agregar categoría">
                    <option value="">+ Agregar categoría…</option>
                    @foreach ($options as $id => $l)<option value="{{ $id }}">{{ $l }}</option>@endforeach
                </select>
            @endif
        @endunless
        <ul class="lgx-list hsx-picked" data-hs-rows>
            @foreach ($rows as $r)
                <li class="lgx-list__i" @if (! $ro && $kind !== 'products') draggable="true" @endif data-id="{{ $r['id'] }}">
                    @unless ($ro)<input type="hidden" name="{{ $name }}[]" value="{{ $r['id'] }}">@if ($kind !== 'products')<span class="lgx-list__grip" aria-hidden="true">⠿</span>@endif @endunless
                    <span class="lgx-list__m"><b>{{ $r['name'] }}</b>@if ($r['sub'])<small>{{ $r['sub'] }}</small>@endif</span>
                    @if ($r['st'])<span class="pv-pill pv-pill--warn">{{ $r['st'] }}</span>@endif
                    @unless ($ro)
                        @if ($kind !== 'products')<button type="button" class="lgx-ib" data-mv="-1" aria-label="Subir {{ $r['name'] }}">↑</button><button type="button" class="lgx-ib" data-mv="1" aria-label="Bajar {{ $r['name'] }}">↓</button>@endif
                        <button type="button" class="lgx-ib lgx-ib--bad" data-rm aria-label="Quitar {{ $r['name'] }}">✕</button>
                    @endunless
                </li>
            @endforeach
        </ul>
        <p class="pyf-empty" data-hs-empty @if (count($rows)) hidden @endif>{{ $empty }}</p>
    </div>
    @if ($kind === 'products' && ! $ro)<span class="pyf-fld__hint">{{ $name === 'pc_product_ids' ? 'La calculadora elige entre estos según su capacidad; el orden no importa' : 'El sitio decide el orden (los más nuevos primero); aquí solo eliges cuáles entran' }}</span>@endif
    <span class="pyf-fld__msg" role="alert" hidden></span>
</div>
