{{-- Destino de un enlace. $name (nombre del campo), $fid, $label, $tab, $value = ClassicSections::link(), $ro, $full, $hint.
     Los campos ocultos ya traen lo guardado; el selector de enlaces (LinkPicker) solo los cambia si se elige otro destino. --}}
@php $has = ! empty($value['type']); @endphp
<div class="pyf-fld {{ ($full ?? false) ? 'is-full' : '' }}" data-fid="{{ $fid ?? $name }}" data-tab="{{ $tab }}" data-label="{{ $label }}">
    <span class="pyf-fld__l">{{ $label }}</span>
    @if ($ro)
        <input class="pyf-in" type="text" readonly aria-label="{{ $label }}" value="{{ $has ? \App\Http\Controllers\Backend\HomeSectionsV2\Sections::destination($value) . (($value['new_tab'] ?? '0') === '1' ? ' · en pestaña nueva' : '') : 'Sin enlace' }}">
    @else
        <div class="hsx-link" data-hs-link>
            @foreach (['type', 'id', 'url', 'new_tab'] as $k)<input type="hidden" name="{{ $name }}[{{ $k }}]" value="{{ $value[$k] ?? '' }}" data-k="{{ $k }}">@endforeach
            <div data-hs-link-ui></div>
        </div>
    @endif
    @if (! empty($hint))<span class="pyf-fld__hint">{{ $hint }}</span>@endif
    <span class="pyf-fld__msg" role="alert" hidden></span>
</div>
