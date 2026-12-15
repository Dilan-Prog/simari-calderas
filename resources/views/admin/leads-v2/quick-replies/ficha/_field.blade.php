{{-- Un campo de la ficha de Respuestas rápidas (porte del <label> de la sección «form» del diseño, igual que
     Clientes y Pipelines): etiqueta 12.5px/600 con « *» o «(opcional)» y «· pista»; control de 30 px (textarea
     rows 2 en «area»); mensaje de error rojo. Props: k, l, type (text|area|switch), req, full, hint, value, onT,
     offT, ro, mono, inputmode, maxlength. --}}
@php
    $type = $type ?? 'text';
    $req = $req ?? false;
    $full = $full ?? false;
    $hint = $hint ?? null;
    $onT = $onT ?? 'Sí';
    $offT = $offT ?? 'No';
    $ro = $ro ?? ! $editing;
    $mono = $mono ?? false;
    $value = $value ?? '';
@endphp
<label class="rrf-f {{ $full ? 'is-full' : '' }}" data-field="{{ $k }}" @if ($type === 'switch') for="fld-{{ $k }}" @endif>
    <span class="rrf-f__l" title="{{ $hint }}"><span class="rrf-f__lt">{{ $l }}@if ($req)<span class="rrf-f__req"> *</span>@endif</span>@if (! $ro && ! $req && $type !== 'switch')<span class="rrf-f__opt"> (opcional)</span>@endif @if ($hint)<span class="fhint">· {{ $hint }}</span>@endif</span>
    @if ($type === 'text')
        <span class="rrf-f__wrap">
            <input id="fld-{{ $k }}" name="{{ $k }}" class="fld rrf-in {{ $mono ? 'is-mono' : '' }}" value="{{ $value }}" @if ($ro) readonly @endif autocomplete="off" aria-describedby="msg-{{ $k }}"
                   @isset($inputmode) inputmode="{{ $inputmode }}" @endisset @isset($maxlength) maxlength="{{ $maxlength }}" @endisset>
            <svg class="rrf-f__erricon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
        </span>
    @elseif ($type === 'area')
        <textarea id="fld-{{ $k }}" name="{{ $k }}" class="fld rrf-in rrf-area" rows="{{ $rows ?? 2 }}" @if ($ro) readonly @endif aria-describedby="msg-{{ $k }}" @isset($maxlength) maxlength="{{ $maxlength }}" @endisset>{{ $value }}</textarea>
    @elseif ($type === 'switch')
        @php $on = (bool) $value; @endphp
        <button type="button" id="fld-{{ $k }}" class="rrf-sw" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" data-on="{{ $onT }}" data-off="{{ $offT }}" @if ($ro) disabled @endif aria-describedby="msg-{{ $k }}">
            <span class="rrf-sw__track"><span class="rrf-sw__knob"></span></span>
            <span data-sw-label>{{ $on ? $onT : $offT }}</span>
        </button>
    @endif
    <span class="rrf-f__msg" id="msg-{{ $k }}" hidden></span>
</label>
