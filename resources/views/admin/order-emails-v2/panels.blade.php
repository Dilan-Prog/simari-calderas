{{-- Correos de pedidos v2 · paneles de la ficha (Ecommerce-orders--order-emails.dc.html). Variables de OrderEmailsV2\FichaController::render. --}}
@php $P = 'admin.logistics-v2.partials.'; $F = $P . '_field'; @endphp

{{-- ===== Contenido ===== --}}
<div class="pyf-secs" data-sap-tab-panel="contenido">
    <section class="pyf-sec pyf-sec--main" aria-label="Contenido del correo">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Contenido del correo</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'event_enabled', 'label' => 'Este correo', 'type' => 'switch', 'full' => true, 'tab' => 'contenido', 'value' => $e['enabled'], 'onT' => 'Encendido', 'offT' => 'Apagado'])
            @unless ($e['staff'])
                @include($F, ['fid' => 'subject', 'label' => 'Asunto', 'req' => true, 'full' => true, 'tab' => 'contenido', 'maxlength' => 200, 'value' => $e['subject']])
                @include($F, ['fid' => 'heading', 'label' => 'Título', 'req' => true, 'tab' => 'contenido', 'maxlength' => 150, 'value' => $e['heading']])
                @include($F, ['fid' => 'template', 'label' => 'Plantilla', 'type' => 'select', 'req' => true, 'tab' => 'contenido', 'options' => $templates, 'value' => $e['template']])
                @include($F, ['fid' => 'intro', 'label' => 'Mensaje', 'type' => 'area', 'req' => true, 'full' => true, 'rows' => 7, 'tab' => 'contenido', 'maxlength' => 3000, 'value' => $e['intro']])
            @endunless
        </div>
        @if ($e['staff'])
            <p class="pyf-note">El texto de este aviso es fijo: lleva el folio, el cliente, las partidas y el total. Lo que sí eliges es a quién llega, en «Ajustes generales».</p>
        @elseif (! $ro)
            <p class="pyf-note">Datos que se llenan solos. Clic para insertarlos donde está el cursor:</p>
            <div class="sto-tokens">@foreach ($tokens as $t => $d)<button type="button" data-oe-token="{{ $t }}" title="{{ $d }}">{{ $t }}</button>@endforeach</div>
        @endif
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Cuándo sale">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Cuándo sale</span></div>
        <p class="pyf-note">{{ $e['when'] }}</p>
        @include($P . '_kv', ['rows' => [
            ['Para', $e['staff'] ? $staffTo : 'El correo del cliente'], ['Sale de', $sender['address'] ?? '—'], ['Veces por orden', 'Una; reenviar es a mano'],
        ]])
    </section>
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
    <link rel="stylesheet" href="{{ asset('css/admin/sap/store-orders.css') }}?v={{ @filemtime(public_path('css/admin/sap/store-orders.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/order-emails.js') }}?v={{ @filemtime(public_path('js/admin/sap/order-emails.js')) }}"></script>
@endpush
