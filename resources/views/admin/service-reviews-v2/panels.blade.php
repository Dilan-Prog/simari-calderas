{{-- Reseñas de servicio v2 · paneles de la ficha (Ecommerce-service-pages--reviews.dc.html). Variables de ServiceReviewsV2\FichaController::render.
     $survey: viene de una encuesta, así que lo que escribió el cliente va de solo lectura también en Editar. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $js = 'js/admin/sap/service-reviews.js';
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos de la reseña">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos de la reseña</span>
            @if ($survey)<span class="pyf-sec__meta">Encuesta del cliente · solo lectura</span>@endif
        </div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'customer_name', 'label' => 'Cliente', 'req' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $r->customer_name, 'ro' => $ro, 'lock' => $survey])
            @include($F, ['fid' => 'customer_role', 'label' => 'Puesto', 'tab' => 'general', 'maxlength' => 255, 'value' => $r->customer_role, 'ro' => $ro, 'lock' => $survey])
            @include($F, ['fid' => 'customer_company', 'label' => 'Empresa', 'tab' => 'general', 'maxlength' => 255, 'value' => $r->customer_company, 'ro' => $ro, 'lock' => $survey])
            @include($F, ['fid' => 'rating', 'label' => 'Calificación', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $r->rating, 'ro' => $ro, 'lock' => $survey, 'options' => ['5' => '5 ★', '4' => '4 ★', '3' => '3 ★', '2' => '2 ★', '1' => '1 ★']])
            @include($F, ['fid' => 'customer_city', 'label' => 'Ciudad', 'tab' => 'general', 'maxlength' => 255, 'value' => $r->customer_city, 'ro' => $ro, 'lock' => $survey])
            @include($F, ['fid' => 'customer_state', 'label' => 'Estado', 'tab' => 'general', 'maxlength' => 255, 'value' => $r->customer_state, 'ro' => $ro, 'lock' => $survey])
            @include($F, ['fid' => 'review_date', 'label' => 'Fecha de la reseña', 'type' => 'date', 'tab' => 'general', 'value' => $r->review_date, 'ro' => $ro, 'lock' => $survey])
            @include($F, ['fid' => 'comment', 'label' => 'Comentario', 'type' => 'area', 'req' => true, 'full' => true, 'rows' => 4, 'tab' => 'general', 'value' => $r->comment, 'ro' => $ro, 'lock' => $survey, 'hint' => mb_strlen((string) $r->comment) . ' / ' . $max])
            @include($F, ['fid' => 'business_response', 'label' => 'Respuesta del negocio', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'general', 'maxlength' => 2000, 'value' => $r->business_response, 'ro' => $ro, 'lock' => $survey])
        </div>
        @if ($survey)
            <p class="pyf-note">Es la opinión que dejó el cliente en su encuesta: no se modifica. Aquí solo se elige en qué servicio aparece, en qué orden y si se muestra.@if ($ratingUrl) <a href="{{ $ratingUrl }}">Ver la opinión original</a>@endif</p>
        @endif
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Publicación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Publicación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'service_page_id', 'label' => 'Servicio', 'type' => 'select', 'full' => true, 'tab' => 'general', 'value' => $r->service_page_id, 'ro' => $ro, 'options' => $services])
            @include($F, ['fid' => 'sort_order', 'label' => 'Orden', 'full' => true, 'tab' => 'general', 'inputmode' => 'numeric', 'maxlength' => 6, 'value' => $create ? '' : $r->sort_order, 'ro' => $ro, 'hint' => $ro ? '' : 'Posición dentro del servicio. ' . ($create ? 'Vacío: al final' : 'Al cambiar de servicio se va al final')])
            @include($F, ['fid' => 'is_visible', 'label' => 'Visibilidad', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => $visible, 'ro' => $ro, 'onT' => 'Visible en la página', 'offT' => 'Oculta'])
            @include($F, ['fid' => 'is_verified', 'label' => 'Verificada', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $r->is_verified, 'ro' => $ro, 'lock' => $survey, 'onT' => 'Verificada', 'offT' => 'Captura manual'])
        </div>
        @unless ($ro)<p class="pyf-note">Sin servicio la reseña se guarda oculta: no hay página donde mostrarla.</p>@endunless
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

@if (! $ro && ! $survey)
    @push('scripts')
        <script defer src="{{ asset($js) }}?v={{ @filemtime(public_path($js)) }}"></script>
    @endpush
@endif
