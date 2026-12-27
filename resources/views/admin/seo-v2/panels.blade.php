{{-- SEO Global · paneles de la ficha (Ecommerce-seo.dc.html). Variables de SeoV2\FichaController::page. Vacío = como está el sitio. --}}
@php
    use App\Support\Seo\GlobalSeo;
    $F = 'admin.logistics-v2.partials._field';
    $v = fn (string $k) => $s[$k] ?? '';
    $ver = fn (string $f) => asset($f) . '?v=' . @filemtime(public_path($f));
    $original = fn (string $k, string $text) => $ro && $v($k) === '' ? $text : $v($k);
    $sample = 'Calderas de vapor';
@endphp

{{-- ===== Metadatos ===== --}}
<div class="pyf-secs" data-sap-tab-panel="metadatos">
    <section class="pyf-sec pyf-sec--main" aria-label="Metadatos por defecto">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Metadatos por defecto</span><span class="pyf-sec__meta">Lo que dejes vacío se queda como está hoy en el sitio</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'title_template', 'label' => 'Plantilla de título', 'full' => true, 'mono' => true, 'tab' => 'metadatos', 'maxlength' => 120, 'ro' => $ro,
                'value' => $original('title_template', 'Sin plantilla: ' . $sample . ' — Equiterm Industries'), 'placeholder' => '{titulo} {sep} Equiterm Industries',
                'hint' => 'Usa {titulo} y {sep}; ej. {titulo} {sep} Equiterm Industries. Se aplica a los títulos que terminan con la marca; un título SEO escrito a mano sin la marca se respeta.'])
            @include($F, ['fid' => 'title_separator', 'label' => 'Separador', 'type' => 'select', 'tab' => 'metadatos', 'ro' => $ro, 'value' => $v('title_separator') ?: GlobalSeo::DEFAULT_SEPARATOR,
                'options' => ['—' => '— (el de hoy)', '|' => '|', '–' => '–', '·' => '·'], 'hint' => 'Es lo que sale en {sep}'])
            @include($F, ['fid' => 'canonical_domain', 'label' => 'Dominio canónico', 'mono' => true, 'tab' => 'metadatos', 'maxlength' => 200, 'ro' => $ro,
                'value' => $original('canonical_domain', 'El dominio de cada página'), 'placeholder' => 'https://' . GlobalSeo::SITE_HOST, 'hint' => 'https y sin ruta'])
            @unless ($ro)
                @include($F, ['fid' => 'canonical_confirm', 'label' => 'Confirmo que es otro dominio', 'type' => 'switch', 'full' => true, 'tab' => 'metadatos', 'value' => false,
                    'onT' => 'Sí, el canónico apunta a otro sitio a propósito', 'offT' => 'No', 'hint' => 'Solo hace falta si el dominio canónico no es el de este sitio'])
            @endunless
            @include($F, ['fid' => 'default_description', 'label' => 'Meta descripción de respaldo', 'type' => 'area', 'rows' => 3, 'full' => true, 'tab' => 'metadatos', 'ro' => $ro,
                'value' => $original('default_description', 'La descripción original del sitio'), 'hint' => mb_strlen($v('default_description')) . ' / 160 · se usa cuando la página no tiene una propia'])
            @include($F, ['fid' => 'og_image', 'label' => 'Imagen Open Graph por defecto', 'full' => true, 'tab' => 'metadatos', 'maxlength' => 500, 'ro' => $ro, 'gallery' => true,
                'value' => $original('og_image', 'La original del sitio (/' . GlobalSeo::DEFAULT_OG_IMAGE . ')'), 'hint' => '1200 × 630 px · se usa al compartir páginas sin imagen propia'])
        </div>
        @if (GlobalSeo::ogImage() !== '')
            <div class="lgx-img"><img src="{{ GlobalSeo::ogImage() }}" alt="Imagen Open Graph por defecto"></div>
        @endif
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Vista previa en Google">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa en Google</span></div>
        @include('admin.logistics-v2.partials._google', ['url' => $host, 'title' => GlobalSeo::title($sample . ' — Equiterm Industries'), 'desc' => $v('default_description') ?: 'La descripción original del sitio'])
    </section>
</div>

{{-- ===== Indexación ===== --}}
<div class="pyf-secs" data-sap-tab-panel="indexacion" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="robots.txt">
        <div class="pyf-sec__h"><span class="pyf-sec__t">robots.txt</span><a class="lgx-btn" href="{{ url('/robots.txt') }}" target="_blank" rel="noopener">Ver robots.txt publicado ↗</a></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'robots_txt', 'label' => 'Contenido de robots.txt', 'type' => 'area', 'rows' => 12, 'full' => true, 'tab' => 'indexacion', 'value' => $robots, 'ro' => $ro,
                'hint' => $v('robots_txt') === '' ? 'Es el original del sitio' : 'Si lo dejas vacío vuelve el original del sitio'])
            @include($F, ['fid' => 'noindex_filters', 'label' => 'No indexar URLs con filtros', 'type' => 'switch', 'full' => true, 'tab' => 'indexacion', 'value' => GlobalSeo::noindexFilters(), 'ro' => $ro,
                'onT' => 'noindex en /catalogo?…', 'offT' => 'Se indexan', 'hint' => 'Las búsquedas (?q=) nunca se indexan'])
        </div>
        <p class="pyf-note" data-seo-robots="{{ url('/robots.txt') }}" data-expected="{{ $robots }}" role="status">Comprobando el archivo publicado…</p>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Sitemaps">
        <x-sap.mini-table :table="[
            'id' => 'sitemaps', 'title' => 'Sitemaps', 'meta' => number_format(array_sum(array_column($sitemap, 1))) . ' URLs en total', 'openLabel' => 'el sitemap',
            'columns' => [['label' => 'Sitemap'], ['label' => 'Contenido'], ['label' => 'URLs', 'right' => true]],
            'rows' => array_map(fn ($r) => ['url' => url('/sitemap.xml'), 'cells' => [['v' => '/sitemap.xml', 'mono' => true], $r[0], ['v' => number_format($r[1]), 'n' => $r[1]]]], $sitemap),
        ]" />
        <p class="pyf-note">El sitio publica un solo sitemap, que se arma al momento con lo que está activo. Los envíos a Google se consultan en Search Console.</p>
    </section>
</div>

{{-- ===== Redirecciones ===== --}}
<div class="pyf-secs" data-sap-tab-panel="redirecciones" hidden>
    @if (! $ro && $canCreateRedirect)
        <section class="pyf-sec pyf-sec--wide" aria-label="Nueva redirección 301">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Nueva redirección 301</span><span class="pyf-sec__meta">Opcional: se crea al guardar</span></div>
            <div class="pyf-grid">
                @include($F, ['fid' => 'old_path', 'label' => 'URL de origen', 'mono' => true, 'tab' => 'redirecciones', 'maxlength' => 500, 'hint' => 'Empieza con /', 'placeholder' => '/producto/slug-anterior'])
                @include($F, ['fid' => 'new_path', 'label' => 'URL de destino', 'mono' => true, 'tab' => 'redirecciones', 'maxlength' => 500, 'hint' => 'Empieza con / o https://', 'placeholder' => '/producto/slug-nuevo'])
            </div>
        </section>
    @endif
    <section class="pyf-sec pyf-sec--wide" aria-label="Redirecciones activas">
        @if ($redirects === null)
            <p class="pyf-note">Hay {{ number_format($redirectTotal) }} redirecciones activas. Para verlas necesitas permiso de Productos.</p>
        @else
            <x-sap.mini-table :table="[
                'id' => 'redirecciones', 'title' => 'Redirecciones activas', 'openLabel' => 'la redirección',
                'meta' => $redirectTotal > $redirects->count() ? 'Las ' . $redirects->count() . ' más recientes de ' . number_format($redirectTotal) : 'Incluye las creadas al cambiar un slug',
                'columns' => [['label' => 'Origen'], ['label' => 'Destino'], ['label' => 'Código'], ['label' => 'Actualizada', 'type' => 'date']],
                'rows' => $redirects->map(fn ($r) => ['url' => route('admin.redirects-v2.show', $r->id), 'cells' => [
                    ['v' => $r->old_path, 'mono' => true], ['v' => $r->new_path, 'mono' => false], ['v' => (string) $r->status_code, 'chip' => (int) $r->status_code === 302 ? 'warn' : 'ok'],
                    ['v' => \App\Support\SapDate::dt($r->updated_at) ?: '—', 'sort' => (string) $r->updated_at],
                ]])->all(),
                'action' => ['label' => 'Abrir Redirecciones', 'url' => route('admin.redirects-v2.index')],
            ]" />
        @endif
    </section>
</div>

{{-- ===== Datos estructurados ===== --}}
<div class="pyf-secs" data-sap-tab-panel="schema" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Organization / LocalBusiness">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Organization / LocalBusiness</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'org_legal_name', 'label' => 'Razón social', 'full' => true, 'tab' => 'schema', 'maxlength' => 200, 'value' => $v('org_legal_name') ?: GlobalSeo::DEFAULT_LEGAL_NAME, 'ro' => $ro])
            @include($F, ['fid' => 'org_phone', 'label' => 'Teléfono', 'tab' => 'schema', 'maxlength' => 40, 'inputmode' => 'tel', 'value' => $v('org_phone'), 'ro' => $ro])
            @include($F, ['fid' => 'org_address', 'label' => 'Dirección', 'full' => true, 'tab' => 'schema', 'maxlength' => 300, 'value' => $v('org_address'), 'ro' => $ro, 'hint' => 'Calle y número, colonia, C.P., ciudad y estado'])
            @include($F, ['fid' => 'org_publish_contact', 'label' => 'Publicar teléfono y dirección', 'type' => 'switch', 'full' => true, 'tab' => 'schema', 'value' => $v('org_publish_contact') === '1', 'ro' => $ro,
                'onT' => 'Se publican en el sitio', 'offT' => 'No se publican'])
        </div>
        <p class="pyf-note"><b>Antes de activarlo:</b> el negocio pidió no publicar teléfono ni dirección en el sitio por llamadas de extorsión. Apagado, estos datos solo se guardan aquí. Encendido, quedan en el código de todas las páginas, donde cualquiera puede leerlos; con los dos datos el tipo pasa de Organization a LocalBusiness.</p>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Tipos que ya genera cada página">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Tipos que ya genera el sitio</span></div>
        <p class="pyf-note"><b>Todas las páginas:</b> {{ GlobalSeo::head(app('view'))->orgType() }}, WebSite</p>
        <p class="pyf-note"><b>Según la página:</b> Product, BreadcrumbList, FAQPage, CollectionPage, Service y Article</p>
        <p class="pyf-note"><a class="pyf-lnk" href="{{ \App\Http\Controllers\Backend\SeoV2\SeoItems::richResultsUrl() }}" target="_blank" rel="noopener">Probar en Google (Rich Results) ↗</a></p>
    </section>
</div>

{{-- ===== Verificación ===== --}}
<div class="pyf-secs" data-sap-tab-panel="verificacion" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Códigos de verificación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Códigos de verificación</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'google_verification', 'label' => 'Google Search Console', 'full' => true, 'mono' => true, 'tab' => 'verificacion', 'maxlength' => 400, 'ro' => $ro,
                'value' => $original('google_verification', GlobalSeo::BUILT_IN_GOOGLE), 'hint' => 'Contenido de la meta google-site-verification, o la etiqueta completa'])
            @include($F, ['fid' => 'bing_verification', 'label' => 'Bing Webmaster Tools', 'full' => true, 'mono' => true, 'tab' => 'verificacion', 'maxlength' => 400, 'ro' => $ro,
                'value' => $v('bing_verification'), 'hint' => 'Contenido de la meta msvalidate.01, o la etiqueta completa'])
        </div>
        <p class="pyf-note">El sitio ya trae un código de Google (<code>{{ GlobalSeo::BUILT_IN_GOOGLE }}</code>) y se conserva siempre para no perder esa verificación; el que escribas aquí se agrega.</p>
    </section>
</div>

{{-- ===== Historial ===== --}}
<div class="pyf-secs" data-sap-tab-panel="historial" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Historial de cambios">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de cambios</span><span class="pyf-sec__meta">Todos los ajustes · últimos 100</span></div>
        @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin cambios todavía.'])
    </section>
</div>

@push('styles')
    <style>#fld-robots_txt { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; min-height: 220px; }</style>
    <link rel="stylesheet" href="{{ $ver('css/admin/sap/sap-minitable.css') }}">
@endpush
@push('scripts')
    <script src="{{ $ver('js/admin/sap/sap-minitable.js') }}"></script>
    <script src="{{ $ver('js/admin/sap/seo-ficha.js') }}"></script>
@endpush
