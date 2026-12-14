{{-- Un campo de Embudo · Crear (porte del <label> de la sección «form» del diseño): etiqueta 12.5px/600 con « *» o
     «(opcional)» y «· pista»; control; mensaje de error rojo. Los select son <select data-f4-select> nativos: la capa
     compartida (x-sap.page f4Selects) los vuelve campo F4 sin cambiar su name ni su valor.
     Props: k, l, type (text|select|area|datetime), req, full, hint, value, options (value => label), mono, inputmode, placeholder. --}}
@php
    $type = $type ?? 'text';
    $req = $req ?? false;
    $full = $full ?? false;
    $hint = $hint ?? null;
    $mono = $mono ?? false;
    $value = (string) ($value ?? '');
    $options = $options ?? [];
@endphp
<label class="fvc-f {{ $full ? 'is-full' : '' }}" data-field="{{ $k }}" @isset($hidden) @if ($hidden) hidden @endif @endisset>
    <span class="fvc-f__l" title="{{ $hint }}"><span class="fvc-f__lt">{{ $l }}@if ($req)<span class="fvc-f__req"> *</span>@endif</span>@if (! $req)<span class="fvc-f__opt">(opcional)</span>@endif @if ($hint)<span class="fhint">· {{ $hint }}</span>@endif</span>
    @if ($type === 'select')
        <span class="fvc-f__wrap">
            <select id="fld-{{ $k }}" name="{{ $k }}" class="fld fvc-in" data-f4-select data-f4-title="Seleccionar {{ mb_strtolower($l) }}" aria-describedby="msg-{{ $k }}" @if ($req) aria-required="true" @endif>
                @foreach ($options as $ov => $ol)
                    <option value="{{ $ov }}" @selected((string) $ov === $value)>{{ $ol }}</option>
                @endforeach
            </select>
        </span>
    @elseif ($type === 'area')
        <span class="fvc-f__wrap">
            <textarea id="fld-{{ $k }}" name="{{ $k }}" class="fld fvc-in fvc-area" rows="3" aria-describedby="msg-{{ $k }}" @isset($placeholder) placeholder="{{ $placeholder }}" @endisset>{{ $value }}</textarea>
        </span>
    @else
        <span class="fvc-f__wrap">
            <input id="fld-{{ $k }}" name="{{ $k }}" type="{{ $type === 'datetime' ? 'datetime-local' : 'text' }}" class="fld fvc-in {{ $mono ? 'is-mono' : '' }}" value="{{ $value }}" autocomplete="off" aria-describedby="msg-{{ $k }}" @isset($inputmode) inputmode="{{ $inputmode }}" @endisset @isset($placeholder) placeholder="{{ $placeholder }}" @endisset>
            <svg class="fvc-f__erricon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
        </span>
    @endif
    <span class="fvc-f__msg" id="msg-{{ $k }}" hidden></span>
</label>
