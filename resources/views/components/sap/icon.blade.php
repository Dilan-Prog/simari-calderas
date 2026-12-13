@props(['name' => null])
@php
    // Íconos lineales 16 px de la capa SAP (trazo = currentColor).
    $paths = [
        'back' => '<path d="M10 3L5 8l5 5"/>',
        'create' => '<path d="M8 3v10M3 8h10"/>',
        'view' => '<path d="M1.5 8s2.5-4.5 6.5-4.5S14.5 8 14.5 8 12 12.5 8 12.5 1.5 8 1.5 8z"/><circle cx="8" cy="8" r="2"/>',
        'edit' => '<path d="M10.5 2.5l3 3L6 13H3v-3z"/>',
        'copy' => '<rect x="5" y="5" width="8.5" height="8.5" rx="1"/><path d="M3 10.5V3a.5.5 0 0 1 .5-.5H10"/>',
        'save' => '<path d="M3 2.5h8l2.5 2.5v8.5h-10.5z"/><path d="M5 2.5v3h5v-3M5 13.5v-4h6v4"/>',
        'discard' => '<path d="M3 3l10 10M13 3L3 13"/>',
        'undo' => '<path d="M5 6H10a3 3 0 0 1 0 6H6"/><path d="M7 3.5L4.5 6 7 8.5"/>',
        'redo' => '<path d="M11 6H6a3 3 0 0 0 0 6h4"/><path d="M9 3.5L11.5 6 9 8.5"/>',
        'delete' => '<path d="M2.5 4h11M6 4V2.5h4V4M4 4l.7 9.5h6.6L12 4"/>',
        'search' => '<circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5L14 14"/>',
        'refresh' => '<path d="M13 3v3.5H9.5"/><path d="M12.6 6.5A5 5 0 1 0 13 9"/>',
        'export' => '<path d="M8 2v8M5 5l3-3 3 3"/><path d="M3 10v3.5h10V10"/>',
        'import' => '<path d="M8 10V2M5 7l3 3 3-3"/><path d="M3 10v3.5h10V10"/>',
        'print' => '<path d="M4 6V2.5h8V6"/><rect x="2" y="6" width="12" height="5" rx="1"/><path d="M4 9.5h8v4H4z"/>',
        'preview' => '<rect x="2" y="2.5" width="12" height="11" rx="1"/><path d="M2 5.5h12"/>',
        'flow' => '<circle cx="3.5" cy="8" r="1.5"/><circle cx="12.5" cy="4" r="1.5"/><circle cx="12.5" cy="12" r="1.5"/><path d="M5 8h3l3-4M8 8l3 4"/>',
        'history' => '<circle cx="8" cy="8" r="5.5"/><path d="M8 5v3l2 1.5"/>',
        'bulk-edit' => '<rect x="2" y="2.5" width="12" height="11" rx="1"/><path d="M2 6h12M2 9.5h12M6 2.5v11"/>',
        'trash' => '<path d="M2.5 4h11M6 4V2.5h4V4M4 4l.7 9.5h6.6L12 4M6.5 7v4M9.5 7v4"/>',
        'more' => '<circle cx="3.5" cy="8" r="1"/><circle cx="8" cy="8" r="1"/><circle cx="12.5" cy="8" r="1"/>',
        'star' => '<path d="M8 2l1.8 3.8 4.2.5-3.1 2.9.8 4.1L8 11.3 4.3 13.3l.8-4.1L2 6.3l4.2-.5z"/>',
        'settings' => '<circle cx="8" cy="8" r="2"/><path d="M8 1.5v2M8 12.5v2M1.5 8h2M12.5 8h2M3.4 3.4l1.4 1.4M11.2 11.2l1.4 1.4M3.4 12.6l1.4-1.4M11.2 4.8l1.4-1.4"/>',
        'lupa' => '<circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5L14 14"/>',
        'filter' => '<path d="M2 3h12l-4.5 5.5V13l-3-1.5V8.5z"/>',
        'columns' => '<rect x="2" y="2.5" width="12" height="11" rx="1"/><path d="M6 2.5v11M10 2.5v11"/>',
        'sum' => '<path d="M12 3H4l4.5 5L4 13h8"/>',
    ];
    $p = $paths[$name] ?? null;
@endphp
@if ($p)
<svg {{ $attributes->merge(['class' => 'sap-btn__icon', 'viewBox' => '0 0 16 16', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => '1.4', 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round', 'aria-hidden' => 'true']) }}>{!! $p !!}</svg>
@endif
