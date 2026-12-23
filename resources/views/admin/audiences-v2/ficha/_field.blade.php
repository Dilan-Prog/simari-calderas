{{-- Un campo de la ficha de Audiencias (porte del <label> de la sección «form» del diseño, igual que
     Clientes y Pipelines): etiqueta 12.5px/600 con « *» o «(opcional)» y «· pista»; control de 30 px (textarea
     rows 2 en «area»); mensaje de error rojo. Props: k, l, type (text|area|switch|select con opts [[valor, texto]]|multi: varios valores con lupa, value separado por comas), prop (propuesta: deshabilitado), req, full, hint, value, onT,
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
    $prop = $prop ?? false;
    $opts = $opts ?? [];
@endphp
<{{ $type === 'multi' ? 'div' : 'label' }} class="auf-f {{ $full ? 'is-full' : '' }} {{ $prop ? 'is-prop' : '' }}" data-field="{{ $k }}" @if ($type === 'switch') for="fld-{{ $k }}" @endif>
    <span class="auf-f__l" title="{{ $hint }}"><span class="auf-f__lt">{{ $l }}@if ($req)<span class="auf-f__req"> *</span>@endif</span>@if (! $ro && ! $req && $type !== 'switch')<span class="auf-f__opt">(opcional)</span>@endif @if ($hint)<span class="fhint">· {{ $hint }}</span>@endif</span>
    @if ($type === 'text')
        <span class="auf-f__wrap">
            <input id="fld-{{ $k }}" name="{{ $k }}" class="fld auf-in {{ $mono ? 'is-mono' : '' }}" value="{{ $value }}" @if ($ro) readonly @endif autocomplete="off" aria-describedby="msg-{{ $k }}"
                   @isset($inputmode) inputmode="{{ $inputmode }}" @endisset @isset($maxlength) maxlength="{{ $maxlength }}" @endisset>
            <svg class="auf-f__erricon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
        </span>
    @elseif ($type === 'area')
        <textarea id="fld-{{ $k }}" name="{{ $k }}" class="fld auf-in auf-area" rows="{{ $rows ?? 2 }}" @if ($ro) readonly @endif aria-describedby="msg-{{ $k }}" @isset($maxlength) maxlength="{{ $maxlength }}" @endisset>{{ $value }}</textarea>
    @elseif ($type === 'select')
        <select data-f4-select id="fld-{{ $k }}" name="{{ $k }}" class="fld auf-in" @if ($ro || $prop) disabled @endif aria-describedby="msg-{{ $k }}" @if ($prop) title="Propuesta: hoy no existe" @endif>
            @foreach ($opts as [$ov, $ot])
                <option value="{{ $ov }}" @selected((string) $value === (string) $ov)>{{ $ot }}</option>
            @endforeach
        </select>
    @elseif ($type === 'multi')
        @php $multiOpts = collect($opts)->filter(fn ($o) => (string) $o[0] !== '')->map(fn ($o) => ['id' => (string) $o[0], 'label' => (string) $o[1]])->values()->all(); @endphp
        {{-- Varios valores: chips + lupa con casillas (audiences-ficha.js pinta los chips). El valor es «a,b,c». --}}
        <span class="sap-f4 {{ $ro ? 'sap-f4--disabled' : '' }}" data-auf-multi="{{ $k }}" data-title="{{ $l }}" data-ph="{{ $opts[0][1] ?? 'Sin elegir' }}" style="display: block;"
              data-opts='@json($multiOpts)'>
            <input type="hidden" id="fld-{{ $k }}" name="{{ $k }}" value="{{ $value }}">
            <span class="sap-f4__control">
                <span class="sap-f4__chips" data-multi-chips tabindex="0" role="group" aria-label="{{ $l }}" aria-describedby="msg-{{ $k }}"></span>
                <button type="button" class="sap-f4__btn" data-multi-open title="Elegir una o varias (F4)" aria-label="Elegir {{ $l }} (F4)" @if ($ro) disabled @endif><x-sap.icon name="lupa" class="" /></button>
            </span>
        </span>
    @elseif ($type === 'switch')
        @php $on = (bool) $value; @endphp
        <button type="button" id="fld-{{ $k }}" class="auf-sw" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" data-on="{{ $onT }}" data-off="{{ $offT }}" @if ($ro || $prop) disabled @endif aria-describedby="msg-{{ $k }}">
            <span class="auf-sw__track"><span class="auf-sw__knob"></span></span>
            <span data-sw-label>{{ $on ? $onT : $offT }}</span>
        </button>
    @endif
    <span class="auf-f__msg" id="msg-{{ $k }}" hidden></span>
</{{ $type === 'multi' ? 'div' : 'label' }}>
