{{-- Reglas de Envío v2 · paneles de la ficha (Ecommerce-shipping-rules.dc.html). Variables de ShippingRulesV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $amount = fn ($n) => $n === null ? '' : ($ro ? '$' . number_format((float) $n, 2) : number_format((float) $n, 2, '.', ''));
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Alcance de la regla">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Alcance de la regla</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'scope_type', 'label' => 'Aplica a', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $scope, 'ro' => $ro,
                'options' => ['brand' => 'Marca · todos los productos de una marca', 'category' => 'Categoría · todos los productos de una categoría']])
            {{-- Solo se ve el campo que corresponde a «Aplica a» (shipping-rules-ficha.js). --}}
            <div data-scope-box="brand" style="display: {{ $scope === 'brand' ? 'contents' : 'none' }}">
                @include($F, ['fid' => 'brand_id', 'label' => 'Marca', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $r->brand_id, 'display' => $target, 'options' => $brands, 'ro' => $ro])
            </div>
            <div data-scope-box="category" style="display: {{ $scope === 'category' ? 'contents' : 'none' }}">
                @include($F, ['fid' => 'category_id', 'label' => 'Categoría', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $r->category_id, 'display' => $target, 'options' => $categories, 'ro' => $ro])
            </div>
        </div>
    </section>
    <section class="pyf-sec pyf-sec--main" aria-label="Costo">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Costo</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'shipping_cost', 'label' => 'Costo de envío (MXN)', 'tab' => 'general', 'inputmode' => 'decimal', 'maxlength' => 16, 'value' => $amount($r->shipping_cost), 'ro' => $ro, 'hint' => $ro ? '' : 'Vacío = sin cargo especial'])
            @include($F, ['fid' => 'free_shipping_threshold', 'label' => 'Envío gratis desde (MXN)', 'tab' => 'general', 'inputmode' => 'decimal', 'maxlength' => 16, 'value' => $amount($r->free_shipping_threshold), 'ro' => $ro, 'hint' => $ro ? '' : 'Vacío = sin umbral'])
            @include($F, ['fid' => 'quote_separately', 'label' => 'Envío se cotiza aparte', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $r->quote_separately, 'ro' => $ro,
                'onT' => 'Sí: se cotiza a la dirección del cliente después de la compra', 'offT' => 'No: cobra el costo fijo'])
        </div>
        <p class="pyf-note">Con «se cotiza aparte» se ignora el costo de envío; si la compra de esta marca/categoría llega a «Envío gratis desde», el envío es gratis. El umbral se compara con el subtotal (sin IVA) de solo los productos del carrito cubiertos por esta regla.</p>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Estado">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Estado</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Activa', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $r->is_active, 'ro' => $ro, 'onT' => 'Activa', 'offT' => 'Inactiva · no se aplica'])
        </div>
        <p class="pyf-note">Las reglas inactivas no se aplican al calcular el envío.</p>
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
    <script defer src="{{ asset('js/admin/sap/shipping-rules-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/shipping-rules-ficha.js')) }}"></script>
@endpush
