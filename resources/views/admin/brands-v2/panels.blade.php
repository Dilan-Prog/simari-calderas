{{-- Marcas v2 · paneles de la ficha (Ecommerce-brands.dc.html). Variables de BrandsV2\FichaController::render. --}}
@php $F = 'admin.logistics-v2.partials._field'; @endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos de la marca">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos de la marca</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'name', 'label' => 'Nombre', 'req' => true, 'tab' => 'general', 'maxlength' => 120, 'value' => $b->name, 'ro' => $ro])
            @include($F, ['fid' => 'slug', 'label' => 'Slug', 'req' => true, 'mono' => true, 'tab' => 'general', 'maxlength' => 150, 'value' => $b->slug, 'ro' => $ro])
            @include($F, ['fid' => 'description', 'label' => 'Descripción', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'general', 'value' => $b->description, 'ro' => $ro])
            @include($F, ['fid' => 'redirect_url', 'label' => 'URL de redirección', 'full' => true, 'tab' => 'general', 'maxlength' => 500, 'value' => $b->redirect_url, 'ro' => $ro, 'hint' => $ro ? '' : '(opcional) https://… o /catalogo/mi-marca'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @if ($siteField)
                @include($F, ['fid' => 'show_on_site', 'label' => 'Mostrar en el sitio web', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => $site, 'ro' => $ro, 'onT' => 'Sí, mostrar', 'offT' => 'No, ocultar'])
            @endif
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $b->is_active, 'ro' => $ro, 'onT' => 'Activa', 'offT' => 'Inactiva'])
        </div>
        <p class="pyf-note">Ocultar en el sitio la quita de carruseles y filtros, pero sus productos se siguen vendiendo.</p>
    </section>
</div>

{{-- ===== Logotipo ===== --}}
<div class="pyf-secs" data-sap-tab-panel="logo" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Logotipo">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Logotipo</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'logo_url', 'label' => 'URL del logo', 'full' => true, 'tab' => 'logo', 'maxlength' => 255, 'value' => $b->logo_url, 'ro' => $ro, 'gallery' => true, 'hint' => $ro ? '' : 'Pega la dirección o elige de Galería'])
            @include($F, ['fid' => 'logo_alt', 'label' => 'ALT del logotipo', 'full' => true, 'tab' => 'logo', 'maxlength' => 255, 'value' => $b->logo_alt, 'ro' => $ro, 'hint' => $ro ? '' : 'Ej. Logotipo de Honeywell'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Vista previa">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa</span><span class="pyf-sec__meta">{{ $site && ($b->is_active || $create) ? 'En carrusel' : 'Oculto' }}</span></div>
        <div class="lgx-img" data-img-preview="logo_url" @if (! $b->logo_url) hidden @endif><img @if ($b->logo_url) src="{{ $b->logo_url }}" @endif alt=""></div>
        <p class="pyf-note"><b data-logo-name>{{ $b->name ?: 'Logo' }}</b><br><span data-logo-alt>{{ $b->logo_alt ? 'ALT: ' . $b->logo_alt : 'Sin ALT' }}</span></p>
    </section>
</div>

@unless ($create)
    {{-- ===== Productos ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="productos" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Productos de la marca">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Productos de {{ $b->name }}</span><span class="pyf-sec__meta">{{ $prodCount }} {{ $prodCount === 1 ? 'producto' : 'productos' }}{{ $prodCount > $products->count() ? ' · se muestran ' . $products->count() : '' }}</span></div>
            @if ($products->isEmpty())
                <p class="pyf-empty">Ningún producto es de esta marca.</p>
            @else
                <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                    <thead><tr><th>SKU</th><th>Producto</th><th>Categoría</th><th class="is-r">Precio</th><th>Estatus</th></tr></thead>
                    <tbody>
                        @foreach ($products as $p)
                            <tr><td class="pyf-mono">{{ $p['sku'] }}</td><td><a class="pyf-lnk" href="{{ $p['url'] }}">{{ $p['name'] }}</a></td><td>{{ $p['cat'] }}</td>
                                <td class="is-r">{{ $p['price'] }}</td><td><span class="pv-pill pv-pill--{{ $p['st'][1] }}">{{ $p['st'][0] }}</span></td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
            <p class="pyf-note">La marca se asigna en la ficha del producto. <a class="pyf-lnk" href="{{ route('admin.products-v2.index', ['brand_id' => $b->id]) }}">Ver en Productos →</a></p>
        </section>
    </div>
@endunless

{{-- ===== SEO ===== --}}
<div class="pyf-secs" data-sap-tab-panel="seo" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="SEO de la página de marca">
        <div class="pyf-sec__h"><span class="pyf-sec__t">SEO de la página de marca</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'seo_title', 'label' => 'Título SEO', 'full' => true, 'tab' => 'seo', 'value' => $b->seo_title, 'ro' => $ro, 'hint' => mb_strlen((string) $b->seo_title) . ' / 60'])
            @include($F, ['fid' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'seo', 'value' => $b->seo_description, 'ro' => $ro, 'hint' => mb_strlen((string) $b->seo_description) . ' / 160'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Vista previa en Google">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa en Google</span></div>
        @include('admin.logistics-v2.partials._google', ['url' => $host . ' › catalogo › ' . ($b->slug ?: '…'), 'title' => $b->seo_title ?: ($b->name ?: 'Nueva marca'), 'desc' => $b->seo_description ?: $b->description])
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

@push('scripts')
    <script defer src="{{ asset('js/admin/sap/catalog-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/catalog-ficha.js')) }}"></script>
@endpush
