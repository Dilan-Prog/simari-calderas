{{-- Un campo de la ficha de Integraciones. Props: k (nombre que se manda, con puntos), l, type (text|secret|select|area),
     value, options, saved (pista de la clave guardada), req, full, mono, hint.
     Una clave secreta guardada nunca llega al navegador: solo su pista. --}}
@php
    $type = $type ?? 'text';
    $req = $req ?? false;
    $hint = $hint ?? null;
    $value = $value ?? '';
    $saved = $saved ?? null;
    $id = str_replace('.', '-', $k);
@endphp
<label class="pvf-f {{ ($full ?? false) ? 'is-full' : '' }}" data-field="{{ $k }}" for="fld-{{ $id }}">
    <span class="pvf-f__l" title="{{ $hint }}"><span class="pvf-f__lt">{{ $l }}@if ($req)<span class="pvf-f__req"> *</span>@endif</span>@if ($editing && ! $req && $type !== 'secret' && ! ($mono ?? false))<span class="pvf-f__opt">(opcional)</span>@endif @if ($hint)<span class="fhint">· {{ $hint }}</span>@endif</span>
    @if ($type === 'select' && $editing)
        <select id="fld-{{ $id }}" name="{{ $k }}" class="fld pvf-in" data-f4 data-f4-block data-f4-title="Seleccionar {{ mb_strtolower($l) }}" aria-label="{{ $l }}" aria-describedby="msg-{{ $id }}">
            @foreach ($options as $ov => $ol)<option value="{{ $ov }}" @selected((string) $value === (string) $ov)>{{ $ol }}</option>@endforeach
        </select>
    @elseif ($type === 'select')
        <input id="fld-{{ $id }}" class="fld pvf-in" readonly value="{{ $options[$value] ?? '—' }}">
    @elseif ($type === 'area')
        <textarea id="fld-{{ $id }}" name="{{ $k }}" class="fld pvf-in iv2-area" rows="3" @readonly(! $editing) aria-describedby="msg-{{ $id }}">{{ $value }}</textarea>
    @elseif ($type === 'secret')
        <input id="fld-{{ $id }}" name="{{ $k }}" type="{{ $editing ? 'password' : 'text' }}" class="fld pvf-in is-mono" value="" @readonly(! $editing) autocomplete="new-password" spellcheck="false" data-secret
               placeholder="{{ $saved ? $saved . ($editing ? ' · escribe una nueva para reemplazarla' : '') : 'Sin guardar' }}" aria-describedby="msg-{{ $id }}">
    @else
        <input id="fld-{{ $id }}" name="{{ $k }}" class="fld pvf-in {{ ($mono ?? false) ? 'is-mono' : '' }}" value="{{ $value }}" @readonly(! $editing) autocomplete="off" spellcheck="false" @if (! $editing) placeholder="—" @endif aria-describedby="msg-{{ $id }}">
    @endif
    <span class="pvf-f__msg" id="msg-{{ $id }}" hidden></span>
</label>
