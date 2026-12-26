{{-- Un campo de la ficha de Métodos de Pago. Props: k (nombre que se manda, con puntos), l, type (text|select|area|switch),
     value, options, req, full, mono, num, hint, onT, offT. --}}
@php
    $type = $type ?? 'text';
    $req = $req ?? false;
    $hint = $hint ?? null;
    $value = $value ?? '';
    $id = str_replace('.', '-', $k);
@endphp
<label class="pvf-f {{ ($full ?? false) ? 'is-full' : '' }}" data-field="{{ $k }}" for="fld-{{ $id }}">
    <span class="pvf-f__l" title="{{ $hint }}"><span class="pvf-f__lt">{{ $l }}@if ($req)<span class="pvf-f__req"> *</span>@endif</span>@if ($editing && ! $req && $type !== 'switch')<span class="pvf-f__opt">(opcional)</span>@endif @if ($hint)<span class="fhint">· {{ $hint }}</span>@endif</span>
    @if ($type === 'switch')
        <input type="checkbox" name="{{ $k }}" hidden @checked($value)>
        <button type="button" id="fld-{{ $id }}" class="pvf-sw" role="switch" aria-checked="{{ $value ? 'true' : 'false' }}" aria-label="{{ $l }}" data-on="{{ $onT ?? 'Sí' }}" data-off="{{ $offT ?? 'No' }}" @disabled(! $editing)>
            <span class="pvf-sw__track"><span class="pvf-sw__knob"></span></span><span data-sw-label>{{ $value ? ($onT ?? 'Sí') : ($offT ?? 'No') }}</span>
        </button>
    @elseif ($type === 'select' && $editing)
        <select id="fld-{{ $id }}" name="{{ $k }}" class="fld pvf-in" data-f4 data-f4-block data-f4-title="Seleccionar {{ mb_strtolower($l) }}" aria-label="{{ $l }}" aria-describedby="msg-{{ $id }}">
            @foreach ($options as $ov => $ol)<option value="{{ $ov }}" @selected((string) $value === (string) $ov)>{{ $ol }}</option>@endforeach
        </select>
    @elseif ($type === 'select')
        <input id="fld-{{ $id }}" class="fld pvf-in" readonly value="{{ $value !== '' ? ($options[$value] ?? $value) : '—' }}">
    @elseif ($type === 'area')
        <textarea id="fld-{{ $id }}" name="{{ $k }}" class="fld pvf-in iv2-area" rows="3" @readonly(! $editing) @if (! $editing) placeholder="—" @endif aria-describedby="msg-{{ $id }}">{{ $value }}</textarea>
    @else
        <input id="fld-{{ $id }}" name="{{ $k }}" class="fld pvf-in {{ ($mono ?? false) ? 'is-mono' : '' }}" value="{{ $value }}" @readonly(! $editing) @if ($num ?? false) inputmode="decimal" @endif autocomplete="off" spellcheck="false" @if (! $editing) placeholder="—" @endif aria-describedby="msg-{{ $id }}">
    @endif
    <span class="pvf-f__msg" id="msg-{{ $id }}" hidden></span>
</label>
