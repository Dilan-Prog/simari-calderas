@extends('admin.layouts.master')

{{-- Embudo de Venta · Crear v2 — nuevo chat o lead desde el Embudo. Porte de VentasCRM-sales-funnel.dc.html, pantalla
     «crear» (ficha en modo crear): barra Atrás · Guardar · Guardar y crear otra · Cancelar · Deshacer/Rehacer y en gris
     Copiar, Eliminar, Exportar, Importar, Imprimir; encabezado con AVANCE; pestañas Conversación, Ficha del lead,
     Negocio, Cotizaciones e Historial. Contrato: contratos-audiencias-config-embudo-sap.md (Round 2, CREA).
     Lógica (validar, guardar, deshacer, plantillas) en public/js/admin/sap/funnel-create.js. --}}
@php
    use Illuminate\Support\Facades\Route;

    $tabs = [
        'conversacion' => ['Conversación', 'msg'],
        'lead' => ['Ficha del lead', 'tag'],
        'negocio' => ['Negocio', 'flow'],
        'cotizaciones' => ['Cotizaciones', 'doc'],
        'historial' => ['Historial', 'history'],
    ];
    $activeTab = array_key_exists((string) request('tab'), $tabs) ? (string) request('tab') : 'conversacion';

    $stageOpts = [];
    foreach ($stages as $s) {
        $stageOpts[$s['id']] = $s['name'] . ' · ' . $s['prob'] . ' %' . ($multiPipeline ? ' — ' . $s['pipeline'] : '');
    }
    $agentOpts = ['' => 'Sin asignar'];
    foreach ($agents as $a) {
        $agentOpts[$a['id']] = $a['name'];
    }
    $acctOpts = [];
    foreach ($accounts as $a) {
        $acctOpts[$a['id']] = $a['name'] . ($a['phone'] ? ' (' . $a['phone'] . ')' : '') . ' · ' . $a['label'] . ($a['isQr'] && ! $a['canSend'] ? ' · desconectado' : '');
    }
    $acctOpts[''] = 'Sin chat · solo lead';
    $tplOpts = ['' => 'Elegir plantilla…'];
    foreach ($templates as $t) {
        $tplOpts[$t['name']] = $t['label'] ?: $t['name'];
    }

    $grey = fn ($id, $label, $icon, $group) => ['id' => $id, 'label' => $label, 'icon' => $icon, 'group' => $group, 'enabled' => false, 'tooltip' => $label . ': no aplica en Crear'];
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al tablero de Embudo de Venta', 'href' => $boardUrl],
        ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'tooltip' => 'Guardar conversación (revisa todas las pestañas)'],
        ['id' => 'save-new', 'label' => 'Guardar y crear otra', 'icon' => 'plus', 'group' => 2, 'shortcut' => 'Ctrl+Shift+S', 'tooltip' => 'Guarda y deja un formulario limpio para la siguiente'],
        ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: salir sin guardar'],
        ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
        ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false],
        $grey('copy', 'Copiar', 'copy', 4),
        $grey('delete', 'Eliminar', 'trash', 4),
        $grey('export', 'Exportar', 'export', 4),
        $grey('import', 'Importar', 'import', 4),
        $grey('print', 'Imprimir', 'printer', 4),
    ];
    $breadcrumb = [
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Embudo de Venta', 'url' => $boardUrl],
        ['label' => 'Nueva', 'url' => null],
    ];

    $config = [
        'values' => $values,
        'stages' => $stages,
        'accounts' => $accounts,
        'agents' => $agents,
        'templates' => $templates,
        'tabNames' => array_map(fn ($t) => $t[0], $tabs),
        'storeUrl' => route('admin.funnel-v2.store'),
        'createUrl' => request()->fullUrl(),
        'boardUrl' => $boardUrl,
    ];
@endphp

@section('title', 'Nueva conversación · Embudo de Venta')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/funnel-create.css') }}?v={{ @filemtime(public_path('css/admin/sap/funnel-create.css')) }}">
@endpush

@section('content')
<x-sap.page title="Nueva conversación" :breadcrumb="$breadcrumb" :actions="$actions" mode="crear" module="Ventas y CRM › Embudo de Venta"
            :back="$boardUrl" :up="$boardUrl" status="Nueva conversación: llena los campos obligatorios (*) y guarda" status-tone="info"
            :classic-url="route('admin.whatsapp-funnel.index')" find-scope="campos de la conversación">
    <x-slot:header>
        @include('admin.funnel-v2.create._header')
    </x-slot:header>

    <div class="fvc" id="fvcRoot" data-mode="crear">
        <div class="fvc-main">
            <div class="fvc-ok" role="status" id="fvcOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="fvc-ok__t" id="fvcOkText"></span>
                <button type="button" class="sbtn fvc-ok__ver" id="fvcOkVer" hidden>Ver ficha →</button>
                <button type="button" class="sbtn fvc-ok__otro" id="fvcOkOtro" hidden>Crear otra conversación</button>
            </div>
            <div class="fvc-err" role="alert" id="fvcErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="fvc-err__t" id="fvcErrText"></span>
                <button type="button" class="sbtn fvc-err__go" id="fvcErrGo">Ir al error →</button>
                <button type="button" class="sbtn fvc-err__next" id="fvcErrNext" hidden>Siguiente error</button>
            </div>

            <form id="fvcForm" class="fvc-form-root is-edit" novalidate onsubmit="return false" autocomplete="off">
                {{-- Conversación: «WhatsApp» (bitácora) y «Responder» (primer mensaje) --}}
                <div class="fvc-panel" data-sap-tab-panel="conversacion" @if ($activeTab !== 'conversacion') hidden @endif>
                    <div class="fvc-secs">
                        <section class="fvc-sec is-main">
                            <div class="fvc-sec__head"><span class="fvc-sec__t">WhatsApp</span><span class="fvc-sec__meta" id="fvcWinMeta"></span></div>
                            <div class="fvc-sec__empty">La conversación empieza cuando guardas: se envía el primer mensaje por la cuenta elegida en Negocio › Canal.</div>
                        </section>
                        <section class="fvc-sec is-side">
                            <div class="fvc-sec__head"><span class="fvc-sec__t">Responder</span></div>
                            <div class="fvc-form">
                                @include('admin.funnel-v2.create._field', ['k' => 'template', 'l' => 'Plantilla', 'type' => 'select', 'full' => true, 'hint' => 'aprobada en Meta', 'value' => $values['template'], 'options' => $tplOpts, 'hidden' => true])
                                <div class="fvc-f is-full" data-field="params" hidden>
                                    <span class="fvc-f__l"><span class="fvc-f__lt">Parámetros de la plantilla</span></span>
                                    <div class="fvc-params" id="fvcParams"></div>
                                    <p class="fvc-tplprev" id="fvcTplPreview">—</p>
                                    <span class="fvc-f__msg" id="msg-params" hidden></span>
                                </div>
                                @include('admin.funnel-v2.create._field', ['k' => 'msg', 'l' => 'Mensaje', 'type' => 'area', 'full' => true, 'hint' => 'primer mensaje del chat', 'value' => $values['msg']])
                            </div>
                            <p class="fvc-sec__note" id="fvcMsgNote">Con la ventana de 24 h cerrada solo se pueden enviar plantillas aprobadas.</p>
                        </section>
                    </div>
                </div>

                {{-- Ficha del lead --}}
                <div class="fvc-panel" data-sap-tab-panel="lead" @if ($activeTab !== 'lead') hidden @endif>
                    <div class="fvc-secs">
                        <section class="fvc-sec is-main">
                            <div class="fvc-sec__head"><span class="fvc-sec__t">Ficha del lead</span></div>
                            <div class="fvc-form">
                                @include('admin.funnel-v2.create._field', ['k' => 'name', 'l' => 'Nombre', 'req' => true, 'value' => $values['name']])
                                @include('admin.funnel-v2.create._field', ['k' => 'company', 'l' => 'Empresa', 'value' => $values['company']])
                                @include('admin.funnel-v2.create._field', ['k' => 'phone', 'l' => 'WhatsApp', 'req' => true, 'mono' => true, 'inputmode' => 'tel', 'value' => $values['phone']])
                                @include('admin.funnel-v2.create._field', ['k' => 'email', 'l' => 'Correo', 'inputmode' => 'email', 'value' => $values['email']])
                                @include('admin.funnel-v2.create._field', ['k' => 'product', 'l' => 'Producto de interés', 'full' => true, 'value' => $values['product']])
                            </div>
                            <p class="fvc-sec__note">Los mismos datos que la ficha en la Bandeja de leads.</p>
                        </section>
                    </div>
                </div>

                {{-- Negocio: «Etapa y valor» y «Próxima actividad» --}}
                <div class="fvc-panel" data-sap-tab-panel="negocio" @if ($activeTab !== 'negocio') hidden @endif>
                    <div class="fvc-secs">
                        <section class="fvc-sec is-main">
                            <div class="fvc-sec__head"><span class="fvc-sec__t">Etapa y valor</span></div>
                            <div class="fvc-form">
                                @include('admin.funnel-v2.create._field', ['k' => 'stage', 'l' => 'Etapa', 'type' => 'select', 'req' => true, 'value' => $values['stage'], 'options' => $stageOpts ?: ['' => 'Sin etapas: configura el Embudo de Venta']])
                                @include('admin.funnel-v2.create._field', ['k' => 'value', 'l' => 'Valor (MXN)', 'inputmode' => 'decimal', 'value' => $values['value']])
                                @include('admin.funnel-v2.create._field', ['k' => 'agent', 'l' => 'Agente', 'type' => 'select', 'value' => $values['agent'], 'options' => $agentOpts])
                                @include('admin.funnel-v2.create._field', ['k' => 'acct', 'l' => 'Canal (cuenta de WhatsApp)', 'type' => 'select', 'value' => $values['acct'], 'options' => $acctOpts])
                            </div>
                            @unless ($hasDealPipeline)
                                <p class="fvc-sec__note">No hay un embudo de Negocios con etapas: el producto y el valor no se guardan hasta que exista uno (Pipelines).</p>
                            @endunless
                        </section>
                        <section class="fvc-sec is-side">
                            <div class="fvc-sec__head"><span class="fvc-sec__t">Próxima actividad</span></div>
                            <div class="fvc-form">
                                @include('admin.funnel-v2.create._field', ['k' => 'next', 'l' => 'Actividad', 'full' => true, 'value' => $values['next']])
                                @include('admin.funnel-v2.create._field', ['k' => 'nextDate', 'l' => 'Fecha y hora', 'type' => 'datetime', 'full' => true, 'value' => $values['nextDate']])
                            </div>
                        </section>
                    </div>
                </div>
            </form>

            {{-- Cotizaciones del contacto --}}
            <div class="fvc-panel" data-sap-tab-panel="cotizaciones" @if ($activeTab !== 'cotizaciones') hidden @endif>
                <div class="fvc-secs">
                    <section class="fvc-sec is-main">
                        <div class="fvc-sec__head"><span class="fvc-sec__t">Cotizaciones del contacto</span>
                            @if ($canQuote)<button type="button" class="fvc-sec__act" disabled title="Guarda la conversación primero: la cotización necesita el contacto">+ Crear cotización</button>@endif
                        </div>
                        <table class="fvc-tbl">
                            <thead><tr><th scope="col">FOLIO</th><th scope="col">FECHA</th><th scope="col">ESTADO</th><th scope="col" class="is-right">TOTAL</th></tr></thead>
                        </table>
                        <div class="fvc-sec__empty">Guarda la conversación para ver sus cotizaciones.</div>
                    </section>
                </div>
            </div>

            {{-- Historial --}}
            <div class="fvc-panel" data-sap-tab-panel="historial" @if ($activeTab !== 'historial') hidden @endif>
                <div class="fvc-secs">
                    <section class="fvc-sec is-main">
                        <div class="fvc-sec__head"><span class="fvc-sec__t">Movimientos en el embudo</span></div>
                        <div class="fvc-sec__empty">El historial empieza cuando guardas: «Entró a la etapa» queda como primer movimiento.</div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-sap.page>

<script>window.FUNNEL_CREATE = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/funnel-create.js') }}?v={{ @filemtime(public_path('js/admin/sap/funnel-create.js')) }}"></script>
@endpush
