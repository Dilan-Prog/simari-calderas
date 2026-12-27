{{-- Correos de pedidos v2 · paneles de la ficha (Ecommerce-orders--order-emails.dc.html). Variables de OrderEmailsV2\FichaController::render. --}}
@php $P = 'admin.logistics-v2.partials.'; $F = $P . '_field'; @endphp

{{-- ===== Contenido ===== --}}
<div class="{{ $e['staff'] ? 'pyf-secs' : 'etl-cols' }}" data-sap-tab-panel="contenido">
    <div class="etl-col {{ $e['staff'] ? 'pyf-sec--main' : '' }}">
        <section class="pyf-sec" aria-label="Cuándo sale">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Cuándo sale</span></div>
            <div class="pyf-grid">
                @include($F, ['fid' => 'event_enabled', 'label' => 'Este correo', 'type' => 'switch', 'full' => true, 'tab' => 'contenido', 'value' => $e['enabled'], 'onT' => 'Encendido', 'offT' => 'Apagado'])
            </div>
            <p class="pyf-note">{{ $e['when'] }}</p>
            @include($P . '_kv', ['rows' => [
                ['Para', $e['staff'] ? $staffTo : 'El correo del cliente'], ['Sale de', $sender['address'] ?? '—'], ['Veces por orden', 'Una; reenviar es a mano'],
            ]])
            @if ($e['staff'])
                <p class="pyf-note">El texto de este aviso es fijo: lleva el folio, el cliente, las partidas y el total. Lo que sí eliges es a quién llega, en «Ajustes generales».</p>
            @endif
        </section>
        @unless ($e['staff'])
            <section class="pyf-sec" aria-label="Elige la plantilla">
                <div class="pyf-sec__h"><span class="pyf-sec__t">1. Elige la plantilla</span>@if ($manage)<a class="pyf-lnk pyf-sec__meta" href="{{ route('admin.email-templates-v2.index', ['use' => 'pedido']) }}">Abrir Plantillas de correo</a>@endif</div>
                <div class="pyf-grid">
                    @include($F, ['fid' => 'template', 'label' => 'Plantilla', 'type' => 'select', 'req' => true, 'full' => true, 'tab' => 'contenido', 'options' => $templates, 'value' => $e['template']])
                </div>
                @unless ($ro)
                    <div class="etl" role="radiogroup" aria-label="Plantillas de pedido" data-etl="template">
                        <div class="etl__h"><span>DISEÑOS DE LA TIENDA Y PLANTILLAS</span><span>ESTADO</span></div>
                        @foreach ($templates as $k => $n)
                            <button type="button" role="radio" aria-checked="{{ $k === $e['template'] ? 'true' : 'false' }}" data-value="{{ $k }}"><b>{{ $n }}</b><small class="{{ $k === $e['template'] ? 'is-ok' : '' }}">{{ $k === $e['template'] ? 'En uso' : (str_starts_with($k, 'tpl:') ? 'Disponible' : 'Diseño de la tienda') }}</small></button>
                        @endforeach
                    </div>
                @endunless
            </section>
            <section class="pyf-sec" aria-label="Ajusta los textos">
                <div class="pyf-sec__h"><span class="pyf-sec__t">2. Ajusta los textos</span></div>
                <p class="pyf-note">Cambian solo en este correo automático. Las variables las llena el sistema con cada pedido.</p>
                <div class="pyf-grid">
                    @include($F, ['fid' => 'subject', 'label' => 'Asunto', 'req' => true, 'full' => true, 'tab' => 'contenido', 'maxlength' => 200, 'value' => $e['subject']])
                    @include($F, ['fid' => 'heading', 'label' => 'Título', 'req' => true, 'full' => true, 'tab' => 'contenido', 'maxlength' => 150, 'value' => $e['heading']])
                    @include($F, ['fid' => 'intro', 'label' => 'Mensaje', 'type' => 'area', 'req' => true, 'full' => true, 'rows' => 5, 'tab' => 'contenido', 'maxlength' => 3000, 'value' => $e['intro']])
                </div>
                @unless ($ro)
                    <p class="pyf-note">Variables: clic para agregarla donde está el cursor</p>
                    <div class="sto-tokens">@foreach ($tokens as $t => $d)<button type="button" data-oe-token="{{ $t }}" title="{{ $d }}">{{ $t }}</button>@endforeach</div>
                @endunless
                <p class="pyf-note" data-oe-footnote hidden>Esta plantilla lleva su propio pie: el de «Ajustes generales» solo sale en los diseños de la tienda.</p>
            </section>
        @endunless
    </div>
    @unless ($e['staff'])
        <section class="pyf-sec etl-prev" aria-label="Vista previa">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa</span><span class="pyf-sec__meta">Con un pedido de ejemplo</span></div>
            <div class="etl-meta"><b>Asunto:</b> <span data-oe-subject></span></div>
            <iframe class="etl-view" title="Vista previa del correo" sandbox="" data-oe-view></iframe>
        </section>
    @endunless
</div>

{{-- ===== Ajustes generales ===== --}}
<div class="pyf-secs" data-sap-tab-panel="ajustes" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Correos al cliente">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Correos al cliente</span><span class="pyf-sec__meta">Igual para todos</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'all_enabled', 'label' => 'Correos al cliente', 'type' => 'switch', 'full' => true, 'tab' => 'ajustes', 'value' => $allEnabled, 'onT' => 'Encendidos', 'offT' => 'Todos apagados'])
            @include($F, ['fid' => 'copy_to', 'label' => 'Copia oculta para', 'full' => true, 'tab' => 'ajustes', 'maxlength' => 500, 'value' => $copyTo, 'hint' => $ro ? '' : 'Opcional; separa varios con coma. El cliente no la ve.'])
            @include($F, ['fid' => 'footer', 'label' => 'Pie del correo', 'type' => 'area', 'full' => true, 'rows' => 3, 'tab' => 'ajustes', 'maxlength' => 2000, 'value' => $footer])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Aviso interno">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Aviso interno</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'staff_to', 'label' => 'Destinos', 'full' => true, 'tab' => 'ajustes', 'maxlength' => 500, 'value' => $staffTo, 'hint' => $ro ? '' : 'Separa varios con coma. Vacío: el correo de administración.'])
        </div>
        <p class="pyf-note">Se enciende o se apaga en «Aviso interno de pedido nuevo».</p>
    </section>
</div>

{{-- ===== Registro ===== --}}
<div class="pyf-secs" data-sap-tab-panel="registro" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Registro de envíos">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Registro de envíos</span><span class="pyf-sec__meta">Los últimos 40</span></div>
        @include('admin.order-emails-v2._log', ['withOrder' => true, 'canResend' => $ro && $canEdit])
    </section>
</div>

@if ($ro && $canEdit)
    {{-- ===== Prueba ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="prueba" hidden>
        <section class="pyf-sec pyf-sec--main" aria-label="Enviar prueba">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Enviar prueba</span></div>
            <div class="pyf-grid">
                @include($F, ['fid' => 'to', 'label' => 'Mandar a', 'tab' => 'prueba', 'ro' => false, 'maxlength' => 190, 'inputmode' => 'email', 'value' => auth()->user()?->email])
            </div>
            <p class="pyf-note">Sale con un pedido de ejemplo y «[PRUEBA]» en el asunto, con lo que está guardado.{{ ! $e['staff'] && $copyTo !== '' ? ' También llega a la copia oculta.' : '' }}</p>
            <div class="lgx-actrow"><button type="button" class="lgx-btn lgx-btn--pri" data-oe-test>Enviar prueba</button></div>
        </section>
    </div>
@endif

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/email-templates.css') }}?v={{ @filemtime(public_path('css/admin/sap/email-templates.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/store-orders.css') }}?v={{ @filemtime(public_path('css/admin/sap/store-orders.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/email-picker.js') }}?v={{ @filemtime(public_path('js/admin/sap/email-picker.js')) }}"></script>
    <script defer src="{{ asset('js/admin/sap/order-emails.js') }}?v={{ @filemtime(public_path('js/admin/sap/order-emails.js')) }}"></script>
@endpush
