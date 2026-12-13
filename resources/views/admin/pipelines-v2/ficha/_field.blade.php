{{-- Un campo de la ficha de Pipelines (porte del <label> de la sección «form» del diseño, igual que Clientes):
     etiqueta 12.5px/600 con « *» o «(opcional)» y «· pista»; control de 30 px; mensaje de error rojo.
     Props: k, l, type (text|f4|switch|ro), req, full, hint, value, display, entity, multi, onT, offT, ro, inputmode. --}}
@php
    $type = $type ?? 'text';
    $req = $req ?? false;
    $full = $full ?? false;
    $hint = $hint ?? null;
    $multi = $multi ?? false;
    $onT = $onT ?? 'Sí';
    $offT = $offT ?? 'No';
    $ro = $ro ?? ! $editing;
    $value = $value ?? '';
    $display = $display ?? $value;
    $f4Url = isset($entity) ? route('admin.pipelines-v2.f4', $entity) : null;
@endphp
<label class="pvf-f {{ $full ? 'is-full' : '' }}" data-field="{{ $k }}" @if ($type === 'f4' || $type === 'switch') for="fld-{{ $k }}-input" @endif>
    <span class="pvf-f__l" title="{{ $hint }}"><span class="pvf-f__lt">{{ $l }}@if ($req)<span class="pvf-f__req"> *</span>@endif</span>@if (! $ro && ! $req && $type !== 'switch')<span class="pvf-f__opt">(opcional)</span>@endif @if ($hint)<span class="fhint">· {{ $hint }}</span>@endif</span>
    @if ($type === 'text')
        <span class="pvf-f__wrap">
            <input id="fld-{{ $k }}" name="{{ $k }}" class="fld pvf-in" value="{{ $value }}" @if ($ro) readonly @endif autocomplete="off" aria-describedby="msg-{{ $k }}" @isset($inputmode) inputmode="{{ $inputmode }}" @endisset>
            <svg class="pvf-f__erricon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
        </span>
    @elseif ($type === 'switch')
        @php $on = (bool) $value; @endphp
        <button type="button" id="fld-{{ $k }}" class="pvf-sw" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" data-on="{{ $onT }}" data-off="{{ $offT }}" @if ($ro) disabled @endif>
            <span class="pvf-sw__track"><span class="pvf-sw__knob"></span></span>
            <span data-sw-label>{{ $on ? $onT : $offT }}</span>
        </button>
    @elseif ($type === 'f4' && ! $ro)
        <span class="pvf-f__wrap pvf-f4">
            @if ($multi)
                <x-sap.f4-field :name="$k" :id="'fld-' . $k" :entity="$entity" :url="$f4Url" :multi="true" :display="$display ?: []"
                    placeholder="Elegir… (F4)" :title="'Seleccionar ' . mb_strtolower($l)" />
            @else
                <x-sap.f4-field :name="$k" :id="'fld-' . $k" :entity="$entity" :url="$f4Url" :value="$value !== '' ? $value : null" :display="$display"
                    :required="$req" placeholder="Elegir… (F4)" :title="'Seleccionar ' . mb_strtolower($l)" />
            @endif
        </span>
    @else
        <input id="fld-{{ $k }}" class="fld pvf-in" readonly value="{{ is_array($display) ? collect($display)->pluck('label')->implode(', ') : $display }}" placeholder="—">
    @endif
    <span class="pvf-f__msg" id="msg-{{ $k }}" hidden></span>
</label>
