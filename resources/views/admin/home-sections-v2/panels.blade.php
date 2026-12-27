{{-- Inicio - Secciones v2 · paneles de la ficha (Ecommerce-home-sections.dc.html). Variables de HomeSectionsV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $S = \App\Http\Controllers\Backend\HomeSectionsV2\Sections::class;
    $isBlock = $S::isBlock($s->page);
    $ordered = in_array($s->page, $S::ORDERED, true);
    $types = $S::TYPES + [$s->type => $s->type];
    $pages = $S::PAGES;
    if (! $create && $s->page !== 'product_custom') { unset($pages['product_custom']); }
    $sourceLabels = $S::SOURCES;
    $size = $ordered ? $ui['sizes'][$s->page] : 0;
@endphp

@if ($uses && $s->page === 'product_template' && ! $create)
    <div class="pyf-band" role="status"><b>Plantilla en uso</b> <span>{{ $S::n($uses, 'producto la usa', 'productos la usan') }}: los cambios se aplican en todos.</span></div>
@endif

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos de la sección">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos de la sección</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'type', 'label' => 'Tipo de sección', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $s->type, 'options' => $types])
            @include($F, ['fid' => 'page', 'label' => 'Página', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $s->page, 'options' => $pages, 'lock' => $pageLock, 'hint' => $ro ? '' : (string) $pageLock])
            @if ($pageLock && ! $ro)<input type="hidden" name="page" value="{{ $s->page }}">@endif
            @if ($create)
                <div class="hsx-when is-full" data-hs-pages="product_custom" @if ($s->page !== 'product_custom') hidden @endif>
                    <div class="pyf-fld is-full" data-fid="product_id" data-tab="general" data-label="Producto">
                        <span class="pyf-fld__l">Producto<span class="pyf-req">&nbsp;*</span></span>
                        <div data-hs-list data-name="product_id" data-single>
                            <div class="hsx-search">
                                <input type="search" class="pyf-in" data-hs-search placeholder="Busca el producto por nombre o SKU…" aria-label="Producto de la sección" autocomplete="off">
                                <div class="hsx-results" data-hs-results role="listbox" hidden></div>
                            </div>
                            <ul class="lgx-list hsx-picked" data-hs-rows>
                                @if ($owner)<li class="lgx-list__i" data-id="{{ $owner->id }}"><input type="hidden" name="product_id" value="{{ $owner->id }}"><span class="lgx-list__m"><b>{{ $owner->name }}</b><small>{{ $owner->sku }}</small></span><button type="button" class="lgx-ib lgx-ib--bad" data-rm aria-label="Quitar {{ $owner->name }}">✕</button></li>@endif
                            </ul>
                        </div>
                        <span class="pyf-fld__hint">La sección queda al final de los bloques de este producto</span>
                        <span class="pyf-fld__msg" role="alert" hidden></span>
                    </div>
                </div>
            @endif
            @include($F, ['fid' => 'name', 'label' => 'Nombre interno', 'full' => true, 'tab' => 'general', 'maxlength' => 150, 'value' => $s->name, 'placeholder' => 'Ej: Más vendidos de la misma marca', 'hint' => $ro ? '' : 'Solo se ve en el panel. Obligatorio en plantillas de producto'])
            @include($F, ['fid' => 'title', 'label' => 'Título del encabezado', 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $s->title, 'hint' => $ro ? '' : '(opcional) En producto admite variables como {marca}, {categoria} o {nombre_producto}; en colección, {coleccion}'])
            @include('admin.home-sections-v2._link', ['name' => 'heading_link', 'label' => 'Enlace del encabezado', 'tab' => 'general', 'value' => $headingLink, 'full' => true, 'hint' => $ro ? '' : '(opcional) El título se vuelve un enlace; necesita un título'])
            <div class="hsx-when" data-hs-pages="product_template product_custom" @unless ($isBlock) hidden @endunless>
                @include($F, ['fid' => 'zone', 'label' => 'Zona', 'type' => 'select', 'tab' => 'general', 'value' => $s->zone ?: 'stack', 'options' => ['stack' => 'Pila (ancho completo, bajo el producto)', 'sidebar' => 'Barra lateral']])
            </div>
            <div class="hsx-when" data-hs-pages="home product collection" @unless ($ordered) hidden @endunless>
                @include($F, ['fid' => 'position', 'label' => 'Orden', 'tab' => 'general', 'inputmode' => 'numeric', 'maxlength' => 5, 'value' => $pos ? $pos[0] : ($ordered ? $size + 1 : null), 'hint' => $ordered ? 'de ' . ($create ? $size + 1 : $size) . ' en ' . $S::PAGES[$s->page] : ''])
            </div>
        </div>
        @if ($src)<input type="hidden" name="copy_from" value="{{ $src->id }}">@endif
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $s->is_active, 'onT' => 'Activa', 'offT' => 'Inactiva'])
        </div>
        <p class="pyf-note">La zona solo aplica a plantillas y secciones propias de un producto; en las demás páginas todo va en la pila.</p>
        @unless ($ro)<p class="pyf-note" data-hs-type-note hidden>Cambiaste el tipo: al guardar, la configuración del tipo anterior se reemplaza por la de este.</p>@endunless
    </section>
</div>

{{-- ===== Configuración ===== --}}
@if (! $ro || ! $hero)
<div class="pyf-secs" data-sap-tab-panel="config" hidden>
    <section class="pyf-sec pyf-sec--main hsx-open" aria-label="Configuración">
        @include('admin.home-sections-v2._config')
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Productos que mostrará" data-hs-products @if ($preview === null) hidden @endif>
        <div class="pyf-sec__h"><span class="pyf-sec__t">Productos que mostrará</span><span class="pyf-sec__meta" data-hs-products-n>{{ $preview ? count($preview['items']) : '' }}</span></div>
        <ul class="lgx-list hsx-products" data-hs-products-list>
            @foreach ($preview['items'] ?? [] as $p)
                <li class="lgx-list__i"><span class="lgx-list__m"><a class="pyf-lnk" href="{{ $p['url'] }}">{{ $p['name'] }}</a><small>{{ $p['sub'] }}</small></span></li>
            @endforeach
        </ul>
        <p class="pyf-empty" data-hs-products-empty @if (! empty($preview['items'])) hidden @endif>{{ ($preview['note'] ?? '') && empty($preview['items']) ? $preview['note'] : 'Con este origen no hay productos publicados: la sección no se vería.' }}</p>
        <p class="pyf-note" data-hs-products-note @if (empty($preview['items']) || empty($preview['note'])) hidden @endif>{{ $preview['note'] ?? '' }}</p>
    </section>
</div>
@endif

{{-- ===== Slides ===== --}}
@if (! $ro || $hero)
<div class="pyf-secs" data-sap-tab-panel="slides" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Slides del slider">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Slides del slider</span>
            @if ($hero && ! $create)
                <span class="pyf-sec__meta" role="status" data-hs-slides-msg>{{ $canEdit && $slides->count() > 1 ? 'Arrastra o usa las flechas para reordenar; se guarda al momento' : '' }}</span>
                <a class="lgx-btn" href="{{ $slidesUrl }}">Abrir como lista</a>
                @permiso('home-sections', 'create')<a class="lgx-btn lgx-btn--pri" href="{{ route('admin.home-sections-v2.slides.create', $s->id) }}">+ Nuevo slide</a>@endpermiso
            @endif
        </div>
        @if ($create || ! $hero)
            <p class="pyf-empty">{{ $srcSlides ? 'Al guardar se copian ' . $S::n($srcSlides, 'slide', 'slides') . ' de la sección original.' : 'Guarda la sección como Slider Principal y aquí podrás agregar sus slides.' }}</p>
        @elseif ($slides->isEmpty())
            <p class="pyf-empty">Todavía no tiene slides: el slider no se ve en el sitio.</p>
        @else
            <div class="pyf-tbl-wrap"><table class="pyf-tbl hsx-slides" @if ($canEdit) data-hs-slides="{{ route('admin.home-sections-v2.slides.reorder', $s->id) }}" @endif>
                <thead><tr><th class="is-r">#</th><th>Imagen</th><th>Badge</th><th>Título</th><th>Título resaltado</th><th>Enlace</th><th>Estado</th>@if ($canEdit)<th>Mover</th>@endif</tr></thead>
                <tbody>
                    @foreach ($slides as $r)
                        <tr data-id="{{ $r['id'] }}" @if ($canEdit) draggable="true" @endif>
                            <td class="is-r" data-n>{{ $r['ord'] }}</td><td><img class="hsx-slide" src="{{ $r['thumb'] }}" alt="" loading="lazy" draggable="false"></td><td>{{ $r['badge'] }}</td>
                            <td><a class="pyf-lnk" href="{{ $r['url'] }}" draggable="false"><b>{{ $r['title'] }}</b></a></td><td>{{ $r['hl'] }}</td><td class="pyf-mono">{{ $r['link'] }}</td>
                            <td><span class="pv-pill pv-pill--{{ $r['est_tone'] }}">{{ $r['est_label'] }}</span></td>
                            @if ($canEdit)<td><button type="button" class="lgx-ib" data-mv="-1" aria-label="Subir {{ $r['title'] }}">↑</button> <button type="button" class="lgx-ib" data-mv="1" aria-label="Bajar {{ $r['title'] }}">↓</button></td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
</div>
@endif

@unless ($create)
    {{-- ===== Dónde se usa ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="uso" hidden>
        <section class="pyf-sec pyf-sec--side" aria-label="Alcance">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Alcance</span></div>
            <dl class="pyf-kv">
                <div class="pyf-kv__row"><dt>Página</dt><dd>{{ $S::PAGES[$s->page] ?? $s->page }}</dd></div>
                <div class="pyf-kv__row"><dt>Zona</dt><dd>{{ $S::ZONES[$s->zone ?: 'stack'] ?? $s->zone }}</dd></div>
                @if ($pos)<div class="pyf-kv__row"><dt>Posición</dt><dd>{{ $pos[0] }} de {{ $pos[1] }}</dd></div>@endif
                <div class="pyf-kv__row"><dt>En uso</dt><dd>{{ $useText }}</dd></div>
                <div class="pyf-kv__row"><dt>Se ve hoy</dt><dd>{{ ! $s->is_active ? 'No: está inactiva' : ($site ? 'Sí' : 'No') }}</dd></div>
            </dl>
            <p class="pyf-note">{{ $usage['note'] }}</p>
        </section>
        @if ($isBlock || $s->page === 'collection')
            <section class="pyf-sec pyf-sec--main" aria-label="Dónde se usa">
                <div class="pyf-sec__h"><span class="pyf-sec__t">{{ $isBlock ? 'Productos que la usan' : 'Colecciones que la muestran' }}</span><span class="pyf-sec__meta">{{ $usage['total'] > count($usage['rows']) ? 'Se muestran ' . count($usage['rows']) . ' de ' . $usage['total'] : $usage['total'] }}</span></div>
                @if ($usage['rows'])
                    <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                        <thead><tr><th>{{ $usage['head'][0] }}</th><th>{{ $usage['head'][1] }}</th><th>Estatus</th></tr></thead>
                        <tbody>@foreach ($usage['rows'] as $r)<tr><td><a class="pyf-lnk" href="{{ $r['url'] }}">{{ $r['name'] }}</a></td><td class="pyf-mono">{{ $r['sub'] }}</td><td><span class="pv-pill pv-pill--{{ $r['st'][1] }}">{{ $r['st'][0] }}</span></td></tr>@endforeach</tbody>
                    </table></div>
                @else
                    <p class="pyf-empty">{{ $isBlock ? 'Ningún producto la usa todavía.' : 'Hoy ninguna colección la muestra.' }}</p>
                @endif
            </section>
        @endif
    </div>

    {{-- ===== Historial ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Historial de cambios">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de cambios</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin cambios registrados en Auditoría.'])
        </section>
    </div>
@endunless

@unless ($ro)
    <template data-hs-card-tpl>@include('admin.home-sections-v2._card', ['i' => '__I__', 'c' => []])</template>
    <datalist id="hsTags"></datalist>
@endunless
<script type="application/json" id="hsData">{!! json_encode($ui, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/home-sections-v2.css') }}?v={{ @filemtime(public_path('css/admin/sap/home-sections-v2.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/home-sections-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/home-sections-ficha.js')) }}"></script>
@endpush
