{{-- Campo del formulario del diseño (fieldN de VentasCRM-deals): etiqueta 12.5 px, «*» rojo, pista gris en la misma
     línea, control de 38 px. En Ver los campos son de solo lectura (fondo #f8f9fa). Select → F4 («lupa»).
     Fecha (type date): en Crear/Editar es el campo de fecha SAP (data-sap-date → sap-datepicker.js, se ve DD/MM/AAAA y
     envía aaaa-mm-dd); en Ver, texto DD/MM/AAAA (SapDate::d).
     Parámetros: fid, name, label, type (text|area|f4|switch|date), value, display, req, hint, full, tab, entity,
     params, placeholder, clearLabel, allowCreate, onT, offT, inputmode. --}}
@php
    $type = $type ?? 'text';
    $ro = $isView;
    $full = $full ?? false;
    $req = $req ?? false;
    $hint = $hint ?? '';
    $display = $display ?? null;
    $value = $value ?? null;
@endphp
<div class="dv2f-fld {{ $full ? 'is-full' : '' }} {{ $ro ? 'is-ro' : '' }}" data-fid="{{ $fid }}" data-tab="{{ $tab }}" data-label="{{ $label }}" @if ($req) data-req="1" @endif>
    <label class="dv2f-fld__l" for="fld-{{ $fid }}{{ $type === 'f4' && ! $ro ? '-input' : '' }}">{{ $label }}<span class="dv2f-req" @unless ($req) hidden @endunless> *</span> <span class="dv2f-fld__hint">{{ $hint }}</span></label>
    @if ($type === 'f4')
        @if ($ro)
            <input id="fld-{{ $fid }}" class="dv2f-in" readonly value="{{ $display ?: '—' }}">
        @else
            <x-sap.f4-field :id="'fld-' . $fid" :name="$name" :entity="$entity" :value="$value" :display="$display"
                            :url="route('admin.deals-v2.f4', $entity)" :params="$params ?? []" :required="$req"
                            :placeholder="($placeholder ?? 'Elegir…') . ' (F4)'" :clear-label="$clearLabel ?? null"
                            :allow-create="$allowCreate ?? false" :title="'Seleccionar ' . mb_strtolower($label)" class="dv2f-f4" />
        @endif
    @elseif ($type === 'area')
        <textarea id="fld-{{ $fid }}" name="{{ $name }}" class="dv2f-in dv2f-in--area" rows="3" @if ($ro) readonly @endif>{{ $value }}</textarea>
    @elseif ($type === 'switch')
        @php $on = (bool) $value; @endphp
        <button type="button" id="fld-{{ $fid }}" class="dv2f-switch" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" data-on="{{ $onT ?? 'Sí' }}" data-off="{{ $offT ?? 'No' }}" @if ($ro) disabled @endif>
            <span class="dv2f-switch__track"><span class="dv2f-switch__knob"></span></span><span data-t>{{ $on ? ($onT ?? 'Sí') : ($offT ?? 'No') }}</span>
        </button>
        <input type="hidden" name="{{ $name }}" value="{{ $on ? '1' : '0' }}">
    @else
        <span class="dv2f-ctl">
            <input id="fld-{{ $fid }}" name="{{ $name }}" class="dv2f-in {{ ($mono ?? false) ? 'dv2f-mono' : '' }}" type="{{ $type === 'date' && ! $ro ? 'date' : 'text' }}"
                   value="{{ $type === 'date' && $ro ? \App\Support\SapDate::d($value) : $value }}" @if ($ro) readonly @endif
                   @if ($type === 'date' && ! $ro) data-sap-date data-title="{{ $label }}" @endif
                   @if (! empty($inputmode)) inputmode="{{ $inputmode }}" @endif autocomplete="off">
            <svg class="dv2f-ctl__err" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
        </span>
    @endif
    <span class="dv2f-fld__msg" id="msg-{{ $fid }}" hidden></span>
</div>
