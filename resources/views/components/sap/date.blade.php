@props([
    'name',
    'value' => null,      // aaaa-mm-dd, Carbon o DD/MM/AAAA
    'title' => 'Fecha',   // etiqueta del calendario y de los mensajes
    'id' => null,
    'required' => false,
    'min' => null,        // aaaa-mm-dd o 'today'
    'max' => null,
    'disabled' => false,
    'readonly' => false,  // true: solo con el calendario (no se escribe)
    'errTarget' => null,  // selector donde pintar el error (por omisión, debajo del campo)
])
{{-- Campo de fecha SAP (sap-datepicker.js): se ve DD/MM/AAAA, se envía aaaa-mm-dd en «name». --}}
@php
    $dpIso = \App\Support\SapDate::iso($value);
    $dpId = $id ?: 'dp-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $name);
@endphp
<span {{ $attributes->class(['sap-dp', 'sap-dp--disabled' => $disabled]) }} data-sap-dp data-name="{{ $name }}" data-title="{{ $title }}"
      @if ($required) data-required="1" @endif @if ($min) data-min="{{ $min }}" @endif @if ($max) data-max="{{ $max }}" @endif
      @if ($errTarget) data-err-target="{{ $errTarget }}" @endif aria-haspopup="dialog" aria-expanded="false">
    <input type="text" class="sap-dp__display" id="{{ $dpId }}" data-dp-display value="{{ \App\Support\SapDate::d($dpIso) }}"
           placeholder="DD/MM/AAAA" maxlength="10" inputmode="numeric" autocomplete="off" aria-label="{{ $title }}"
           @if ($required) aria-required="true" @endif @if ($readonly) readonly @endif @if ($disabled) disabled @endif
           title="{{ $title }} · DD/MM/AAAA · F4 o Alt+↓ abre el calendario">
    <button type="button" class="sap-dp__btn" data-dp-open tabindex="-1" @if ($disabled) disabled @endif
            aria-label="Abrir calendario · {{ $title }} (F4)" title="Abrir calendario (F4 o Alt+↓)">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z"/></svg>
    </button>
    <input type="hidden" name="{{ $name }}" data-dp-value value="{{ $dpIso }}">
</span>
