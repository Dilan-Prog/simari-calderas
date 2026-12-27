{{-- Blog v2 · paneles de la ficha. Variables de BlogV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $F4 = 'admin.blog-v2._f4';
    $author = \App\Support\LogisticsV2\Grid::userName($p->author);
    $v = fn (string $f) => asset($f) . '?v=' . @filemtime(public_path($f));
@endphp

@if ($trash)
    <div class="pyf-band" role="status">
        <b>En la papelera</b> <span>Desde el {{ \App\Support\SapDate::dt($p->deleted_at) }}. Al restaurarlo vuelve con el estado que tenía ({{ \App\Models\BlogPost::STATUSES[$status][0] }}).</span>
        @if ($canEdit)<button type="button" class="lgx-btn" data-lgx-post="{{ route('admin.blog-v2.restore', $p->id) }}">Restaurar</button>@endif
    </div>
@endif

{{-- ===== Contenido ===== --}}
<div class="pyf-secs" data-sap-tab-panel="contenido">
    <section class="pyf-sec pyf-sec--main" aria-label="Artículo">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Artículo</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'title', 'label' => 'Título', 'req' => true, 'full' => true, 'tab' => 'contenido', 'maxlength' => 200, 'value' => $p->title, 'ro' => $ro])
            @include($F, ['fid' => 'slug', 'label' => 'Slug (URL)', 'mono' => true, 'tab' => 'contenido', 'maxlength' => 220, 'value' => $p->slug, 'ro' => $ro, 'hint' => $host . '/blog/' . ($p->slug ?: '…')])
            @if ($ro)
                @include($F, ['fid' => 'category_id', 'label' => 'Categoría', 'tab' => 'contenido', 'value' => $p->category?->name ?? 'Sin categoría', 'ro' => true])
            @else
                @include($F4, ['fid' => 'category_id', 'label' => 'Categoría', 'entity' => 'categories', 'tab' => 'contenido', 'value' => $p->category_id, 'display' => $p->category?->name, 'placeholder' => 'Sin categoría (F4 para elegir o crear)'])
            @endif
            @include($F, ['fid' => 'excerpt', 'label' => 'Extracto', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'contenido', 'maxlength' => 500, 'value' => $p->excerpt, 'ro' => $ro, 'hint' => 'Se muestra en el listado de /blog'])
            <div class="pyf-fld is-full" data-fid="content" data-tab="contenido" data-label="Cuerpo">
                <span class="pyf-fld__l" id="blx-body-l">Cuerpo</span>
                @if ($ro)
                    <div class="blx-body ql-editor" aria-labelledby="blx-body-l">{!! $p->content ?: '<p><em>Sin texto.</em></p>' !!}</div>
                @else
                    <div class="blx-editor">
                        <div data-blx-toolbar role="toolbar" aria-label="Formato del cuerpo">
                            <span class="ql-formats">
                                <button type="button" class="ql-header" value="2" title="Título"></button><button type="button" class="ql-header" value="3" title="Subtítulo"></button>
                            </span>
                            <span class="ql-formats">
                                <button type="button" class="ql-bold" title="Negrita"></button><button type="button" class="ql-italic" title="Cursiva"></button><button type="button" class="ql-underline" title="Subrayado"></button><button type="button" class="ql-strike" title="Tachado"></button>
                            </span>
                            <span class="ql-formats">
                                <button type="button" class="ql-list" value="ordered" title="Lista numerada"></button><button type="button" class="ql-list" value="bullet" title="Viñetas"></button><button type="button" class="ql-blockquote" title="Cita"></button>
                            </span>
                            <span class="ql-formats">
                                <button type="button" class="ql-align" value="" title="Alinear a la izquierda"></button><button type="button" class="ql-align" value="center" title="Centrar"></button><button type="button" class="ql-align" value="right" title="Alinear a la derecha"></button>
                            </span>
                            <span class="ql-formats">
                                <button type="button" class="ql-link" title="Enlace"></button><button type="button" class="ql-image" title="Imagen de la Galería"></button><button type="button" class="ql-clean" title="Quitar formato"></button>
                            </span>
                        </div>
                        <div data-blx-editor></div>
                    </div>
                    <textarea name="content" hidden aria-hidden="true">{{ $p->content }}</textarea>
                    <input type="text" id="blx-body-img" hidden aria-hidden="true" tabindex="-1">
                @endif
                <span class="pyf-fld__msg" role="alert" hidden></span>
            </div>
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Portada">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Portada</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'cover_image_url', 'label' => 'Imagen', 'full' => true, 'tab' => 'contenido', 'maxlength' => 255, 'value' => $p->cover_image_url, 'ro' => $ro, 'gallery' => true, 'hint' => $ro ? '' : 'URL o elige de Galería'])
            @include($F, ['fid' => 'cover_image_alt', 'label' => 'Texto ALT', 'full' => true, 'tab' => 'contenido', 'maxlength' => 255, 'value' => $p->cover_image_alt, 'ro' => $ro, 'hint' => 'Describe la imagen; se pide para publicar'])
        </div>
        <div class="lgx-img" data-blx-cover @if (! $p->coverUrl()) hidden @endif><img src="{{ $p->coverUrl() }}" alt=""></div>
    </section>
</div>

{{-- ===== Productos relacionados ===== --}}
<div class="pyf-secs" data-sap-tab-panel="productos" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Productos relacionados">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Productos que se muestran al final del artículo</span>
            @unless ($ro)<span class="pyf-sec__meta">Arrastra o usa las flechas para reordenar</span><button type="button" class="lgx-btn" data-blx-add>+ Agregar producto</button>@endunless
        </div>
        @if ($ro)
            @include('admin.collections-v2._products', ['list' => $products, 'empty' => 'Sin productos relacionados.'])
        @else
            <div class="pyf-fld is-full" data-fid="product_ids" data-tab="productos" data-label="Productos relacionados">
                <input type="hidden" name="products_present" value="1">
                <ul class="lgx-list" data-blx-products></ul>
                <p class="pyf-empty" data-blx-empty hidden>Sin productos relacionados.</p>
                <span class="pyf-fld__msg" role="alert" hidden></span>
            </div>
        @endif
        <p class="pyf-note">En el sitio solo aparecen los que están activos y publicados en la tienda.</p>
    </section>
</div>

{{-- ===== SEO ===== --}}
<div class="pyf-secs" data-sap-tab-panel="seo" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="SEO">
        <div class="pyf-sec__h"><span class="pyf-sec__t">SEO</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'seo_title', 'label' => 'Título SEO', 'full' => true, 'tab' => 'seo', 'maxlength' => 255, 'value' => $p->seo_title, 'ro' => $ro, 'hint' => mb_strlen((string) $p->seo_title) . ' / 60'])
            @include($F, ['fid' => 'seo_description', 'label' => 'Meta descripción', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'seo', 'value' => $p->seo_description, 'ro' => $ro, 'hint' => mb_strlen((string) $p->seo_description) . ' / 160'])
            @if ($ro)
                @include($F, ['fid' => 'tags', 'label' => 'Etiquetas', 'full' => true, 'tab' => 'seo', 'value' => implode(', ', array_column($tags, 'label')) ?: '—', 'ro' => true])
            @else
                @include($F4, ['fid' => 'tags', 'label' => 'Etiquetas', 'entity' => 'tags', 'full' => true, 'multi' => true, 'tab' => 'seo', 'display' => $tags, 'placeholder' => 'Sin etiquetas (F4 para elegir o crear)'])
            @endif
        </div>
        <p class="pyf-note">Sin título SEO se usa el título del artículo; sin meta descripción, el extracto.</p>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Vista previa en Google">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa en Google</span></div>
        @include('admin.logistics-v2.partials._google', ['url' => $host . ' › blog › ' . ($p->slug ?: '…'), 'title' => $p->seo_title ?: ($p->title ?: 'Nuevo artículo'), 'desc' => $p->seo_description ?: $p->excerpt])
    </section>
</div>

{{-- ===== Publicación ===== --}}
<div class="pyf-secs" data-sap-tab-panel="publicacion" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'status', 'label' => 'Estado', 'type' => 'select', 'req' => true, 'tab' => 'publicacion', 'value' => $status, 'options' => array_map(fn ($s) => $s[0], \App\Models\BlogPost::STATUSES), 'ro' => $ro])
            @if ($ro)
                @include($F, ['fid' => 'author_user_id', 'label' => 'Autor', 'tab' => 'publicacion', 'value' => $author, 'ro' => true])
            @else
                @include($F4, ['fid' => 'author_user_id', 'label' => 'Autor', 'entity' => 'authors', 'req' => true, 'tab' => 'publicacion', 'value' => $p->author_user_id, 'display' => $author])
            @endif
            @include($F, ['fid' => 'published_date', 'label' => 'Fecha de publicación', 'type' => 'date', 'tab' => 'publicacion', 'value' => $p->published_at, 'ro' => $ro])
            @include($F, ['fid' => 'published_time', 'label' => 'Hora (24 horas)', 'tab' => 'publicacion', 'maxlength' => 5, 'placeholder' => '00:00', 'value' => $p->published_at?->format('H:i'), 'ro' => $ro])
        </div>
        <p class="pyf-note">Publicado sin fecha usa el momento en que se guarda. Programado aparece solo en el sitio al llegar su fecha y hora (centro de México).</p>
    </section>
</div>

@unless ($create)
    {{-- ===== Estadísticas ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="estadisticas" hidden>
        <section class="pyf-sec pyf-sec--main" aria-label="Visitas">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Visitas</span></div>
            @include('admin.logistics-v2.partials._kv', ['rows' => $stats])
            <p class="pyf-note">Cuenta una visita por sesión del navegador. No cuenta robots conocidos ni al personal con sesión del panel, y no guarda datos de quien visita.</p>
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

@push('styles')
    <link rel="stylesheet" href="{{ asset('vendor/quill/quill.snow.css') }}">
    <link rel="stylesheet" href="{{ $v('css/admin/sap/blog-v2.css') }}">
@endpush
@push('scripts')
    @unless ($ro)<script defer src="{{ asset('vendor/quill/quill.js') }}"></script>@endunless
    <script defer src="{{ $v('js/admin/sap/blog-delete.js') }}"></script>
    @unless ($ro)<script defer src="{{ $v('js/admin/sap/blog-ficha.js') }}"></script>@endunless
@endpush
