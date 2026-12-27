{{-- Slides del slider v2 · paneles de la ficha (Ecommerce-home-sections--slides.dc.html). Variables de SlideFichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $img = (string) $s->getRawOriginal('image_url', $s->getAttributes()['image_url'] ?? '') !== '' ? $s->image_url : '';
@endphp
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Contenido del slide">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Contenido del slide</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'image_url', 'label' => 'URL de imagen', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $img, 'gallery' => true, 'hint' => $ro ? '' : 'o elige de Galería · medida recomendada 1920 × 640'])
            @include($F, ['fid' => 'title', 'label' => 'Título', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $s->title])
            @include($F, ['fid' => 'title_highlight', 'label' => 'Título resaltado', 'tab' => 'general', 'maxlength' => 120, 'value' => $s->title_highlight])
            @include($F, ['fid' => 'badge_text', 'label' => 'Badge', 'tab' => 'general', 'maxlength' => 120, 'value' => $s->badge_text, 'hint' => $ro ? '' : 'Ej: Nuevo, Temporada'])
            @include($F, ['fid' => 'description', 'label' => 'Descripción', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'general', 'value' => $s->description])
            @include($F, ['fid' => 'link_url', 'label' => 'URL de enlace', 'full' => true, 'mono' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $s->link_url, 'hint' => $ro ? '' : '/ruta-existente o https://…'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $s->is_active, 'onT' => 'Activo · en rotación', 'offT' => 'Inactivo · fuera de rotación'])
        </div>
        <div class="lgx-img" data-hs-preview="image_url" @if ($img === '') hidden @endif><img src="{{ $img }}" alt=""></div>
        <p class="pyf-note">El orden se cambia en la lista de slides. Hoy el slider del sitio muestra la imagen con su enlace; el título lo leen los lectores de pantalla y los demás textos se guardan pero no se pintan.</p>
        @unless ($section->is_active)<p class="pyf-note">La sección está inactiva: el slider no se ve en el sitio.</p>@endunless
    </section>
</div>
@unless ($create)
    <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Historial de cambios">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de cambios</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin cambios registrados en Auditoría.'])
        </section>
    </div>
@endunless
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/home-sections-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/home-sections-ficha.js')) }}"></script>
@endpush
