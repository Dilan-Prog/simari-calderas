{{-- Un campo de la ficha del lead (porte del <label> de la sección «form» del diseño, igual que Pipelines/Clientes):
     etiqueta 12.5px/600 con « *» o «(opcional)» y «· pista»; control de 30 px; mensaje de error rojo.
     Props: k, l, type (text|select|area|switch|ro), req, full, hint, value, options (value => label), onT, offT, ro, mono, inputmode. --}}
@php
    $type = $type ?? 'text';
    $req = $req ?? false;
    $full = $full ?? false;
    $hint = $hint ?? null;
    $onT = $onT ?? 'Sí';
    $offT = $offT ?? 'No';
    $ro = ($ro ?? false) || ! $editing;
    $mono = $mono ?? false;
    $value = $value ?? '';
    $options = $options ?? [];
@endphp
<label class="lvf-f {{ $full ? 'is-full' : '' }}" data-field="{{ $k }}" @if ($type === 'switch') for="fld-{{ $k }}" @endif>
    <span class="lvf-f__l" title="{{ $hint }}"><span class="lvf-f__lt">{{ $l }}@if ($req)<span class="lvf-f__req"> *</span>@endif</span>@if (! $ro && ! $req && $type !== 'switch')<span class="lvf-f__opt"> (opcional)</span>@endif @if ($hint)<span class="fhint">· {{ $hint }}</span>@endif</span>
    @if ($type === 'switch')
        @php $on = (bool) $value; @endphp
        <button type="button" id="fld-{{ $k }}" class="lvf-sw" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" data-on="{{ $onT }}" data-off="{{ $offT }}" @if ($ro) disabled @endif>
            <span class="lvf-sw__track"><span class="lvf-sw__knob"></span></span>
            <span data-sw-label>{{ $on ? $onT : $offT }}</span>
        </button>
    @elseif ($type === 'select' && ! $ro)
        <span class="lvf-f__wrap">
            <select data-f4-select data-f4-title="Seleccionar {{ mb_strtolower($l) }}" id="fld-{{ $k }}" name="{{ $k }}" class="fld lvf-in" aria-describedby="msg-{{ $k }}">
                @foreach ($options as $ov => $ol)
                    <option value="{{ $ov }}" @selected((string) $ov === (string) $value)>{{ $ol }}</option>
                @endforeach
            </select>
        </span>
    @elseif ($type === 'area' && ! $ro)
        <span class="lvf-f__wrap">
            <textarea id="fld-{{ $k }}" name="{{ $k }}" class="fld lvf-in lvf-area" rows="4" aria-describedby="msg-{{ $k }}">{{ $value }}</textarea>
        </span>
    @elseif ($type === 'text' && ! $ro)
        <span class="lvf-f__wrap">
            <input id="fld-{{ $k }}" name="{{ $k }}" class="fld lvf-in {{ $mono ? 'is-mono' : '' }}" value="{{ $value }}" autocomplete="off" aria-describedby="msg-{{ $k }}" @isset($inputmode) inputmode="{{ $inputmode }}" @endisset>
            <svg class="lvf-f__erricon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
        </span>
    @else
        @php $shown = $type === 'select' ? ($options[$value] ?? $value) : $value; @endphp
        <input id="fld-{{ $k }}" class="fld lvf-in {{ $mono ? 'is-mono' : '' }}" readonly value="{{ $shown !== '' && $shown !== null ? $shown : '—' }}" placeholder="—">
    @endif
    <span class="lvf-f__msg" id="msg-{{ $k }}" hidden></span>
</label>
