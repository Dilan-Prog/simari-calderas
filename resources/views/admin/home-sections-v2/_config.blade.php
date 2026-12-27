{{-- Un bloque por tipo real de sección. En Crear / Editar van todos y se ve el del tipo elegido; en Ver, solo el suyo. --}}
@php
    $T = \App\Http\Controllers\Backend\HomeSectionsV2\Sections::TYPES;
    $blocks = $ro ? [$s->type] : array_keys($T);
    $L = 'admin.home-sections-v2.';
@endphp
@foreach ($blocks as $t)
    @continue($t === 'hero_slider')
    @php $w = $t === $s->type ? $v : []; @endphp
    <div data-hs-config="{{ $t }}" @if ($t !== $s->type) hidden @endif>
        <div class="pyf-sec__h"><span class="pyf-sec__t">Configuración de «{{ $T[$t] ?? $t }}»</span></div>
        @switch($t)
            @case('product_carousel')
                <div class="pyf-grid">
                    @include($L . '_source', ['p' => ''])
                    <div class="hsx-when is-full" data-hs-pages="product_template product_custom" @unless (in_array($s->page, ['product_template', 'product_custom'], true) || ! empty($w['eyebrow'])) hidden @endunless>
                        @include($F, ['fid' => 'eyebrow', 'label' => 'Etiqueta superior', 'full' => true, 'tab' => 'config', 'maxlength' => 80, 'value' => $w['eyebrow'] ?? null, 'hint' => 'Texto chico sobre el título. Solo se ve cuando la sección va en la barra lateral. Ej: CONTROLADORES DC1010'])
                    </div>
                </div>
                @break
            @case('product_carousel_banner')
                <div class="pyf-grid">@include($L . '_banner', ['p' => 'pcb_banner_'])</div>
                <div class="hsx-sub">Productos del carrusel</div>
                <div class="pyf-grid">@include($L . '_source', ['p' => 'pcb_'])</div>
                @break
            @case('banner')
                <div class="pyf-grid">@include($L . '_banner', ['p' => 'banner_'])</div>
                @break
            @case('dual_banner')
                <div class="hsx-sub">Banner izquierdo</div>
                <div class="pyf-grid">@include($L . '_banner', ['p' => 'left_'])</div>
                <div class="hsx-sub">Banner derecho</div>
                <div class="pyf-grid">@include($L . '_banner', ['p' => 'right_'])</div>
                @break
            @case('card_carousel')
                <div class="pyf-fld is-full hsx-cards" data-fid="card_items" data-tab="config" data-label="Fichas">
                    <div data-hs-cards data-max="12">
                        @foreach ($w['card_items'] ?? [] as $i => $c)
                            @include($L . '_card', ['i' => $i, 'c' => $c])
                        @endforeach
                    </div>
                    <span class="pyf-fld__msg" role="alert" hidden></span>
                    @unless ($ro)<button type="button" class="lgx-btn" data-hs-card-add>+ Agregar ficha</button>@endunless
                </div>
                <p class="pyf-note">Máximo 12 fichas, solo en la barra lateral. En el sitio sale cada ficha que tenga imagen y texto.</p>
                @break
            @case('category_grid')
                <div class="pyf-grid">
                    @include($L . '_picked', ['name' => 'category_ids', 'label' => 'Categorías a mostrar', 'kind' => 'categories', 'rows' => $t === $s->type ? $picked['category_ids'] : [], 'options' => $opts['categories'], 'empty' => 'Sin elegir: salen todas las categorías principales activas.'])
                </div>
                <p class="pyf-note">Salen en este orden. Una categoría inactiva no se muestra.</p>
                @break
            @case('brand_carousel')
                <p class="pyf-empty">No lleva configuración: muestra todas las marcas activas con «Mostrar en sitio web» ({{ \App\Models\Brand::visibleOnSite()->count() }} hoy).</p>
                @break
            @case('html_block')
                <div class="pyf-grid">
                    @include($F, ['fid' => 'html', 'label' => 'Contenido HTML', 'type' => 'area', 'full' => true, 'rows' => 14, 'tab' => 'config', 'value' => $w['html'] ?? null, 'hint' => 'Se publica tal cual en el sitio'])
                </div>
                @break
            @case('faq')
                <div class="pyf-grid">
                    @include($F, ['fid' => 'faq_description', 'label' => 'Texto descriptivo', 'type' => 'area', 'full' => true, 'rows' => 4, 'tab' => 'config', 'value' => $w['faq_description'] ?? null, 'hint' => '(opcional) Aparece bajo el título'])
                </div>
                <p class="pyf-note">Las preguntas y respuestas son las de cada producto o colección: se editan en su ficha.</p>
                @break
            @case('pool_calculator')
                <div class="pyf-grid">@include($L . '_source', ['p' => 'pc_'])</div>
                @break
            @default
                <p class="pyf-empty">Este tipo no se puede configurar desde aquí.</p>
        @endswitch
    </div>
@endforeach
