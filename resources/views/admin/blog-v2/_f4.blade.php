{{-- Campo con lupa F4 dentro de la ficha (mismo marco que logistics-v2/partials/_field). Parámetros: fid, label, entity, tab, value, display, req, full, multi, hint, placeholder. --}}
@php
    $multi = $multi ?? false;
    $req = $req ?? false;
    $hint = $hint ?? '';
@endphp
<div class="pyf-fld {{ ($full ?? false) ? 'is-full' : '' }}" data-fid="{{ $fid }}" data-tab="{{ $tab }}" data-label="{{ $label }}" @if ($req) data-req="1" @endif>
    <label class="pyf-fld__l" for="fld-{{ $fid }}-input">{{ $label }}@if ($req)<span class="pyf-req">&nbsp;*</span>@endif</label>
    <x-sap.f4-field class="blx-f4" :name="$fid" :id="'fld-' . $fid" :entity="$entity" :url="route('admin.blog-v2.f4', $entity)" :multi="$multi" :value="$value ?? null" :display="$display ?? null"
        :required="$req" :placeholder="$placeholder ?? 'Elegir… (F4)'" :title="'Seleccionar ' . mb_strtolower($label)" :max-chips="20" />
    @if ($hint !== '')<span class="pyf-fld__hint">{{ $hint }}</span>@endif
    <span class="pyf-fld__msg" id="msg-{{ $fid }}" role="alert" hidden></span>
</div>
