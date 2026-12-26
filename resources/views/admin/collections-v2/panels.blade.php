{{-- Colecciones v2 · paneles de la ficha (Ecommerce-collections.dc.html y -grupos). Variables de CollectionsV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $faqs = array_values((array) ($c->faqs ?? []));
    $Ficha = \App\Http\Controllers\Backend\CollectionsV2\FichaController::class;
    $matches = ['all' => 'Cumplir todas las condiciones', 'any' => 'Cumplir cualquiera de las condiciones'];
@endphp

@if ($oldLinks)
    <div class="pyf-band" role="status">
        <b>{{ $oldLinks['n'] }} {{ $oldLinks['n'] === 1 ? 'enlace del sitio sigue' : 'enlaces del sitio siguen' }} en /coleccion/{{ $oldLinks['old'] }}</b> <span>Ya redirige a la nueva URL; puedes cambiarlos de una vez.</span>
        <button type="button" class="lgx-btn" data-lgx-post="{{ $oldLinks['url'] }}" data-confirm-title="Actualizar enlaces" data-confirm="Los enlaces de menús, secciones y descripciones pasarán a /coleccion/{{ $c->slug }}." data-confirm-ok="Actualizar">Actualizar enlaces</button>
    </div>
@endif

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos de la colección">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos de la colección</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'name', 'label' => 'Nombre', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 150, 'value' => $c->name, 'ro' => $ro])
            @include($F, ['fid' => 'slug', 'label' => 'Slug (URL)', 'req' => true, 'mono' => true, 'tab' => 'general', 'maxlength' => 180, 'value' => $c->slug, 'ro' => $ro, 'hint' => $host . '/coleccion/' . ($c->slug ?: '…')])
            @include($F, ['fid' => 'sort_order', 'label' => 'Orden', 'req' => true, 'tab' => 'general', 'inputmode' => 'numeric', 'maxlength' => 5, 'value' => $c->sort_order, 'ro' => $ro])
            @include($F, ['fid' => 'type', 'label' => 'Tipo de colección', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $c->type, 'options' => ['manual' => 'Manual', 'automatic' => 'Automática'], 'ro' => $ro])
            @if ($supportsShow)
                @include($F, ['fid' => 'show_products', 'label' => 'Contenido de la página', 'type' => 'select', 'tab' => 'general', 'value' => $shows ? '1' : '0', 'options' => ['1' => 'Con productos', '0' => 'Solo texto (sin productos)'], 'ro' => $ro])
            @endif
            @include($F, ['fid' => 'description', 'label' => 'Descripción', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'general', 'value' => $c->description, 'ro' => $ro])
            @include($F, ['fid' => 'image_url', 'label' => 'URL de imagen', 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $c->image_url, 'ro' => $ro, 'gallery' => true])
            @include($F, ['fid' => 'image_alt', 'label' => 'ALT de la imagen principal', 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $c->image_alt, 'ro' => $ro, 'hint' => 'accesibilidad y SEO'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $c->is_active, 'ro' => $ro, 'onT' => 'Activa', 'offT' => 'Inactiva'])
        </div>
        <div class="lgx-img" data-img-preview="image_url" @if (! $c->image_url) hidden @endif><img src="{{ $c->image_url }}" alt="" loading="lazy"></div>
        <p class="pyf-note">«Solo texto» sirve para guías y artículos que no listan productos.</p>
    </section>
</div>

{{-- ===== Condiciones ===== --}}
@if (! $ro || $auto)
<div class="pyf-secs" data-sap-tab-panel="condiciones" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Condiciones de coincidencia">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Condiciones de coincidencia</span>
            @unless ($ro)<button type="button" class="lgx-btn" data-group-add>+ Agregar grupo</button>@endunless
        </div>
        @if ($ro)
            @forelse ($cond['groups'] as $i => $g)
                @if ($i)<div class="cox-join">{{ $cond['match_type'] === 'any' ? 'O' : 'Y' }}</div>@endif
                <div class="cox-group">
                    <div class="cox-group__h"><b>Grupo {{ $i + 1 }}</b><span>{{ $matches[$g['match']] }}</span></div>
                    <ul class="cox-read">@foreach ($g['rules'] as $r)<li>{{ $Ficha::ruleText($r, $colData) }}</li>@endforeach</ul>
                </div>
            @empty
                <p class="pyf-empty">Sin condiciones: entra todo el catálogo visible.</p>
            @endforelse
        @else
            <div class="pyf-fld is-full cox-box" data-fid="groups" data-tab="condiciones" data-label="Condiciones">
                <label class="cox-between" data-between hidden>Entre grupos
                    <select name="match_type" class="pyf-in" data-f4 aria-label="Entre grupos">
                        <option value="all" @selected($cond['match_type'] !== 'any')>Cumplir todos los grupos</option>
                        <option value="any" @selected($cond['match_type'] === 'any')>Cumplir cualquier grupo</option>
                    </select>
                </label>
                <div data-groups></div>
                <span class="pyf-fld__msg" role="alert" hidden></span>
            </div>
            <input type="hidden" name="conditions_touched" value="{{ $create ? 1 : 0 }}">
            @if ($copyFrom && $auto)
                @foreach (['include', 'exclude'] as $m)
                    @foreach ($colData[$m] as $id)<input type="hidden" name="{{ $m }}_ids[]" value="{{ $id }}">@endforeach
                @endforeach
            @endif
        @endif
        <p class="pyf-note">Campos: Etiqueta, Categoría, Marca y Precio. Solo el precio admite «mayor que» y «menor que».</p>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Resultado">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Resultado</span></div>
        <dl class="pyf-kv">
            <div class="pyf-kv__row"><dt>Productos que cumplen</dt><dd data-count>{{ $auto ? $prodCount : '—' }}</dd></div>
            <div class="pyf-kv__row"><dt>Incluidos a mano</dt><dd>{{ count($cond['include']) }}</dd></div>
            <div class="pyf-kv__row"><dt>Excluidos a mano</dt><dd>{{ count($cond['exclude']) }}</dd></div>
        </dl>
        <p class="pyf-note">Cuenta los productos activos y publicados. Incluir o excluir productos a mano se hace en el editor en vivo, en «Productos y tipo».</p>
    </section>
</div>
@endif

{{-- ===== Productos ===== --}}
@if (! $ro || $shows)
<div class="pyf-secs" data-sap-tab-panel="productos" hidden>
    @if (! $ro)
        <section class="pyf-sec pyf-sec--wide" aria-label="Productos de la colección" data-manual @if ($auto) hidden @endif>
            <div class="pyf-sec__h"><span class="pyf-sec__t">Productos de la colección</span><span class="pyf-sec__meta">Arrastra o usa las flechas para reordenar</span></div>
            <div class="cox-search">
                <input type="search" class="pyf-in" data-prod-search placeholder="+ Agregar producto: busca por nombre o SKU…" aria-label="Agregar producto" autocomplete="off">
                <div class="cox-results" data-prod-results role="listbox" hidden></div>
            </div>
            <ul class="lgx-list" data-prod-list></ul>
            <p class="pyf-empty" data-prod-empty hidden>Todavía no tiene productos.</p>
            <input type="hidden" name="products_touched" value="{{ $create ? 1 : 0 }}">
        </section>
    @endif
    @if (! $ro || $auto)
        <section class="pyf-sec pyf-sec--wide" aria-label="Productos que cumplen las condiciones" data-matching @unless ($auto) hidden @endunless>
            <div class="pyf-sec__h"><span class="pyf-sec__t">Productos que cumplen las condiciones</span><span class="pyf-sec__meta">{{ $ro ? 'Se actualiza solo' : 'Según lo guardado; se actualiza al guardar' }}{{ $auto && $prodCount > $shown ? ' · se muestran ' . $shown . ' de ' . $prodCount : '' }}</span></div>
            @include('admin.collections-v2._products', ['list' => $matching, 'empty' => $auto ? 'Ningún producto cumple las condiciones.' : 'Guarda la colección para ver sus productos.'])
        </section>
    @else
        <section class="pyf-sec pyf-sec--wide" aria-label="Productos de la colección">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Productos de la colección</span><span class="pyf-sec__meta">En el orden de la tienda</span></div>
            @include('admin.collections-v2._products', ['list' => $manual, 'empty' => 'Todavía no tiene productos.'])
        </section>
    @endif
</div>
@endif

{{-- ===== Bloques ===== --}}
<div class="pyf-secs" data-sap-tab-panel="bloques" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Bloques de la página">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Bloques de /coleccion/{{ $c->exists ? $c->slug : '…' }}</span>
            @if ($editorUrl)<a class="lgx-btn lgx-btn--pri" href="{{ $editorUrl }}" data-live-link>Ir a editor en vivo</a>
            @elseif ($create && $canEdit)<button type="button" class="lgx-btn lgx-btn--pri" data-live-create>Ir a editor en vivo</button>@endif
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
            <p class="pyf-empty">Todavía no tiene bloques: la página muestra solo {{ $shows ? 'sus productos' : 'su descripción' }}.</p>
        @endif
        <p class="pyf-note">{{ $create ? '«Ir a editor en vivo» guarda la colección como inactiva y abre el editor. Actívala cuando la página esté lista.' : 'Los bloques, su orden y su visibilidad se cambian en el editor en vivo. Además salen las secciones globales de «Inicio - Secciones › Páginas de colección».' }}</p>
    </section>
</div>

{{-- ===== SEO y FAQ ===== --}}
<div class="pyf-secs" data-sap-tab-panel="seo" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="SEO">
        <div class="pyf-sec__h"><span class="pyf-sec__t">SEO y redes</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'seo_title', 'label' => 'Título SEO', 'full' => true, 'tab' => 'seo', 'value' => $c->seo_title, 'ro' => $ro, 'hint' => mb_strlen((string) $c->seo_title) . ' / 160'])
            @include($F, ['fid' => 'seo_description', 'label' => 'Descripción SEO', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'seo', 'value' => $c->seo_description, 'ro' => $ro, 'hint' => mb_strlen((string) $c->seo_description) . ' / 500'])
            @include($F, ['fid' => 'og_image_url', 'label' => 'Imagen para redes (Open Graph)', 'full' => true, 'tab' => 'seo', 'maxlength' => 255, 'value' => $c->og_image_url, 'ro' => $ro, 'gallery' => true, 'hint' => $ro ? '' : '1200×630 recomendado'])
            @include($F, ['fid' => 'og_image_alt', 'label' => 'ALT de la imagen OG', 'full' => true, 'tab' => 'seo', 'maxlength' => 255, 'value' => $c->og_image_alt, 'ro' => $ro])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Vista previa en Google">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa en Google</span></div>
        @include('admin.logistics-v2.partials._google', ['url' => $host . ' › coleccion › ' . ($c->slug ?: '…'), 'title' => $c->seo_title ?: ($c->name ?: 'Nueva colección'), 'desc' => $c->seo_description ?: $c->description])
    </section>
    <section class="pyf-sec pyf-sec--wide" aria-label="Preguntas frecuentes">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Preguntas frecuentes (FAQ)</span><span class="pyf-sec__meta">Se ven en la página de la colección y en Google</span>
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

@unless ($ro)<script type="application/json" id="colData">{!! json_encode($colData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>@endunless

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/collections-v2.css') }}?v={{ @filemtime(public_path('css/admin/sap/collections-v2.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/catalog-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/catalog-ficha.js')) }}"></script>
    @unless ($ro)<script defer src="{{ asset('js/admin/sap/collections-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/collections-ficha.js')) }}"></script>@endunless
@endpush
