{{-- Un campo del formulario de la ficha (porte del <label> de la sección «form» del diseño):
     etiqueta 12.5px/600 con « *» o «(opcional)» y «· pista»; control de 30 px; mensaje de error rojo.
     Props: k, l, type (text|area|f4|switch), req, full, hint, mono, opts (valor => etiqueta), entity, multi, onT, offT,
     link (en Ver, el valor es un enlace). --}}
@php
    $type = $type ?? 'text';
    $req = $req ?? false;
    $full = $full ?? false;
    $hint = $hint ?? null;
    $mono = $mono ?? false;
    $multi = $multi ?? false;
    $opts = $opts ?? [];
    $entity = $entity ?? $k;
    $onT = $onT ?? "Sí";
    $offT = $offT ?? "No";
    $ro = ! $editing;
    $raw = $values[$k] ?? '';
    $f4Url = \Illuminate\Support\Facades\Route::has('admin.clients-v2.f4') ? route('admin.clients-v2.f4', $entity ?? $k) : null;
    $optLabel = function ($v) use ($opts) { return $v === '' || $v === null ? '' : ($opts[$v] ?? $v); };
@endphp
<label class="clf-f {{ $full ? 'is-full' : '' }}" data-field="{{ $k }}" @if ($type === 'f4' || $type === 'switch') for="fld-{{ $k }}-input" @endif>
    <span class="clf-f__l" title="{{ $hint }}"><span class="clf-f__lt">{{ $l }}@if ($req)<span class="clf-f__req"> *</span>@endif</span>@if ($editing && ! $req)<span class="clf-f__opt">(opcional)</span>@endif @if ($hint)<span class="fhint">· {{ $hint }}</span>@endif</span>
    @if ($ro && ($link ?? false) && preg_match('#^https?://#i', (string) $raw))
        <a id="fld-{{ $k }}" class="fld clf-in clf-link" href="{{ $raw }}" target="_blank" rel="noopener noreferrer" title="Abrir {{ $raw }}">{{ preg_replace('#^https?://#i', '', rtrim($raw, '/')) }}</a>
    @elseif ($type === 'text')
        <span class="clf-f__wrap">
            <input id="fld-{{ $k }}" name="{{ $k }}" class="fld clf-in {{ $mono ? 'is-mono' : '' }}" value="{{ $raw }}" @if ($ro) readonly @endif autocomplete="off" aria-describedby="msg-{{ $k }}">
            <svg class="clf-f__erricon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
        </span>
    @elseif ($type === 'area')
        <textarea id="fld-{{ $k }}" name="{{ $k }}" class="fld clf-in clf-area" rows="2" @if ($ro) readonly @endif aria-describedby="msg-{{ $k }}">{{ $raw }}</textarea>
    @elseif ($type === 'switch')
        @php $on = (bool) $raw; @endphp
        <button type="button" id="fld-{{ $k }}" class="clf-sw" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" data-on="{{ $onT }}" data-off="{{ $offT }}" @if ($ro) disabled @endif>
            <span class="clf-sw__track"><span class="clf-sw__knob"></span></span>
            <span data-sw-label>{{ $on ? $onT : $offT }}</span>
        </button>
        <input type="hidden" name="{{ $k }}" value="{{ $on ? '1' : '0' }}">
    @elseif ($type === 'f4')
        @if ($ro)
            <input id="fld-{{ $k }}" class="fld clf-in" readonly value="{{ $multi ? collect($raw)->pluck('label')->implode(', ') : $optLabel($raw) }}" placeholder="—">
        @elseif ($multi)
            <span class="clf-f__wrap clf-f4">
                <x-sap.f4-field :name="$k" :id="'fld-' . $k" :entity="$entity ?? $k" :url="$f4Url" :multi="true" :display="$raw"
                    :allow-create="true" placeholder="Elegir… (F4)" :title="'Seleccionar ' . mb_strtolower($l)" />
            </span>
        @else
            <span class="clf-f__wrap clf-f4">
                <x-sap.f4-field :name="$k" :id="'fld-' . $k" :entity="$entity ?? $k" :url="$f4Url" :value="$raw !== '' ? $raw : null" :display="$optLabel($raw)"
                    :required="$req" :placeholder="($placeholder ?? 'Elegir…') . ' (F4)'" :title="'Seleccionar ' . mb_strtolower($l)" />
                <svg class="clf-f__erricon is-f4" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
            </span>
        @endif
    @endif
    <span class="clf-f__msg" id="msg-{{ $k }}" hidden></span>
</label>
