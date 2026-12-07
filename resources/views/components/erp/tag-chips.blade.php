{{--
    Etiquetas compactas para listas (bandeja de leads, tabla de clientes): punto de color + nombre,
    máximo $max y luego «+N». key = "lead:ID" | "customer:ID": el selector de etiquetas actualiza este
    bloque sin recargar cuando cambian las etiquetas de ese contacto.
--}}
@props(['tags' => [], 'max' => 3, 'key' => null])
@php
    $list = collect($tags)->map(fn ($t) => is_array($t) ? (object) $t : $t)->values();
    $shown = $list->take($max);
    $rest = $list->count() - $shown->count();
@endphp
<x-erp.tag-picker-assets />
<span {{ $attributes->merge(['class' => 'tpc']) }} @if ($key) data-tag-chips="{{ $key }}" data-tag-max="{{ $max }}" @endif @if ($list->isEmpty()) hidden @endif>@foreach ($shown as $t)<span class="tpc-chip" data-tag-id="{{ $t->id }}" title="{{ $t->name }}"><i class="tpc-dot" style="background:{{ $t->color ?: \App\Support\ContactTags::autoColor($t->name) }}"></i>{{ $t->name }}</span>@endforeach @if ($rest > 0)<span class="tpc-more" title="{{ $list->slice($max)->pluck('name')->implode(', ') }}">+{{ $rest }}</span>@endif</span>
