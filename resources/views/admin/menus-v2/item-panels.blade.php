{{-- Menús v2 · paneles de la ficha de un elemento (Ecommerce-menu--items.dc.html). Variables de MenusV2\ItemFichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $C = \App\Http\Controllers\Backend\MenusV2\MenuCatalog::class;
    $static = $type === 'static_page';
    // Un elemento de antes sin URL sale como «#», que es lo que pinta el sitio: así se puede guardar.
    $custom = $type === 'custom_url' ? ($i->url ?: ($create ? '' : '#')) : '';
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos del elemento">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos del elemento</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'title', 'label' => 'Título', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 120, 'value' => $i->title, 'ro' => $ro])
            @include($F, ['fid' => 'link_type', 'label' => 'Tipo de destino', 'type' => 'select', 'req' => true, 'full' => true, 'tab' => 'general', 'value' => $type, 'ro' => $ro, 'options' => array_map(fn ($t) => $t[0], $C::TYPES)])
            {{-- Solo se ve el campo del tipo elegido (ficha.js). --}}
            @if (! $ro || $entity)
                <div data-link-box="entity" style="display: {{ $entity ? 'contents' : 'none' }}">
                    @include($F, ['fid' => 'linked_entity_id', 'label' => $entity ? $C::TYPES[$type][0] : 'Registro', 'type' => 'select', 'req' => true, 'full' => true, 'tab' => 'general', 'ro' => $ro,
                        'value' => $entity ? $i->linked_entity_id : '', 'display' => $own['name'] ?? '(ya no existe)',
                        'options' => ['' => 'Elegir…'] + ($entity && $own['name'] !== null ? [$i->linked_entity_id => $own['name']] : [])])
                    @include($F, ['fid' => 'resolved_url', 'label' => 'URL', 'full' => true, 'mono' => true, 'tab' => 'general', 'lock' => true, 'value' => $entity ? $own['url'] : '', 'ro' => $ro, 'hint' => 'Se arma sola con el destino: si cambia su dirección, el menú la sigue'])
                </div>
            @endif
            @if (! $ro || $static)
                <div data-link-box="static_page" style="display: {{ $static ? 'contents' : 'none' }}">
                    @include($F, ['fid' => 'static_page_route', 'label' => 'Página', 'type' => 'select', 'req' => true, 'full' => true, 'tab' => 'general', 'ro' => $ro,
                        'value' => $static ? $i->url : '', 'display' => $own['name'], 'options' => ['' => 'Elegir página…'] + $C::STATIC_PAGES])
                    @include($F, ['fid' => 'static_url', 'label' => 'URL', 'full' => true, 'mono' => true, 'tab' => 'general', 'lock' => true, 'value' => $static ? $own['url'] : '', 'ro' => $ro])
                </div>
            @endif
            @if (! $ro || $type === 'custom_url')
                <div data-link-box="custom_url" style="display: {{ $type === 'custom_url' ? 'contents' : 'none' }}">
                    @include($F, ['fid' => 'url', 'label' => 'URL', 'req' => true, 'full' => true, 'mono' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $custom, 'ro' => $ro, 'hint' => $ro ? '' : '/ruta-existente o https://…'])
                </div>
            @endif
            @include($F, ['fid' => 'parent_id', 'label' => 'Elemento padre', 'type' => 'select', 'tab' => 'general', 'value' => $i->parent_id, 'display' => $parent?->title ?? 'Ninguno (elemento raíz)', 'options' => $parents, 'ro' => $ro,
                'hint' => $kids->isNotEmpty() && ! $ro ? 'Tiene subelementos: no se puede anidar bajo otro' : ''])
            @include($F, ['fid' => 'target', 'label' => 'Destino', 'type' => 'select', 'tab' => 'general', 'value' => $i->target === '_blank' ? '_blank' : '_self', 'options' => $C::TARGETS, 'ro' => $ro])
        </div>
        @if ($ro && $C::safeUrl($own['url']) && $own['url'] !== '#')
            <p class="pyf-note"><a class="pyf-lnk" href="{{ $own['url'] }}" target="_blank" rel="noopener">Abrir el destino</a></p>
        @endif
        @if ($menu->location === 'header-main')
            <p class="pyf-note">El encabezado del sitio solo muestra los elementos raíz: un elemento con padre no sale ahí.</p>
        @endif
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $i->is_active, 'ro' => $ro, 'onT' => 'Activo', 'offT' => 'Inactivo'])
        </div>
        <p class="pyf-note">Si lo desactivas, también se ocultan sus subelementos. {{ $create ? 'Queda al final de su nivel; arrastra' : 'Arrastra' }} en el listado para reordenar.</p>
    </section>
</div>

@unless ($create)
    {{-- ===== Subelementos ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="subelementos" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Subelementos">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Bajo {{ $i->title }}</span>
                @if ($canEdit && $kids->count() > 1)<span class="pyf-sec__meta">Arrastra o usa las flechas para reordenar</span>@endif
                @if ($canCreate && $isRoot)<a class="lgx-btn" href="{{ route('admin.menus-v2.items.create', ['menu' => $menu->id, 'parent' => $i->id]) }}">+ Nuevo subelemento</a>@endif
            </div>
            @if ($kids->isEmpty())
                <p class="pyf-empty">{{ $isRoot ? 'Este elemento no tiene subelementos.' : 'Es un subelemento: solo hay dos niveles, no puede tener otros debajo.' }}</p>
            @else
                @include('admin.menus-v2._tree', ['nodes' => $kids, 'move' => $canEdit, 'links' => true])
            @endif
        </section>
    </div>

    {{-- ===== Historial ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Historial de cambios">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de cambios</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin cambios registrados en Auditoría.'])
        </section>
    </div>
@endunless

@unless ($ro)<script type="application/json" id="mnxLink">{!! json_encode($linkData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>@endunless

@include('admin.menus-v2._assets')
