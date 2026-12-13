{{--
    Ficha de Clientes v2 › pestaña «Análisis químico» (solo lectura; no se captura aquí).
    Diseño: VentasCRM-clients.dc.html, sección «chart» (chN) + tabla «Últimos registros».
    Recibe $analysis (App\Services\Customers\ClientWaterAnalysisData::forCustomer) y $customer.
    Las gráficas las dibuja public/js/admin/sap/clients-analysis.js (SVG + divs, sin librería).
--}}
@php
    $analysis = is_array($analysis ?? null) ? $analysis : [];
    $aqCount = (int) ($analysis['count'] ?? 0);
    $aqTable = $analysis['table'] ?? [
        'id' => 'analisis-registros', 'title' => 'Últimos registros', 'meta' => 'Agua de caldera',
        'columns' => [['label' => 'FECHA', 'type' => 'date'], ['label' => 'REGISTRÓ']], 'rows' => [], 'footTotals' => false,
    ];
    $aqPayload = [
        'vars' => $analysis['vars'] ?? [],
        'records' => $analysis['records'] ?? [],
        'mainLabel' => $analysis['mainLabel'] ?? 'Agua de caldera',
        'defPeriod' => $analysis['defPeriod'] ?? '6m',
        'title' => 'Gráficas del análisis químico',
    ];
@endphp
<div class="cl-aq" data-cl-aq>
    @if ($aqCount > 0)
        <section class="cl-aq-sec" data-cl-aq-chart data-analysis="{{ json_encode($aqPayload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) }}">
            <div class="cl-aq-head">
                <span class="cl-aq-head__t">Gráficas del análisis químico</span>
                <span class="cl-aq-head__m"></span>
            </div>
            <div class="cl-aq-bar">
                <div class="cl-aq-views" role="tablist" aria-label="Vistas de Gráficas del análisis químico">
                    <button type="button" role="tab" class="cl-aq-view" data-aq-view="trend" aria-selected="true">Tendencia</button>
                    <button type="button" role="tab" class="cl-aq-view" data-aq-view="var" aria-selected="false">Variable</button>
                    <button type="button" role="tab" class="cl-aq-view" data-aq-view="dist" aria-selected="false">Distribución</button>
                </div>
                <div class="cl-aq-pers" role="group" aria-label="Periodo">
                    <span class="cl-aq-pers__l">Periodo</span>
                    <button type="button" class="cl-aq-per" data-aq-per="3m" aria-pressed="false">3 m</button>
                    <button type="button" class="cl-aq-per" data-aq-per="6m" aria-pressed="true">6 m</button>
                    <button type="button" class="cl-aq-per" data-aq-per="12m" aria-pressed="false">12 m</button>
                </div>
            </div>
            <div class="cl-aq-body" data-aq-body>
                <span class="cl-aq-range" data-aq-range></span>
                <div data-aq-view-body></div>
            </div>
        </section>
    @endif

    <div class="cl-aq-tbl">
        <x-sap.mini-table :table="$aqTable" />
        <div class="cl-aq-tnote" title="Los registros llegan desde los reportes de servicio y el monitoreo.">Los registros llegan desde los reportes de servicio y el monitoreo.</div>
    </div>
</div>

@pushOnce('styles', 'sap-minitable-css')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
@endPushOnce
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/clients-analysis.css') }}?v={{ @filemtime(public_path('css/admin/sap/clients-analysis.css')) }}">
@endpush
@pushOnce('scripts', 'sap-minitable-js')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
@endPushOnce
@push('scripts')
    <script src="{{ asset('js/admin/sap/clients-analysis.js') }}?v={{ @filemtime(public_path('js/admin/sap/clients-analysis.js')) }}"></script>
@endpush
