{{-- Logística v2 · campo de la ficha (fieldN del diseño, estilos pyf-* de payables-ficha.css): etiqueta con «*» rojo,
     control de 30 px, pista gris y mensaje de error debajo. select → <select data-f4> (lupa F4 compartida);
     date → input[data-sap-date] (DD/MM/AAAA con calendario, se envía aaaa-mm-dd); switch → casilla Activa / Inactiva.
     En Ver ($ro) o con lock todo es de solo lectura. Parámetros: fid (= name), label, type (text|area|select|date|switch),
     value, options [valor => texto], display, req, hint, full, tab, mono, maxlength, inputmode, placeholder, lock, onT, offT. --}}
@php
    $type = $type ?? 'text';
    $full = $full ?? false;
    $req = $req ?? false;
    $hint = $hint ?? '';
    $value = $value ?? null;
    $readonly = ($ro ?? false) || ! empty($lock);
    $iso = $type === 'date' ? \App\Support\SapDate::iso($value) : null;
    $shown = $type === 'select' ? ($display ?? (($options ?? [])[(string) $value] ?? '')) : ($type === 'date' ? \App\Support\SapDate::d($iso) : $value);
@endphp
<div class="pyf-fld {{ $full ? 'is-full' : '' }}" data-fid="{{ $fid }}" data-tab="{{ $tab }}" data-label="{{ $label }}" @if ($req) data-req="1" @endif>
    <label class="pyf-fld__l" for="fld-{{ $fid }}" title="{{ $hint }}">{{ $label }}@if ($req && ! $readonly)<span class="pyf-req">&nbsp;*</span>@endif</label>
    @if ($type === 'switch')
        <label class="lgx-switch">
            <input type="hidden" name="{{ $fid }}" value="0" @if ($readonly) disabled @endif>
            <input type="checkbox" id="fld-{{ $fid }}" name="{{ $fid }}" value="1" @checked($value) @if ($readonly) disabled @endif>
            <span class="lgx-switch__t" data-on="{{ $onT ?? 'Sí' }}" data-off="{{ $offT ?? 'No' }}">{{ $value ? ($onT ?? 'Sí') : ($offT ?? 'No') }}</span>
        </label>
    @elseif ($readonly)
        @if ($type === 'area')
            <textarea id="fld-{{ $fid }}" class="pyf-in pyf-in--area" rows="2" readonly>{{ $value }}</textarea>
        @else
            <input id="fld-{{ $fid }}" class="pyf-in {{ ($mono ?? false) ? 'pyf-mono' : '' }}" type="text" readonly value="{{ $shown }}">
        @endif
    @elseif ($type === 'select')
        <select id="fld-{{ $fid }}" name="{{ $fid }}" class="pyf-in" data-f4 data-f4-block data-f4-title="Seleccionar {{ mb_strtolower($label) }}" aria-label="{{ $label }}">
            @foreach ($options as $ov => $ol)
                <option value="{{ $ov }}" @selected((string) $ov === (string) $value)>{{ $ol }}</option>
            @endforeach
        </select>
    @elseif ($type === 'area')
        <textarea id="fld-{{ $fid }}" name="{{ $fid }}" class="pyf-in pyf-in--area" rows="{{ $rows ?? 2 }}" @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif>{{ $value }}</textarea>
    @else
        <span class="pyf-ctl {{ ! empty($gallery) ? 'lgx-gal' : '' }}">
            <input id="fld-{{ $fid }}" name="{{ $fid }}" class="pyf-in {{ ($mono ?? false) ? 'pyf-mono' : '' }}"
                   type="{{ $type === 'date' ? 'date' : 'text' }}" value="{{ $type === 'date' ? $iso : $value }}"
                   @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif
                   @if (! empty($placeholder)) placeholder="{{ $placeholder }}" @endif
                   @if (! empty($inputmode)) inputmode="{{ $inputmode }}" @endif autocomplete="off"
                   @if ($type === 'date') data-sap-date data-title="{{ $label }}" @endif>
            @if (! empty($gallery))<button type="button" class="lgx-btn" onclick="openImagePicker('fld-{{ $fid }}')">Galería</button>@endif
        </span>
    @endif
    @if ($hint !== '')<span class="pyf-fld__hint">{{ $hint }}</span>@endif
    <span class="pyf-fld__msg" id="msg-{{ $fid }}" role="alert" hidden></span>
</div>
