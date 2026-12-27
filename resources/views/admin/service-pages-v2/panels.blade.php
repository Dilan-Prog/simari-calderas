{{-- Páginas de servicio v2 · paneles de la ficha (Ecommerce-service-pages.dc.html). Variables de ServicePagesV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $faqs = array_values((array) ($p->faqs ?? []));
    $cur = ['MXN' => 'MXN', 'USD' => 'USD'] + array_filter([$p->currency => $p->currency]);
    $manualR = ! $p->isAutoRating();
    $num = fn ($v) => $v === null ? null : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $alvIcon = fn ($d) => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"></path></svg>';
    $alv = [
        ['asc', 'Orden ascendente', 'm3 8 4-4 4 4M7 4v16M11 12h4M11 16h7M11 20h10', 'Ordena la hoja por la columna activa. No cambia el orden de la página.', false],
        ['desc', 'Orden descendente', 'm3 16 4 4 4-4M7 20V4M11 4h10M11 8h7M11 12h4', 'Ordena la hoja por la columna activa. No cambia el orden de la página.', false],
        ['clear', 'Ver el orden de la página', 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5', 'Quita el orden y los filtros de la hoja.', false],
    ];
    if ($canEdit) {
        array_push($alv,
            ['vis', 'Mostrar u ocultar en el sitio', 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6', 'Cambia si la reseña elegida se ve en la página del servicio.', true],
            ['off', 'Quitar del servicio', 'm18.84 12.25 1.72-1.71a5 5 0 0 0-7.07-7.07l-1.72 1.71M5.17 11.75l-1.71 1.71a5 5 0 0 0 7.07 7.07l1.71-1.71M8 2v3M2 8h3M16 19v3M19 16h3', 'La reseña no se borra: queda sin servicio y se puede asociar otra vez.', false],
            ['up', 'Subir', 'm5 12 7-7 7 7M12 19V5', 'Sube la reseña un lugar en la página. También: Alt+↑ o arrastra el número de fila.', true],
            ['down', 'Bajar', 'M12 5v14M19 12l-7 7-7-7', 'Baja la reseña un lugar en la página. También: Alt+↓ o arrastra el número de fila.', false],
        );
    }
    array_push($alv,
        ['refresh', 'Actualizar', 'M3 12a9 9 0 0 1 15-6.7L21 8M21 3v5h-5M21 12a9 9 0 0 1-15 6.7L3 16M8 16H3v5', 'Vuelve a leer las reseñas.', true],
        ['excel', 'Excel', 'M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5', 'Baja la hoja como la ves.', false],
    );
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos generales">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos generales</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'name', 'label' => 'Nombre', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 180, 'value' => $p->name])
            @include($F, ['fid' => 'slug', 'label' => 'Slug (URL)', 'req' => true, 'mono' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $p->slug, 'hint' => $host . $path])
            @include($F, ['fid' => 'page_type', 'label' => 'Tipo de página', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $p->page_type, 'options' => $types])
            @include($F, ['fid' => 'parent_id', 'label' => 'Pertenece a', 'type' => 'select', 'tab' => 'general', 'value' => $p->parent_id, 'options' => $parents, 'display' => $parentName, 'hint' => 'Un servicio va dentro de una categoría'])
            @include($F, ['fid' => 'sort_order', 'label' => 'Orden', 'req' => true, 'tab' => 'general', 'inputmode' => 'numeric', 'maxlength' => 5, 'value' => $p->sort_order])
            @include($F, ['fid' => 'short_description', 'label' => 'Descripción corta', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'general', 'value' => $p->short_description])
            @include($F, ['fid' => 'price', 'label' => 'Precio desde', 'tab' => 'general', 'inputmode' => 'decimal', 'maxlength' => 13, 'value' => $num($p->price)])
            @include($F, ['fid' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'tab' => 'general', 'value' => $p->currency ?: 'MXN', 'options' => $cur])
            @include($F, ['fid' => 'cover_image_url', 'label' => 'Imagen de portada', 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $cover, 'gallery' => true, 'hint' => 'Es la primera imagen de la pestaña Imágenes'])
            @include($F, ['fid' => 'cover_image_alt', 'label' => 'ALT de la portada', 'tab' => 'general', 'maxlength' => 255, 'value' => $p->cover_image_alt])
            @include($F, ['fid' => 'background_color', 'label' => 'Color de fondo', 'mono' => true, 'tab' => 'general', 'maxlength' => 7, 'placeholder' => '#FFFFFF', 'value' => $p->background_color])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'show_price', 'label' => 'Mostrar precio', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => $showPrice, 'onT' => 'Se muestra «Desde $…»', 'offT' => 'Oculto: «Cotiza sin costo»'])
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $p->is_active, 'onT' => 'Activo', 'offT' => 'Inactivo'])
        </div>
        <div class="lgx-img" data-cover @if ($images->isEmpty()) hidden @endif><img src="{{ $images[0]['src'] ?? '' }}" alt="Portada" loading="lazy"></div>
    </section>
</div>

{{-- ===== Bloques ===== --}}
<div class="pyf-secs" data-sap-tab-panel="bloques" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Bloques de la página">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Bloques de {{ $path }}</span>
            @if ($create)<button type="button" class="lgx-btn" data-live-create>Ir a editor en vivo</button>
            @elseif ($editorUrl)<a class="lgx-btn" href="{{ $editorUrl }}">Ir a editor en vivo</a>@endif
        </div>
        @if ($blocks->isNotEmpty())
            <ul class="lgx-list">
                @foreach ($blocks as $b)
                    <li class="lgx-list__i {{ $b['on'] ? '' : 'is-off' }}">
                        <span class="lgx-list__m"><b>{{ $b['type'] }}</b>@if ($b['title'] !== '')<small>{{ $b['title'] }}</small>@endif</span>
                        <span class="pv-pill pv-pill--{{ $b['on'] ? 'ok' : 'neu' }}">{{ $b['on'] ? 'Visible' : 'Oculto' }}</span>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="pyf-empty">Todavía no tiene bloques.</p>
        @endif
        <p class="pyf-note">{{ $create ? '«Ir a editor en vivo» guarda la página como inactiva y abre el editor. Actívala cuando esté lista.' : 'Los bloques, su orden y su visibilidad se cambian en el editor en vivo.' }}</p>
    </section>
</div>

{{-- ===== Imágenes ===== --}}
<div class="pyf-secs" data-sap-tab-panel="imagenes" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Imágenes del servicio">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Imágenes del servicio</span>
            @unless ($ro)<span class="pyf-sec__meta">Arrastra para reordenar</span><button type="button" class="lgx-btn" data-img-add>+ Agregar imagen</button>@endunless
        </div>
        <div class="pyf-fld spx-box" data-fid="images" data-tab="imagenes" data-label="Imágenes">
            <ul class="spx-tiles" data-img-list>
                @foreach ($images as $i => $img)
                    @include('admin.service-pages-v2._image')
                @endforeach
            </ul>
            <p class="pyf-empty" data-img-empty @if ($images->isNotEmpty()) hidden @endif>Sin imágenes. La primera que agregues será la portada.</p>
            <span class="pyf-fld__msg" role="alert" hidden></span>
        </div>
        @unless ($ro)
            <input type="hidden" name="images_touched" value="{{ $create && $images->isNotEmpty() ? 1 : 0 }}">
            <input type="hidden" id="spImgPick" data-img-pick>
            <template data-img-tpl>@include('admin.service-pages-v2._image', ['i' => '__I__', 'img' => ['url' => '', 'src' => '', 'alt' => '']])</template>
        @endunless
    </section>
</div>

{{-- ===== Rating y reseñas ===== --}}
<div class="pyf-secs" data-sap-tab-panel="rating" hidden>
    @unless ($create)
        <section class="pyf-sec pyf-sec--main" aria-label="Rating del servicio">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Rating del servicio</span><span class="pyf-sec__meta">Solo cuentan las reseñas visibles que vienen de una encuesta</span></div>
            <div data-rating-stat aria-live="polite">@include('admin.service-pages-v2._rating', ['s' => $stat])</div>
        </section>
    @endunless
    <section class="pyf-sec {{ $create ? 'pyf-sec--main' : 'pyf-sec--side' }}" aria-label="Qué muestra la página">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Qué muestra la página</span></div>
        <div class="pyf-grid spx-2col">
            @include($F, ['fid' => 'rating_source', 'label' => 'Calificación que se muestra', 'type' => 'select', 'full' => true, 'tab' => 'rating', 'value' => $manualR ? 'manual' : 'auto', 'options' => ['auto' => 'Automática: de las reseñas asociadas', 'manual' => 'A mano']])
            <div class="spx-manual" data-manual @unless ($manualR) hidden @endunless>
                @include($F, ['fid' => 'rating_average_displayed', 'label' => 'Promedio', 'tab' => 'rating', 'inputmode' => 'decimal', 'maxlength' => 4, 'value' => $num($p->rating_average_displayed), 'hint' => '1 a 5'])
                @include($F, ['fid' => 'rating_total_rated', 'label' => 'Servicios calificados', 'tab' => 'rating', 'inputmode' => 'numeric', 'maxlength' => 7, 'value' => $p->rating_total_rated])
            </div>
            @include($F, ['fid' => 'rating_recommend_percent', 'label' => '% que recomienda', 'tab' => 'rating', 'inputmode' => 'decimal', 'maxlength' => 6, 'value' => $num($p->rating_recommend_percent)])
            @include($F, ['fid' => 'rating_punctuality_average', 'label' => 'Puntualidad', 'tab' => 'rating', 'inputmode' => 'decimal', 'maxlength' => 4, 'value' => $num($p->rating_punctuality_average), 'hint' => '0 a 5'])
            @include($F, ['fid' => 'rating_recurring_clients', 'label' => 'Clientes recurrentes', 'tab' => 'rating', 'inputmode' => 'numeric', 'maxlength' => 7, 'value' => $p->rating_recurring_clients])
            @include($F, ['fid' => 'rating_since_year', 'label' => 'Desde el año', 'tab' => 'rating', 'inputmode' => 'numeric', 'maxlength' => 4, 'value' => $p->rating_since_year])
        </div>
        <p class="pyf-note" data-note-manual @unless ($manualR) hidden @endunless>El promedio escrito a mano solo se ve en la página; nunca se manda a Google.</p>
        <p class="pyf-note" data-note-auto @if ($manualR) hidden @endif>El promedio y el total se actualizan solos al asociar, publicar u ocultar una reseña.</p>
    </section>
    <section class="pyf-sec pyf-sec--wide" aria-label="Reseñas asociadas">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Reseñas asociadas</span>
            <span class="pyf-sec__meta">{{ $create ? 'Guarda la página para poder asociarle reseñas' : ($canEdit ? 'Arrastra por el número de fila para cambiar el orden en la página · se guarda al momento' : '') }}</span>
            @if (! $create && $canEdit)<button type="button" class="lgx-btn lgx-btn--pri" data-rv="add">+ Asociar reseñas</button>@endif
        </div>
        @unless ($create)
            <div class="spx-sheet lgx" data-rv-box>
                <div class="pl-alv" role="toolbar" aria-label="Barra de las reseñas asociadas">
                    @foreach ($alv as [$id, $label, $d, $tip, $sep])
                        @if ($sep)<span class="pl-alv__sep" aria-hidden="true"></span>@endif
                        <button type="button" class="pl-alv__btn" data-rv="{{ $id }}" aria-label="{{ $label }}">{!! $alvIcon($d) !!}<span class="pl-tip" role="tooltip"><span class="pl-tip__t">{{ $label }}</span><span class="pl-tip__d">{{ $tip }}</span></span></button>
                    @endforeach
                </div>
                <div class="pl-grid pv-grid" data-rv-grid></div>
                <div class="pl-foot" role="status"><span><b data-rv-rows>—</b></span><span class="pl-foot__sel" data-rv-sel></span></div>
            </div>
        @endunless
    </section>
</div>

{{-- ===== SEO y FAQ ===== --}}
<div class="pyf-secs" data-sap-tab-panel="seo" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="SEO">
        <div class="pyf-sec__h"><span class="pyf-sec__t">SEO y redes</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'seo_title', 'label' => 'Título SEO', 'full' => true, 'tab' => 'seo', 'value' => $p->seo_title, 'hint' => mb_strlen((string) $p->seo_title) . ' / 160'])
            @include($F, ['fid' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'seo', 'value' => $p->seo_description, 'hint' => mb_strlen((string) $p->seo_description) . ' / 500'])
            @include($F, ['fid' => 'canonical_url', 'label' => 'URL canónica', 'mono' => true, 'full' => true, 'tab' => 'seo', 'maxlength' => 255, 'value' => $p->canonical_url, 'hint' => 'Vacía: la canónica es su propia URL'])
            @include($F, ['fid' => 'og_image_url', 'label' => 'Imagen OG', 'full' => true, 'tab' => 'seo', 'maxlength' => 255, 'value' => $p->og_image_url, 'gallery' => true])
            @include($F, ['fid' => 'og_image_alt', 'label' => 'ALT de la imagen OG', 'full' => true, 'tab' => 'seo', 'maxlength' => 255, 'value' => $p->og_image_alt])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Vista previa en Google">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa en Google</span></div>
        @include('admin.logistics-v2.partials._google', ['url' => $host . str_replace('/', ' › ', $path), 'title' => $p->seo_title ?: ($p->name ?: 'Nuevo servicio'), 'desc' => $p->seo_description ?: $p->short_description])
    </section>
    <section class="pyf-sec pyf-sec--wide" aria-label="Preguntas frecuentes">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Preguntas frecuentes</span>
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

<script type="application/json" id="spData">{!! json_encode($spData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-list.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/service-pages-v2.css') }}?v={{ @filemtime(public_path('css/admin/sap/service-pages-v2.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/catalog-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/catalog-ficha.js')) }}"></script>
    @unless ($create)<script defer src="{{ asset('js/admin/sap/sap-grid.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-grid.js')) }}"></script>@endunless
    <script defer src="{{ asset('js/admin/sap/service-pages-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/service-pages-ficha.js')) }}"></script>
@endpush
