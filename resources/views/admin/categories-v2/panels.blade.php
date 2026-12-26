{{-- Categorías v2 · paneles de la ficha (Ecommerce-categories.dc.html). Variables de CategoriesV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $levels = ['1' => 'Categoría principal (nivel 1)', '2' => 'Subcategoría (nivel 2)', '3' => 'Categoría hija (nivel 3)'];
    $parentOpts = ['' => 'Ninguna (categoría principal)'];
    foreach ($parents as $p) {
        if ($p['level'] === $level - 1 || $p['id'] === (int) $c->parent_id) {
            $parentOpts[$p['id']] = $p['path'];
        }
    }
    $faqs = array_values((array) ($c->faqs ?? []));
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos generales">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos generales</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'name', 'label' => 'Nombre', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 120, 'value' => $c->name, 'ro' => $ro])
            @include($F, ['fid' => 'slug', 'label' => 'Slug (URL)', 'req' => true, 'mono' => true, 'tab' => 'general', 'maxlength' => 150, 'value' => $ro ? $c->slug : $ownSlug, 'ro' => $ro, 'hint' => $host . '/catalogo/' . ($c->slug ?: '…')])
            @include($F, ['fid' => 'sort_order', 'label' => 'Orden', 'req' => true, 'tab' => 'general', 'inputmode' => 'numeric', 'maxlength' => 5, 'value' => $c->sort_order, 'ro' => $ro])
            @include($F, ['fid' => 'level', 'label' => 'Nivel de categoría', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => (string) $level, 'options' => $levels, 'ro' => $ro])
            @include($F, ['fid' => 'parent_id', 'label' => 'Categoría padre', 'type' => 'select', 'tab' => 'general', 'value' => (string) $c->parent_id, 'options' => $parentOpts, 'display' => $parentPath ?: 'Ninguna (categoría principal)', 'ro' => $ro])
            @include($F, ['fid' => 'description', 'label' => 'Descripción', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'general', 'value' => $c->description, 'ro' => $ro])
            @include($F, ['fid' => 'image_url', 'label' => 'URL de imagen', 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $c->image_url, 'ro' => $ro, 'gallery' => true, 'hint' => $ro ? '' : 'Medida recomendada: 800 × 400 px (horizontal)'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $c->is_active, 'ro' => $ro, 'onT' => 'Activa · visible en la tienda', 'offT' => 'Inactiva · oculta'])
        </div>
        <div class="lgx-img" data-img-preview="image_url" @if (! $c->image_url) hidden @endif><img src="{{ $c->image_url }}" alt="" loading="lazy"></div>
        <p class="pyf-note">El orden decide la posición en el menú del catálogo y en los grids de categorías.</p>
    </section>
</div>

@unless ($create)
    {{-- ===== Subcategorías ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="subcategorias" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Subcategorías">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Árbol bajo {{ $c->name }}</span><span class="pyf-sec__meta">{{ $children->count() }} {{ $children->count() === 1 ? 'subcategoría' : 'subcategorías' }}</span>
                @if ($canCreate && $level < 3)<a class="lgx-btn" href="{{ route('admin.categories-v2.create', ['parent' => $c->id]) }}">+ Nueva subcategoría</a>@endif
            </div>
            @if ($children->isEmpty())
                <p class="pyf-empty">{{ $level < 3 ? 'Esta categoría no tiene subcategorías.' : 'Es una categoría hija: el catálogo llega a 3 niveles.' }}</p>
            @else
                <ul class="lgx-list" @unless ($ro) data-sort-list @endunless>
                    @foreach ($children as $ch)
                        <li class="lgx-list__i" @unless ($ro) draggable="true" @endunless>
                            @unless ($ro)
                                <input type="hidden" name="children_order[]" value="{{ $ch['id'] }}">
                                <span class="lgx-list__grip" aria-hidden="true">⠿</span>
                            @endunless
                            <span class="lgx-list__m"><a class="pyf-lnk" href="{{ $ch['url'] }}">{{ $ch['name'] }}</a><small>/catalogo/{{ $ch['slug'] }} · {{ $ch['prods'] }} {{ $ch['prods'] === 1 ? 'producto' : 'productos' }}</small></span>
                            <span class="pv-pill pv-pill--{{ $ch['level'][1] }}">{{ $ch['level'][0] }}</span>
                            <span class="pv-pill pv-pill--{{ $ch['on'] ? 'ok' : 'neu' }}">{{ $ch['on'] ? 'Activa' : 'Inactiva' }}</span>
                            @unless ($ro)
                                <button type="button" class="lgx-ib" data-sort="-1" aria-label="Subir {{ $ch['name'] }}">↑</button>
                                <button type="button" class="lgx-ib" data-sort="1" aria-label="Bajar {{ $ch['name'] }}">↓</button>
                            @endunless
                        </li>
                    @endforeach
                </ul>
                <p class="pyf-note">{{ $ro ? 'Clic en una fila abre su ficha. Para cambiar el orden entra a Editar.' : 'Arrastra o usa las flechas para cambiar el orden; se guarda con «Guardar».' }}</p>
            @endif
        </section>
    </div>

    {{-- ===== Productos ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="productos" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Productos en esta categoría">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Productos en esta categoría</span><span class="pyf-sec__meta">{{ $prodCount }} {{ $prodCount === 1 ? 'producto' : 'productos' }} (principal o adicional){{ $prodCount > $products->count() ? ' · se muestran ' . $products->count() : '' }}</span></div>
            @if ($products->isEmpty())
                <p class="pyf-empty">Ningún producto está en esta categoría.</p>
            @else
                <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                    <thead><tr><th>SKU</th><th>Producto</th><th>Tipo de asignación</th><th class="is-r">Precio</th><th>Estatus</th>@if ($ro && $canEdit)<th></th>@endif</tr></thead>
                    <tbody>
                        @foreach ($products as $p)
                            <tr>
                                <td class="pyf-mono">{{ $p['sku'] }}</td><td><a class="pyf-lnk" href="{{ $p['url'] }}">{{ $p['name'] }}</a></td>
                                <td><span class="pv-pill pv-pill--{{ $p['main'] ? 'brand' : 'neu' }}">{{ $p['main'] ? 'Principal' : 'Adicional' }}</span></td>
                                <td class="is-r">{{ $p['price'] }}</td><td><span class="pv-pill pv-pill--{{ $p['st'][1] }}">{{ $p['st'][0] }}</span></td>
                                @if ($ro && $canEdit)
                                    <td>@unless ($p['main'])<button type="button" class="lgx-btn" data-lgx-post="{{ route('admin.categories-v2.products.detach', [$c->id, $p['id']]) }}" data-method="DELETE" data-confirm-title="Quitar de la categoría" data-confirm="«{{ $p['name'] }}» deja de aparecer en «{{ $c->name }}». El producto no se borra." data-confirm-ok="Quitar">Quitar</button>@endunless</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
            <p class="pyf-note">La categoría se asigna desde la ficha del producto o en lote desde Productos. Aquí se puede quitar de los que la tienen como adicional. <a class="pyf-lnk" href="{{ route('admin.products-v2.index', ['category_id' => $c->id]) }}">Ver en Productos →</a></p>
        </section>
    </div>

    {{-- ===== Filtros técnicos ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="filtros" hidden>
        <section class="pyf-sec pyf-sec--main" aria-label="Grupos de filtros del catálogo">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Grupos de filtros del catálogo</span><span class="pyf-sec__meta">Basados en etiquetas de producto</span>
                @if ($canEdit)<button type="button" class="lgx-btn btn-category-filters" data-category-id="{{ $c->id }}" data-category-name="{{ $c->name }}">Agregar o editar grupos</button>@endif
            </div>
            <div data-filters-table></div>
            <p class="pyf-note">Cada opción es una etiqueta de producto; los clientes filtran /catalogo/{{ $c->slug }} con ellas. Se guardan al momento, aparte de la ficha.</p>
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Etiquetas sugeridas">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Etiquetas sugeridas</span></div>
            <div class="lgx-chips" data-filters-tags></div>
        </section>
        <script type="application/json" id="catFilters">{!! json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    </div>
@endunless

{{-- ===== Bloques ===== --}}
<div class="pyf-secs" data-sap-tab-panel="bloques" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Bloques de la página">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Bloques de /catalogo/{{ $c->exists ? $c->slug : '…' }}</span>
            @if ($editorUrl)<a class="lgx-btn lgx-btn--pri" href="{{ $editorUrl }}" data-live-link>Ir a editor en vivo</a>
            @elseif ($create && $canEdit)<button type="button" class="lgx-btn lgx-btn--pri" data-live-create>Ir a editor en vivo</button>@endif
        </div>
        @if ($blocks['from'])
            <p class="pyf-note">No tiene bloques propios: usa los de «{{ $blocks['from']->name }}». En el editor en vivo puedes personalizarlos.</p>
        @endif
        @if ($blocks['items'])
            <ul class="lgx-list">
                @foreach ($blocks['items'] as $b)
                    <li class="lgx-list__i {{ $b['on'] ? '' : 'is-off' }}">
                        <span class="lgx-list__m"><b>{{ $b['type'] }}</b>@if ($b['title'] !== '')<small>{{ $b['title'] }}</small>@endif</span>
                        <span class="pv-pill pv-pill--{{ $b['top'] ? 'brand' : 'info' }}">{{ $b['top'] ? 'Arriba del listado' : 'Debajo del listado' }}</span>
                        <span class="pv-pill pv-pill--{{ $b['on'] ? 'ok' : 'neu' }}">{{ $b['on'] ? 'Visible' : 'Oculto' }}</span>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="pyf-empty">Todavía no tiene bloques: la página muestra solo sus productos.</p>
        @endif
        <p class="pyf-note">{{ $create ? '«Ir a editor en vivo» guarda la categoría como inactiva y abre el editor. Actívala cuando la página esté lista.' : 'Los bloques, su orden y su visibilidad se cambian en el editor en vivo.' }}</p>
    </section>
</div>

{{-- ===== SEO y FAQ ===== --}}
<div class="pyf-secs" data-sap-tab-panel="seo" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="SEO">
        <div class="pyf-sec__h"><span class="pyf-sec__t">SEO</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'seo_title', 'label' => 'Título SEO', 'full' => true, 'tab' => 'seo', 'value' => $c->seo_title, 'ro' => $ro, 'hint' => mb_strlen((string) $c->seo_title) . ' / 60'])
            @include($F, ['fid' => 'seo_description', 'label' => 'Meta descripción', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'seo', 'value' => $c->seo_description, 'ro' => $ro, 'hint' => mb_strlen((string) $c->seo_description) . ' / 160'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Vista previa en Google">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa en Google</span></div>
        @include('admin.logistics-v2.partials._google', ['url' => $host . ' › catalogo › ' . ($c->slug ?: '…'), 'title' => $c->seo_title ?: ($c->name ?: 'Nueva categoría'), 'desc' => $c->seo_description ?: $c->description])
    </section>
    <section class="pyf-sec pyf-sec--wide" aria-label="Preguntas frecuentes">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Preguntas frecuentes (FAQ)</span><span class="pyf-sec__meta">Se ven en la página de la categoría y en Google</span>
            @unless ($ro)<button type="button" class="lgx-btn" data-faq-add>+ Agregar pregunta</button>@endunless
        </div>
        @if ($ro)
            @if ($faqs)
                <ul class="lgx-list">@foreach ($faqs as $q)<li class="lgx-list__i"><span class="lgx-list__m"><b>{{ $q['question'] ?? '' }}</b><small class="is-wrap">{{ $q['answer'] ?? '' }}</small></span></li>@endforeach</ul>
            @else
                <p class="pyf-empty">Sin preguntas frecuentes.</p>
            @endif
        @else
            <div class="pyf-fld is-full" data-fid="faq_items" data-tab="seo" data-label="Preguntas frecuentes">
                <div data-faq-list>
                    @foreach ($faqs as $i => $q)
                        @include('admin.categories-v2._faq', ['i' => $i, 'q' => $q])
                    @endforeach
                </div>
                <p class="pyf-empty" data-faq-empty @if ($faqs) hidden @endif>Sin preguntas frecuentes.</p>
                <span class="pyf-fld__msg" role="alert" hidden></span>
            </div>
            <template data-faq-tpl>@include('admin.categories-v2._faq', ['i' => '__I__', 'q' => []])</template>
        @endif
    </section>
</div>

@unless ($create)
    {{-- ===== Historial ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Historial de cambios">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de cambios</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin cambios registrados en Auditoría.'])
        </section>
    </div>
@endunless

@if ($create)<input type="hidden" name="then" value="">@endif

@push('scripts')
    <script defer src="{{ asset('js/admin/sap/catalog-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/catalog-ficha.js')) }}"></script>
@endpush

@if (! $create && $canEdit)
    @push('styles')
        @vite('resources/css/admin/pages/categories.css')
    @endpush
    {{-- Mismo editor de filtros técnicos del panel de siempre (grupos, opciones, etiquetas, avisos). --}}
    @push('lgx-outside')
        @include('admin.categories.partials._filters_modal')
    @endpush
    @include('admin.categories.partials._filters_scripts')
@endif
