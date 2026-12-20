{{-- Campo de la ficha (fieldN del diseño): etiqueta 12.5 px con «*» rojo o «(opcional)», control de 30 px, pista gris y
     mensaje de error debajo. select → <select data-f4> (lupa F4 compartida, SAP.f4.select); date → input[data-sap-date]
     (DD/MM/AAAA con calendario; el valor enviado sigue en aaaa-mm-dd). En Ver ($ro) todo es de solo lectura.
     Parámetros: fid (= name), label, type (text|area|select|date), value, options, display, req, opt, hint, full, tab, mono,
     maxlength, inputmode, placeholder, optData (valor => [clave => valor] → data-* de cada <option>). --}}
@php
    $type = $type ?? 'text';
    $full = $full ?? false;
    $req = $req ?? false;
    $hint = $hint ?? '';
    $value = $value ?? null;
    $readonly = $ro ?? false;
    $iso = $type === 'date' ? \App\Support\SapDate::iso($value) : null;
@endphp
<div class="pyf-fld {{ $full ? 'is-full' : '' }}" data-fid="{{ $fid }}" data-tab="{{ $tab }}" data-label="{{ $label }}" @if ($req) data-req="1" @endif>
    <label class="pyf-fld__l" for="fld-{{ $fid }}" title="{{ $hint }}">{{ $label }}@if ($req)<span class="pyf-req">&nbsp;*</span>@endif @if (! empty($opt))<span class="pyf-opt">&nbsp;(opcional)</span>@endif</label>
    @if ($readonly)
        @if ($type === 'area')
            <textarea id="fld-{{ $fid }}" class="pyf-in pyf-in--area" rows="2" readonly>{{ $value }}</textarea>
        @else
            <input id="fld-{{ $fid }}" class="pyf-in {{ ($mono ?? false) ? 'pyf-mono' : '' }}" type="text" readonly
                   value="{{ $type === 'select' ? ($display ?? '') : ($type === 'date' ? \App\Support\SapDate::d($iso) : $value) }}">
        @endif
    @elseif ($type === 'select')
        <select id="fld-{{ $fid }}" name="{{ $fid }}" class="pyf-in" data-f4 data-f4-block data-f4-title="Seleccionar {{ mb_strtolower($label) }}" aria-label="{{ $label }}"
                @if (! empty($f4url)) data-f4-url="{{ $f4url }}" @endif @if (! empty($f4locked)) data-f4-locked="{{ $f4locked }}" @endif>
            @foreach ($options as $ov => $ol)
                <option value="{{ $ov }}" @selected((string) $ov === (string) $value) @foreach (($optData[$ov] ?? []) as $dk => $dv) data-{{ $dk }}="{{ $dv }}" @endforeach>{{ $ol }}</option>
            @endforeach
        </select>
    @elseif ($type === 'area')
        <textarea id="fld-{{ $fid }}" name="{{ $fid }}" class="pyf-in pyf-in--area" rows="2" @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif>{{ $value }}</textarea>
    @else
        <span class="pyf-ctl">
            <input id="fld-{{ $fid }}" name="{{ $fid }}" class="pyf-in {{ ($mono ?? false) ? 'pyf-mono' : '' }}"
                   type="{{ $type === 'date' ? 'date' : 'text' }}" value="{{ $type === 'date' ? $iso : $value }}"
                   @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif
                   @if (! empty($placeholder)) placeholder="{{ $placeholder }}" @endif
                   @if (! empty($inputmode)) inputmode="{{ $inputmode }}" @endif autocomplete="off"
                   @if ($type === 'date') data-sap-date data-title="{{ $label }}" @endif>
        </span>
    @endif
    @if ($hint !== '')<span class="pyf-fld__hint">{{ $hint }}</span>@endif
    <span class="pyf-fld__msg" id="msg-{{ $fid }}" role="alert" hidden></span>
</div>
