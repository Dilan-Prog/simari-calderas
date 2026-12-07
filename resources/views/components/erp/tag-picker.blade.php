{{--
    Selector de etiquetas reutilizable (ficha del lead, ficha y modal de edición del cliente).
    - tags:      etiquetas actuales (colección de App\Models\Tag o arrays id/name/color).
    - url:       base del recurso: GET (listar) / POST (agregar: tag_id o name) / DELETE url/{tag}.
    - template:  en vez de url, plantilla con __ID__ que se completa al hacer clic en un elemento de
                 `bind` (su data-id); p. ej. el modal de edición de clientes.
    - editable:  false = solo lectura (sin campo, sin ×, sin cambio de color).
    - key:       "lead:ID" | "customer:ID": refresca los <x-erp.tag-chips> de ese contacto en la página.
    Guarda al momento por fetch y avisa con toast. El JS (delegado) vive en tag-picker-assets.
--}}
@props(['tags' => [], 'url' => null, 'template' => null, 'bind' => null, 'editable' => true, 'key' => null])
@php
    $list = collect($tags)->map(fn ($t) => is_array($t) ? (object) $t : $t)
        ->map(fn ($t) => ['id' => (int) $t->id, 'name' => (string) $t->name, 'color' => $t->color ?: \App\Support\ContactTags::autoColor((string) $t->name)])
        ->values();
@endphp
<x-erp.tag-picker-assets />
<div {{ $attributes->merge(['class' => 'tp' . ($editable ? '' : ' is-readonly')]) }} data-tp
    @if ($url) data-tp-url="{{ $url }}" @endif
    @if ($template) data-tp-template="{{ $template }}" data-tp-bind="{{ $bind }}" @endif
    @if ($key) data-tp-key="{{ $key }}" @endif
    data-tp-search="{{ route('admin.contact-tags.search') }}"
    data-tp-color="{{ route('admin.contact-tags.color', ['tag' => 0]) }}"
    data-tp-editable="{{ $editable ? '1' : '0' }}"
    data-tp-tags="{{ $list->toJson() }}">
    <div class="tp-chips" data-tp-chips aria-live="polite">
        @foreach ($list as $t)
            <span class="tp-chip" data-tag-id="{{ $t['id'] }}" style="--tc: {{ $t['color'] }}">
                @if ($editable)
                    <button type="button" class="tp-dot" data-tp-dot data-tag-id="{{ $t['id'] }}" title="Cambiar color" aria-label="Cambiar color de {{ $t['name'] }}"></button>
                @else
                    <i class="tp-dot" aria-hidden="true"></i>
                @endif
                <span class="tp-name">{{ $t['name'] }}</span>
                @if ($editable)
                    <button type="button" class="tp-x" data-tp-x="{{ $t['id'] }}" aria-label="Quitar etiqueta {{ $t['name'] }}">&times;</button>
                @endif
            </span>
        @endforeach
        <span class="tp-empty" @if ($list->isNotEmpty()) hidden @endif>Sin etiquetas</span>
    </div>
    @if ($editable)
        <div class="tp-add">
            <input type="text" class="tp-input" data-tp-input maxlength="{{ \App\Support\ContactTags::MAX_LENGTH }}"
                placeholder="Agregar etiqueta…" autocomplete="off" autocapitalize="sentences" enterkeyhint="done"
                role="combobox" aria-autocomplete="list" aria-expanded="false" aria-label="Agregar etiqueta">
            <div class="tp-menu" data-tp-menu role="listbox" hidden></div>
        </div>
    @endif
</div>
