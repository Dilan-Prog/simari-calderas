{{-- Campo del formulario del diseño (fieldN de VentasCRM-tasks): etiqueta 12.5 px, «*» rojo, pista gris en la misma
     línea, control de 38 px. Select → F4 («lupa») con la ayuda de Tareas v2 (admin.tasks-v2.f4).
     date → campo DD/MM/AAAA con calendario (data-sap-date, sap-datepicker.js); el value sigue en aaaa-mm-dd.
     Parámetros: fid, name, label, type (text|area|f4|date|time), value, display, req, hint, full, tab, entity,
     params, placeholder, clearLabel, maxlength, inputmode, counter. --}}
@php
    $type = $type ?? 'text';
    $full = $full ?? false;
    $req = $req ?? false;
    $hint = $hint ?? '';
    $display = $display ?? null;
    $value = $value ?? null;
@endphp
<div class="tv2f-fld {{ $full ? 'is-full' : '' }}" data-fid="{{ $fid }}" data-tab="{{ $tab }}" data-label="{{ $label }}" @if ($req) data-req="1" @endif>
    <label class="tv2f-fld__l" for="fld-{{ $fid }}{{ $type === 'f4' ? '-input' : '' }}">{{ $label }}<span class="tv2f-req" @unless ($req) hidden @endunless> *</span> <span class="tv2f-fld__hint">{{ $hint }}</span></label>
    @if ($type === 'f4')
        <x-sap.f4-field :id="'fld-' . $fid" :name="$name" :entity="$entity" :value="$value" :display="$display"
                        :url="route('admin.tasks-v2.f4', $entity)" :params="$params ?? []" :required="$req"
                        :placeholder="($placeholder ?? 'Elegir…') . ' (F4)'" :clear-label="$clearLabel ?? null"
                        :title="$f4Title ?? ('Seleccionar ' . mb_strtolower($label))" class="tv2f-f4" />
    @elseif ($type === 'area')
        <textarea id="fld-{{ $fid }}" name="{{ $name }}" class="tv2f-in tv2f-in--area" rows="{{ $rows ?? 3 }}"
                  @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif
                  @if (! empty($placeholder)) placeholder="{{ $placeholder }}" @endif>{{ $value }}</textarea>
        @if (! empty($counter))
            <span class="tv2f-count" data-count-for="fld-{{ $fid }}">{{ mb_strlen((string) $value) }} / {{ $maxlength }}</span>
        @endif
    @else
        <span class="tv2f-ctl">
            <input id="fld-{{ $fid }}" name="{{ $name }}" class="tv2f-in {{ ($mono ?? false) ? 'tv2f-mono' : '' }}"
                   type="{{ $type === 'date' ? 'date' : 'text' }}" value="{{ $value }}"
                   @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif
                   @if (! empty($placeholder)) placeholder="{{ $placeholder }}" @endif
                   @if (! empty($inputmode)) inputmode="{{ $inputmode }}" @endif autocomplete="off"
                   @if ($type === 'date') data-sap-date data-title="{{ $label }}" @endif>
            <svg class="tv2f-ctl__err" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 8v4M12 16h.01"></path></svg>
        </span>
    @endif
    <span class="tv2f-fld__msg" id="msg-{{ $fid }}" hidden></span>
</div>
