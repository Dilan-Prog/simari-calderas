@extends('admin.layouts.master')

{{-- Ficha de Métodos de Pago v2 (Ver / Editar / Crear), Ecommerce-payment-methods.dc.html. Las claves de cobro no se
     capturan aquí: viven en Integraciones. Lógica en public/js/admin/sap/payment-methods-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\PaymentMethodsV2\PaymentMethodsData as Data;

    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $name = (string) $method->name;
    $listUrl = route('admin.payment-methods-v2.index');
    $createUrl = route('admin.payment-methods-v2.create');
    $showUrl = $method->exists ? Data::showUrl($method->id) : null;
    $editUrl = $showUrl ? $showUrl . '/editar' : null;
    $title = $isCreate ? 'Nuevo método de pago' : ($isEdit ? 'Editar ' . $name : $name);

    $breadcrumb = [['label' => 'Ecommerce', 'url' => null], ['label' => 'Métodos de Pago', 'url' => $listUrl]];
    $breadcrumb[] = ['label' => $isCreate ? 'Nuevo' : $name, 'url' => $isEdit ? $showUrl : null];
    if ($isEdit) {
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    }

    $history = [
        ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
        ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
    ];
    $back = ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => $isEdit ? 'Atrás: regresa a la ficha' : 'Atrás: regresa a Métodos de Pago'];
    if ($editing) {
        $actions = array_values(array_filter([
            $back,
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'tooltip' => $isCreate ? 'Guardar método' : 'Guardar cambios'],
            $isCreate ? ['id' => 'save-new', 'label' => 'Guardar y crear otro', 'icon' => 'plus', 'group' => 2, 'shortcut' => 'Ctrl+Shift+S', 'tooltip' => 'Guarda y deja un formulario limpio para el siguiente'] : null,
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: salir sin guardar'],
            ...$history,
        ]));
    } else {
        $actions = [
            $back,
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'group' => 2, 'href' => $createUrl, 'permission' => ['payment-methods', 'create'], 'shortcut' => 'Ctrl+N', 'tooltip' => 'Nuevo método de pago'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $showUrl, 'tooltip' => 'Ver (solo lectura)'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $editUrl, 'permission' => ['payment-methods', 'edit'], 'shortcut' => 'Ctrl+E', 'tooltip' => 'Editar'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 2, 'href' => $createUrl . '?copiar=' . $method->id, 'permission' => ['payment-methods', 'create'], 'shortcut' => 'Ctrl+D', 'tooltip' => 'Copiar: nuevo método « (copia)», inactivo'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'danger' => true, 'permission' => ['payment-methods', 'delete'], 'shortcut' => 'Supr', 'tooltip' => 'Eliminar (revisa dónde se usa; ofrece Desactivar en su lugar)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
        ];
    }
    $config = [
        'id' => $method->id, 'mode' => $mode, 'types' => Data::TYPES, 'tones' => Data::TONES,
        'saveUrl' => $isCreate ? route('admin.payment-methods-v2.store') : route('admin.payment-methods-v2.update', $method->id),
        'showUrl' => $showUrl, 'listUrl' => $listUrl, 'createUrl' => $createUrl,
    ];
    $online = in_array($method->type, ['pasarela', 'digital'], true);
    $warnTone = Data::TONES['warn'][0];
    $field = 'admin.payment-methods-v2.ficha._field';
    $channels = $method->channels ?? [];
@endphp

@section('title', $title . ' · Métodos de Pago')

@push('styles')
    @foreach (['warehouses', 'integrations'] as $css)
        <link rel="stylesheet" href="{{ asset("css/admin/sap/{$css}.css") }}?v={{ @filemtime(public_path("css/admin/sap/{$css}.css")) }}">
    @endforeach
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ecommerce › Métodos de Pago"
            :back="$isEdit ? $showUrl : $listUrl" :up="$listUrl" :status="($editing ? ($isCreate ? 'Nuevo método: llena los campos con * y guarda' : 'Editando: ' . $name) : 'Ficha en modo ver: ' . $name)" status-tone="info"
            :classic-url="route('admin.payment-methods.index')" find-scope="campos del método">
    <x-slot:header>
        @include('admin.payment-methods-v2.ficha._header')
    </x-slot:header>

    <div class="pvf" data-mode="{{ $mode }}">
        <div class="pvf-main">
            @if ($isEdit)
                <div class="pvf-band" role="status"><b>Editando: {{ $name }}</b><span id="pmEditSub">Sin cambios todavía</span></div>
            @endif
            <div class="pvf-ok" role="status" id="pmOk" hidden><span class="pvf-ok__t" id="pmOkText"></span></div>
            <div class="pvf-err" role="alert" id="pmErr" hidden><span class="pvf-err__t" id="pmErrText"></span><button type="button" class="sbtn pvf-err__go" id="pmErrGo">Ir al error →</button></div>
            @if ($note)<p class="pvf-tabnote">{{ $note }}</p>@endif

            <form id="pmForm" class="pvf-form-root {{ $editing ? 'is-edit' : 'is-view' }}" novalidate onsubmit="return false" autocomplete="off">
                <div class="pvf-panel" data-sap-tab-panel="general" @if ($activeTab !== 'general') hidden @endif>
                    <div class="pvf-secs">
                        <section class="pvf-sec is-main">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Identificación</span></div>
                            <div class="pvf-form">
                                @include($field, ['k' => 'type', 'l' => 'Tipo de método', 'type' => 'select', 'req' => true, 'full' => true, 'options' => Data::TYPES, 'value' => $method->type])
                                @include($field, ['k' => 'name', 'l' => 'Nombre', 'req' => true, 'hint' => 'Ej: Transferencia BBVA', 'value' => $name])
                                @include($field, ['k' => 'sort_order', 'l' => 'Orden', 'num' => true, 'hint' => 'El menor sale primero', 'value' => $method->sort_order])
                                @include($field, ['k' => 'description', 'l' => 'Descripción', 'type' => 'area', 'full' => true, 'hint' => 'Hasta 140 caracteres', 'value' => $method->description])
                                @include($field, ['k' => 'logo_url', 'l' => 'URL del logo', 'full' => true, 'value' => $method->getRawOriginal('logo_url') ?? $method->getAttributes()['logo_url'] ?? ''])
                            </div>
                        </section>
                        <section class="pvf-sec is-side">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Estado</span></div>
                            <div class="pvf-form">
                                @include($field, ['k' => 'is_active', 'l' => 'Activo', 'type' => 'switch', 'full' => true, 'onT' => 'Activo', 'offT' => 'Inactivo', 'value' => $method->is_active])
                            </div>
                            @if ($method->exists)
                                <div class="lg-kv iv2-kv">
                                    <div class="lg-kv__row"><span class="lg-kv__k">En la tienda</span><span class="lg-kv__v" @if (in_array($shop[0], ['claves', 'sin-cobro'], true)) style="color: {{ $warnTone }}" @endif>{{ $shop[1] }}</span></div>
                                </div>
                                <div class="pvf-sec__note">{{ $shop[2] }}.@if ($shop[0] !== 'no' && ($rule = Data::amountRule($method))) {{ $rule }}.@endif</div>
                            @endif
                        </section>
                    </div>
                </div>

                <div class="pvf-panel" data-sap-tab-panel="detalle" @if ($activeTab !== 'detalle') hidden @endif>
                    <div class="pvf-secs">
                        <section class="pvf-sec is-main" data-for-type="transferencia" @if ($method->type !== 'transferencia') hidden @endif>
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Cuenta bancaria</span></div>
                            <div class="pvf-form">
                                @include($field, ['k' => 'bank_name', 'l' => 'Banco', 'hint' => 'Ej: BBVA', 'value' => $method->bank_name])
                                @include($field, ['k' => 'details.moneda', 'l' => 'Moneda', 'type' => 'select', 'req' => true, 'options' => ['MXN' => 'MXN', 'USD' => 'USD', 'EUR' => 'EUR'], 'value' => $d['moneda'] ?? 'MXN'])
                                @include($field, ['k' => 'clabe', 'l' => 'CLABE', 'mono' => true, 'num' => true, 'hint' => '18 dígitos', 'value' => $method->clabe])
                                @include($field, ['k' => 'account_number', 'l' => 'Número de cuenta', 'mono' => true, 'value' => $method->account_number])
                                @include($field, ['k' => 'beneficiary_name', 'l' => 'Beneficiario', 'full' => true, 'value' => $method->beneficiary_name])
                                @include($field, ['k' => 'details.swift_aba', 'l' => 'SWIFT / ABA', 'mono' => true, 'hint' => 'Solo pagos internacionales', 'value' => $d['swift_aba'] ?? ''])
                            </div>
                            <div class="pvf-sec__note">Captura Banco y CLABE, o al menos el número de cuenta.</div>
                        </section>
                        <section class="pvf-sec is-main" data-for-type="pasarela digital" @if (! $online) hidden @endif>
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Procesador</span></div>
                            <div class="pvf-form">
                                @include($field, ['k' => 'details.processor', 'l' => 'Procesador', 'type' => 'select', 'req' => true, 'full' => true, 'options' => ['' => 'Selecciona…'] + Data::PROCESSORS, 'value' => $d['processor'] ?? ''])
                                @include($field, ['k' => 'details.comision_percent', 'l' => 'Comisión (%)', 'num' => true, 'hint' => 'Ej: 3.6', 'value' => $d['comision_percent'] ?? ''])
                                @include($field, ['k' => 'details.comision_fija', 'l' => 'Comisión fija (MXN)', 'num' => true, 'hint' => 'Ej: 3.00', 'value' => $d['comision_fija'] ?? ''])
                                <div class="pvf-f is-full" role="group" aria-label="Meses sin intereses" data-field="details.msi">
                                    <span class="pvf-f__l"><span class="pvf-f__lt">Meses sin intereses</span></span>
                                    <div class="pm-msi">
                                        @foreach (Data::MSI as $n)
                                            <label><input type="checkbox" name="details.msi.{{ $n }}" @checked(in_array($n, array_map('intval', $d['msi'] ?? []), true)) @disabled(! $editing)> {{ $n }} meses</label>
                                        @endforeach
                                    </div>
                                </div>
                                @include($field, ['k' => 'details.captura_manual', 'l' => 'Autorizar y cobrar después', 'type' => 'switch', 'full' => true, 'value' => $d['captura_manual'] ?? false])
                            </div>
                            <div class="pvf-sec__note">La comisión se usa para calcular la utilidad del producto. Los meses que marques se anuncian en la tienda, solo en productos con «Acepta MSI»; marca los mismos que tengas activos en tu cuenta de Mercado Pago, porque es ahí donde se aplican. «Cobrar después» no cambia el cobro.</div>
                        </section>
                        <section class="pvf-sec is-side" data-for-type="pasarela digital" @if (! $online) hidden @endif>
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Claves de cobro</span></div>
                            <div class="lg-kv iv2-kv">
                                <div class="lg-kv__row"><span class="lg-kv__k">Mercado Pago</span><span class="lg-kv__v" style="color: {{ $mpReady ? Data::TONES['ok'][0] : $warnTone }}">{{ $mpReady ? 'Claves guardadas' : 'Faltan claves' }}</span></div>
                            </div>
                            <div class="pvf-sec__note">La tienda solo cobra en línea con Mercado Pago y sus claves se guardan en Integraciones.@if ($integrationsUrl) <a href="{{ $integrationsUrl }}">Abrir Integraciones</a>@endif</div>
                        </section>
                        <section class="pvf-sec is-main" data-for-type="referencia" @if ($method->type !== 'referencia') hidden @endif>
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Referencia</span></div>
                            <div class="pvf-form">
                                @include($field, ['k' => 'details.convenio', 'l' => 'Convenio', 'hint' => 'Ej: OXXO Pay · Conekta', 'value' => $d['convenio'] ?? ''])
                                @include($field, ['k' => 'details.vigencia', 'l' => 'Vigencia', 'type' => 'select', 'req' => true, 'options' => Data::VALIDITY, 'value' => $d['vigencia'] ?? '72h'])
                                @include($field, ['k' => 'details.instrucciones', 'l' => 'Instrucciones para el cliente', 'type' => 'area', 'full' => true, 'hint' => 'Hasta 500 caracteres', 'value' => $d['instrucciones'] ?? ''])
                            </div>
                        </section>
                        <section class="pvf-sec is-main" data-for-type="credito" @if ($method->type !== 'credito') hidden @endif>
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Crédito</span></div>
                            <div class="pvf-form">
                                @include($field, ['k' => 'details.plazo_credito', 'l' => 'Plazo de crédito', 'type' => 'select', 'req' => true, 'options' => Data::TERMS, 'value' => $d['plazo_credito'] ?? '30'])
                                @include($field, ['k' => 'details.linea_credito', 'l' => 'Línea de crédito máxima (MXN)', 'num' => true, 'value' => $d['linea_credito'] ?? ''])
                                @include($field, ['k' => 'details.requiere_aprobacion', 'l' => 'Requiere aprobación', 'type' => 'switch', 'full' => true, 'value' => $d['requiere_aprobacion'] ?? false])
                            </div>
                        </section>
                        <section class="pvf-sec is-main" data-for-type="otro" @if ($method->type !== 'otro') hidden @endif>
                            <div class="pvf-sec__empty">Este tipo no tiene más datos que configurar.</div>
                        </section>
                    </div>
                </div>

                <div class="pvf-panel" data-sap-tab-panel="disponibilidad" @if ($activeTab !== 'disponibilidad') hidden @endif>
                    <div class="pvf-secs">
                        <section class="pvf-sec is-main">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Canales donde está disponible</span></div>
                            <div class="pvf-form">
                                @foreach (Data::CHANNELS as $ck => $cl)
                                    @include($field, ['k' => 'channels.' . $ck, 'l' => $cl, 'type' => 'switch', 'value' => in_array($ck, $channels, true)])
                                @endforeach
                            </div>
                        </section>
                        <section class="pvf-sec is-main">
                            <div class="pvf-sec__head"><span class="pvf-sec__t">Reglas de disponibilidad</span></div>
                            <div class="pvf-form">
                                @include($field, ['k' => 'min_amount', 'l' => 'Monto mínimo (MXN)', 'num' => true, 'hint' => 'Vacío = sin mínimo', 'value' => $method->min_amount])
                                @include($field, ['k' => 'max_amount', 'l' => 'Monto máximo (MXN)', 'num' => true, 'hint' => 'Vacío = sin máximo', 'value' => $method->max_amount])
                                @include($field, ['k' => 'allows_invoicing', 'l' => 'Permite facturación CFDI', 'type' => 'switch', 'hint' => 'El cliente lo ve al pagar', 'value' => $method->allows_invoicing])
                            </div>
                            <div class="pvf-sec__note">La tienda solo muestra los métodos con «Tienda en línea», y al pagar compara los montos con el total del pedido (con IVA y envío).</div>
                        </section>
                    </div>
                </div>
            </form>

            <div class="pvf-panel" data-sap-tab-panel="historial" @if ($activeTab !== 'historial') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec is-main">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Historial</span></div>
                        @if ($historyItems)
                            <ol class="pvf-tl">
                                @foreach ($historyItems as $h)
                                    <li class="pvf-tl__item">
                                        <span class="pvf-tl__rail"><span class="pvf-tl__dot" style="background: {{ $loop->first ? '#f97316' : '#9ca3af' }}"></span>@if (! $loop->last)<span class="pvf-tl__line"></span>@endif</span>
                                        <span class="pvf-tl__body"><span class="pvf-tl__what">{{ $h['what'] }}</span><span class="pvf-tl__who">{{ $h['when_label'] }} · {{ $h['who'] }}</span></span>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <div class="pvf-sec__empty">Sin cambios registrados todavía.</div>
                        @endif
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-sap.page>
@include('admin.payment-methods-v2._tour')

@unless ($isCreate)
    @include('admin.payment-methods-v2._delete')
@endunless
<script>window.PAYMENT_METHOD_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/payment-methods-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/payment-methods-ficha.js')) }}"></script>
@endpush
