{{-- Campo de fecha con el selector propio (sap-datepicker.js). Parámetros: name, id, title, value (ISO),
     minToday, disabled, required, bind (mismo dato en dos campos, p. ej. Vigencia en la línea y en Condiciones). --}}
@php
    $dpVal = (isset($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) ? (string) $value : '';
    $dpMon = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $dpTxt = $dpVal ? (substr($dpVal, 8, 2) . ' ' . $dpMon[(int) substr($dpVal, 5, 2) - 1] . ' ' . substr($dpVal, 0, 4)) : '';
    $dpDis = ! empty($disabled);
@endphp
<span class="sap-dp {{ $dpDis ? 'sap-dp--disabled' : '' }}" data-sap-dp data-name="{{ $name }}" data-title="{{ $title }}"
      @if (! empty($bind)) data-bind="{{ $bind }}" @endif
      @if (! empty($minToday)) data-min-today="1" @endif @if (! empty($required)) data-required="1" @endif
      aria-haspopup="dialog" aria-expanded="false">
    <input type="text" class="sap-dp__display qd-in" id="{{ $id }}" data-dp-display readonly value="{{ $dpTxt }}" placeholder="dd mmm aaaa"
           autocomplete="off" aria-label="{{ $title }}" @if ($dpDis) disabled @endif
           title="{{ $dpTxt ? $dpTxt . ' · ' : '' }}Clic, F4 o Alt+↓ abre el calendario">
    <button type="button" class="sap-dp__btn" data-dp-open tabindex="-1" @if ($dpDis) disabled @endif
            aria-label="Abrir calendario · {{ $title }} (F4)" title="Abrir calendario · {{ $title }} (F4)">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z"/></svg>
    </button>
    {{-- Solo un campo por dato lleva name (el gemelo de «bind» se sincroniza por JS). --}}
    <input type="hidden" @if (empty($noName)) name="{{ $name }}" @endif data-dp-value value="{{ $dpVal }}">
</span>
