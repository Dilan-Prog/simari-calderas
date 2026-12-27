{{-- Menús v2 · paneles de la ficha (Ecommerce-menu.dc.html). Variables de MenusV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos del menú">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos del menú</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'name', 'label' => 'Nombre', 'req' => true, 'mono' => true, 'tab' => 'general', 'maxlength' => 100, 'value' => $m->name, 'ro' => $ro, 'hint' => $ro ? '' : 'Pie: el título de la columna. Encabezado: sin espacios, ej. header-main'])
            @include($F, ['fid' => 'location', 'label' => 'Ubicación', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $m->location, 'ro' => $ro, 'options' => \App\Http\Controllers\Backend\MenusV2\MenuCatalog::LOCATIONS])
            @include($F, ['fid' => 'sort_order', 'label' => 'Orden', 'tab' => 'general', 'inputmode' => 'numeric', 'maxlength' => 6, 'value' => $m->sort_order, 'ro' => $ro, 'hint' => $ro ? '' : 'Posición de la columna en el pie de página'])
        </div>
        <p class="pyf-note">En el pie de página, el nombre es el título de la columna que ve el cliente: si lo cambias, cambia en todo el sitio. En el encabezado el nombre no se muestra.</p>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $m->is_active, 'ro' => $ro, 'onT' => 'Activo', 'offT' => 'Inactivo'])
        </div>
        <p class="pyf-note">En «Enlace principal» el sitio usa un solo menú: si hay varios activos, el primero que se creó. En el pie, cada menú activo es una columna. El mega-menú Servicios se arma solo con las Páginas de servicio, así que un menú en esa ubicación no se muestra.</p>
    </section>
</div>

{{-- ===== Elementos ===== --}}
<div class="pyf-secs" data-sap-tab-panel="elementos" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Árbol de elementos">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Árbol de elementos</span>
            @if ($create)
                @if ($from)<span class="pyf-sec__meta">Se copian de «{{ $from->name }}» al guardar</span>@endif
            @else
                <span class="pyf-sec__meta">{{ $canEdit && $tree->count() > 1 ? 'Arrastra o usa las flechas para reordenar' : 'En el orden del sitio' }}</span>
                <span class="mnx-acts">
                    <a class="lgx-btn" href="{{ $itemsUrl }}">Abrir la hoja de elementos</a>
                    @if ($canCreate)<a class="lgx-btn lgx-btn--pri" href="{{ route('admin.menus-v2.items.create', $m->id) }}">+ Nuevo elemento</a>@endif
                </span>
            @endif
        </div>
        @if ($tree->isEmpty())
            <p class="pyf-empty">{{ $create ? 'Guarda el menú para agregarle elementos.' : 'Este menú todavía no tiene elementos.' }}</p>
        @else
            @include('admin.menus-v2._tree', ['menu' => $create ? $from : $m, 'nodes' => $tree->filter(fn ($n) => ! $n->parent), 'parentId' => null, 'move' => $canEdit && ! $create, 'links' => ! $create])
        @endif
        @unless ($create)
            <p class="pyf-note">El orden se guarda al soltar. Se reordena dentro del mismo nivel; para pasar un elemento bajo otro usa «Elemento padre» en su ficha o «Anidar bajo otro elemento» en la hoja.@if ($m->location !== 'footer') El encabezado solo muestra los elementos raíz.@endif</p>
        @endunless
    </section>
</div>

@unless ($create)
    {{-- ===== Historial ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Historial de cambios">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de cambios</span><span class="pyf-sec__meta">Desde Auditoría · menú y elementos</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin cambios registrados en Auditoría.'])
        </section>
    </div>
@endunless

@if ($from)<input type="hidden" name="copy_from" value="{{ $from->id }}">@endif

@include('admin.menus-v2._assets')
