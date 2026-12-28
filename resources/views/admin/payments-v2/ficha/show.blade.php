@extends('admin.layouts.master')

{{-- Pagos v2 · Ficha (Crear / Ver). Porte de la ficha de Finanzas-payments.dc.html (M.head, M.tabs, M.form, M.validate).
     El diseño no tiene Editar: un pago se aplica (pestaña Aplicación), se concilia (Conciliación) o se cancela.
     Reutiliza los estilos y los campos de la ficha de Cuentas por pagar (pyf-*, _field, _kv). --}}
@php
    $p = $payment;
    $isCreate = $mode === 'crear';
    $ro = ! $isCreate;
    $pid = $p->id;
    $in = $p->direction !== 'out';
    $user = auth()->user();
    $can = fn ($m, $a) => $user && $user->hasPermission($m, $a);
    $canEdit = $can('payments', 'edit');
    $canFiles = \App\Services\Finance\FinanceAttachmentService::can($user, 'payment', 'edit');
    $cancelled = $p->status === 'cancelado';
    $reconciled = $p->status === 'conciliado';
    $cur = $p->currency ?: 'MXN';

    $indexUrl = route('admin.payments-v2.index');
    $showUrl = $pid ? route('admin.payments-v2.show', $pid) : null;
    $createUrl = route('admin.payments-v2.create');

    $title = $isCreate ? 'Registrar pago' : ($in ? 'Cobro ' : 'Pago ') . $p->number;
    $breadcrumb = [['label' => 'Finanzas', 'url' => null], ['label' => 'Pagos', 'url' => $indexUrl], ['label' => $isCreate ? 'Nuevo' : $p->number, 'url' => null]];

    $canApply = ! $isCreate && ! $cancelled && ! $reconciled && $canEdit;
    if ($isCreate) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Pagos'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Registrar el pago (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'href' => $indexUrl, 'tooltip' => 'Cancelar: salir sin guardar'],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Pagos'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'shortcut' => 'Ctrl+N', 'group' => 1, 'href' => $createUrl, 'permission' => ['payments', 'create'], 'tooltip' => 'Registrar otro pago'],
            ['id' => 'apply', 'label' => 'Aplicar a documentos', 'icon' => 'money', 'group' => 2, 'enabled' => $canApply, 'permission' => ['payments', 'edit'],
                'tooltip' => $canApply ? 'Aplicar el monto sin aplicar a documentos abiertos (pestaña Aplicación)' : ($cancelled ? 'Un pago cancelado no se aplica' : 'Conciliado: quita la conciliación para modificar sus aplicaciones')],
            ['id' => 'reconcile', 'label' => $reconciled ? 'Quitar conciliación' : 'Conciliar', 'icon' => 'check', 'group' => 2, 'enabled' => $p->status === 'aplicado' || $reconciled, 'permission' => ['payments', 'edit'],
                'tooltip' => $reconciled ? 'Quitar la conciliación bancaria' : ($p->status === 'aplicado' ? 'Marcar como conciliado con el banco' : 'Solo se concilia un pago aplicado')],
            ['id' => 'cancel-pay', 'label' => 'Cancelar pago', 'icon' => 'x', 'group' => 3, 'enabled' => ! $cancelled, 'permission' => ['payments', 'edit'],
                'tooltip' => $cancelled ? 'Ya está cancelado' : 'Cancelar: se desaplica de sus documentos (si está conciliado, primero se quita la conciliación)'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 4, 'danger' => true, 'permission' => ['payments', 'delete'],
                'tooltip' => 'Eliminar: solo un pago pendiente o cancelado sin aplicaciones; con aplicaciones se cancela (pide confirmación)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 5, 'tooltip' => 'Actualizar (F5)'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 5, 'tooltip' => 'Imprimir la ficha (Ctrl+P)'],
        ];
    }

    $classic = $pid ? route('admin.payments.show', ['id' => $pid, 'clasica' => 1]) : route('admin.payments.create', ['clasica' => 1, 'direction' => $p->direction]);
    $initialStatus = session('success') ?: session('error');
    $initialTone = session('error') ? 'bad' : 'ok';

    // Tipo (19 dic 2026): catálogo editable de la lupa (payment-types). Cada tipo lleva data-base = in|out, que es lo
    // que decide cliente/proveedor y CxC/CxP.
    $typeVal = $p->payment_type ?: ($p->direction ?: 'in');
    $dirOpts = [];
    $dirData = [];
    foreach (\App\Support\SapCatalog::paymentTypes(true) as $tk => [$tn, $tb]) {
        $dirOpts[$tk] = $tn;
        $dirData[$tk] = ['base' => $tb];
    }
    if (! isset($dirOpts[$typeVal])) {
        $dirOpts[$typeVal] = $p->typeName() ?? ($p->direction === 'out' ? 'Pago a proveedor (emitido)' : 'Cobro de cliente (recibido)');
        $dirData[$typeVal] = ['base' => $p->direction === 'out' ? 'out' : 'in'];
    }
    $custOpts = ['' => 'Selecciona un cliente…'] + $customers;
    $supOpts = ['' => 'Selecciona un proveedor…'] + $suppliers;
    $curOpts = ['MXN' => 'MXN · Peso mexicano', 'USD' => 'USD · Dólar'];
    $methodOpts = ['' => 'Sin método'] + $methods;
    $st = $header['status'];
    $modeTone = $isCreate ? ['#c2410c', '#fff4ec'] : ['#1d4ed8', '#e8effd'];

    $config = [
        'mode' => $mode,
        'id' => $pid,
        'number' => $p->number,
        'status' => $p->status,
        'direction' => $p->direction ?: 'in',
        'currency' => $cur,
        'unapplied' => $unapplied,
        'indexUrl' => $indexUrl,
        'showUrl' => $showUrl,
        'storeUrl' => route('admin.payments-v2.store'),
        'openDocsUrl' => route('admin.payments-v2.open-documents'),
        'applyUrl' => $pid ? route('admin.payments-v2.apply', $pid) : null,
        'reconcileUrl' => $pid ? route('admin.payments-v2.reconcile', $pid) : null,
        'unreconcileUrl' => $pid ? route('admin.payments-v2.unreconcile', $pid) : null,
        'bulkUrl' => route('admin.payments-v2.bulk'),
        'filesUrl' => route('admin.finance-attachments.store'),
        'files' => $files,
        'prefillDoc' => $prefillDoc,
        'canFiles' => $canFiles && (bool) $pid,
    ];
@endphp

@section('title', $title . ' · Pagos')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-ficha.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payments.css') }}?v={{ @filemtime(public_path('css/admin/sap/payments.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Finanzas › Pagos"
            :back="$indexUrl" :up="$indexUrl" :classic-url="$classic" find-scope="datos del pago"
            :f4-selects="true" :sap-dates="true" :status="$initialStatus" :status-tone="$initialTone">
    <x-slot:header>
        <section class="pyf-head" id="pmfHead" aria-label="Encabezado del pago">
            <div class="pyf-head__row">
                <div class="pyf-head__tile" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 7h20v10H2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM6 12h.01M18 12h.01"></path></svg></div>
                <div class="pyf-head__main">
                    <span class="pyf-head__eyebrow" id="pmfEyebrow">{{ $header['eyebrow'] }}</span>
                    <div class="pyf-head__titlebar">
                        <h1 class="pyf-head__title">{{ $header['name'] }}</h1>
                        <span class="pyf-chip" style="color: {{ $st['tone'][0] }}; background: {{ $st['tone'][1] }};"><span class="pyf-chip__dot" style="background: {{ $st['tone'][2] }};"></span>{{ $st['label'] }}</span>
                        <span class="pyf-chip" style="color: {{ $modeTone[0] }}; background: {{ $modeTone[1] }};">{{ $isCreate ? 'Creando' : 'Modo ver' }}</span>
                    </div>
                    <div class="pyf-head__keys">
                        <span><span id="pmfPartyL">{{ $header['party_label'] }}</span> <b class="pyf-mono" id="pmfParty">{{ $header['party'] }}</b></span>
                        @foreach ($header['keys'] as $k)
                            <span>{{ $k['l'] }} <b id="pmfH-{{ $k['k'] }}">{{ $k['v'] }}</b></span>
                        @endforeach
                    </div>
                </div>
                @if (! $isCreate)
                    <div class="pyf-head__chips">
                        @foreach ($header['chips'] as $c)
                            <div class="pyf-kpi"><span class="pyf-kpi__l">{{ $c['l'] }}</span><span class="pyf-kpi__v" style="color: {{ $c['c'] }};">{{ $c['v'] }}</span></div>
                        @endforeach
                    </div>
                @endif
            </div>
            <x-sap.tabs class="pyf-tabs" :tabs="$tabs" active="resumen" page-key="payments-ficha" />
        </section>
    </x-slot:header>

    <div class="pyf pmf" id="pmfRoot" data-mode="{{ $mode }}">
        @if ($cancelled)
            <div class="pyf-cband" role="status"><span><b>{{ $p->number }} está cancelado.</b> Solo lectura: sus aplicaciones se revirtieron y los documentos recuperaron su saldo.</span></div>
        @elseif ($reconciled)
            <div class="pyf-band pmf-band--ok" role="status"><b>Conciliado</b> <span>el {{ \App\Support\SapDate::dt($p->reconciled_at) }} · para modificar sus aplicaciones o cancelarlo, primero quita la conciliación.</span></div>
        @endif
        @if ($isCreate)
            <div class="pyf-err" role="alert" id="pmfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="pyf-err__t" id="pmfErrText"></span>
                <button type="button" class="pyf-err__pri" id="pmfErrGo">Ir al error →</button>
            </div>
        @endif

        <form id="pmfForm" class="pyf-form" novalidate onsubmit="return false" autocomplete="off">
            @csrf
            {{-- ===== Resumen ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="resumen">
                <section class="pyf-sec pyf-sec--main" aria-label="Datos del pago">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Datos del pago</span></div>
                    <div class="pyf-grid">
                        @include('admin.payables-v2.ficha._field', ['fid' => 'direction', 'label' => 'Tipo', 'type' => 'select', 'req' => true, 'tab' => 'resumen',
                            'value' => $typeVal, 'options' => $dirOpts, 'optData' => $dirData, 'display' => $dirOpts[$typeVal],
                            'hint' => $isCreate ? 'Cada tipo se registra como cobro (cliente · CxC) o pago (proveedor · CxP)' : '',
                            'f4url' => route('admin.sap-catalogs.index', ['catalog' => 'payment-types'])])
                        <div class="pmf-party" data-pmf-party="in" @if (! $in) hidden @endif>
                            @include('admin.payables-v2.ficha._field', ['fid' => 'customer_id', 'label' => 'Cliente', 'type' => 'select', 'req' => true, 'tab' => 'resumen',
                                'value' => $p->customer_id, 'options' => $custOpts, 'display' => $in ? $header['party'] : '',
                                'f4locked' => 'Los clientes se crean y editan en Ventas › Clientes.'])
                        </div>
                        <div class="pmf-party" data-pmf-party="out" @if ($in) hidden @endif>
                            @include('admin.payables-v2.ficha._field', ['fid' => 'supplier_id', 'label' => 'Proveedor', 'type' => 'select', 'req' => true, 'tab' => 'resumen',
                                'value' => $p->supplier_id, 'options' => $supOpts, 'display' => ! $in ? $header['party'] : '',
                                'f4locked' => 'Los proveedores se crean y editan en Compras › Proveedores.'])
                        </div>
                        @include('admin.payables-v2.ficha._field', ['fid' => 'payment_date', 'label' => 'Fecha de pago', 'type' => 'date', 'req' => true, 'tab' => 'resumen',
                            'hint' => 'DD/MM/AAAA · F4 abre el calendario', 'value' => $p->payment_date])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'amount', 'label' => 'Monto', 'req' => true, 'tab' => 'resumen', 'mono' => true, 'inputmode' => 'decimal',
                            'hint' => 'En la moneda del pago', 'value' => $isCreate ? '' : number_format((float) $p->amount, 2, '.', '')])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'req' => true, 'tab' => 'resumen',
                            'value' => $cur, 'options' => $curOpts, 'display' => $curOpts[$cur] ?? $cur,
                            'f4locked' => 'MXN y USD son las monedas del sistema (validaciones, conversiones y reportes). El tipo de cambio se captura en el campo de al lado.'])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'exchange_rate', 'label' => 'Tipo de cambio (MXN por USD)', 'tab' => 'resumen', 'hint' => 'Solo en USD', 'mono' => true, 'inputmode' => 'decimal',
                            'value' => $cur === 'USD' ? rtrim(rtrim(number_format((float) $p->exchange_rate, 4, '.', ''), '0'), '.') : ''])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'payment_method_id', 'label' => 'Método', 'opt' => true, 'type' => 'select', 'tab' => 'resumen',
                            'value' => $p->payment_method_id, 'options' => $methodOpts, 'display' => $p->paymentMethod?->name ?: 'Sin método',
                            'f4url' => route('admin.sap-catalogs.payment-methods.index')])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'reference', 'label' => 'Referencia', 'opt' => true, 'tab' => 'resumen', 'mono' => true, 'maxlength' => 120,
                            'hint' => 'Hasta 120 caracteres · folio SPEI, número de cheque…', 'value' => $p->reference])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'notes', 'label' => 'Notas', 'type' => 'area', 'full' => true, 'tab' => 'resumen', 'value' => $p->notes, 'maxlength' => 5000])
                        @if ($isCreate)
                            <div class="pyf-fld is-full" data-fid="fifo" data-tab="resumen">
                                <span class="pyf-fld__l">Distribuir automáticamente</span>
                                <label class="pmf-switch"><input type="checkbox" name="fifo" value="1" id="fld-fifo" @checked(! $prefillDoc)><span class="pmf-switch__t" id="pmfFifoText"></span></label>
                                <span class="pyf-fld__hint">Al guardar, el monto se aplica a los documentos abiertos de la contraparte</span>
                            </div>
                        @endif
                    </div>
                </section>
                <section class="pyf-sec pyf-sec--side" aria-label="Montos">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Montos</span></div>
                    @include('admin.payables-v2.ficha._kv', ['rows' => $side, 'idp' => 'pmfSide'])
                    <p class="pyf-note">Proceso: Registrado › Aplicado › Conciliado.</p>
                </section>
            </div>

            {{-- ===== Aplicación ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="aplicacion" hidden>
                @unless ($isCreate)
                    <section class="pyf-sec pyf-sec--wide" aria-label="Documentos aplicados">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Documentos aplicados</span><span class="pyf-sec__meta">{{ $in ? 'Cuentas por cobrar' : 'Cuentas por pagar' }} · aplicado {{ \App\Support\PaymentsV2\FichaData::money($applied) }} {{ $cur }}</span></div>
                        <div class="pyf-tbl-wrap">
                            <table class="pyf-tbl">
                                <thead><tr><th>DOCUMENTO</th><th>VENCE</th><th class="is-r">APLICADO (MONEDA DOC.)</th><th class="is-r">CONSUMIDO DEL PAGO</th><th></th></tr></thead>
                                <tbody>
                                    @forelse ($appRows as $r)
                                        <tr>
                                            <td class="pyf-mono"><b>@if ($r['url'])<a class="pyf-lnk" href="{{ $r['url'] }}">{{ $r['number'] }}</a>@else{{ $r['number'] }}@endif</b></td>
                                            <td>{{ $r['due'] }}</td>
                                            <td class="is-r">{{ $r['applied'] }}</td>
                                            <td class="is-r">{{ $r['consumed'] }}</td>
                                            <td class="is-r">
                                                @if ($canEdit && ! $cancelled)
                                                    <button type="button" class="pyf-act" data-pmf-unapply="{{ $r['unapply_url'] }}" data-doc="{{ $r['number'] }}" @disabled($reconciled)
                                                            title="{{ $reconciled ? 'Bloqueado por conciliación: quita la conciliación primero' : 'Desaplicar: el documento recupera su saldo' }}">{{ $reconciled ? 'Bloqueado por conciliación' : 'Desaplicar' }}</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="pyf-empty">Este pago aún no está aplicado a ningún documento.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endunless
                <section class="pyf-sec pyf-sec--wide" aria-label="Documentos abiertos de la contraparte" id="pmfOpenSec" @if (! $isCreate && ! $canApply) hidden @endif>
                    <div class="pyf-sec__h">
                        <span class="pyf-sec__t">Documentos abiertos de <span id="pmfOpenParty">{{ $isCreate ? 'la contraparte' : $header['party'] }}</span></span>
                        <span class="pyf-sec__meta" id="pmfOpenMeta">{{ $isCreate ? 'Captura montos solo si «Distribuir automáticamente» está apagado' : 'Sin aplicar: ' . \App\Support\PaymentsV2\FichaData::money($unapplied) . ' ' . $cur }}</span>
                        @unless ($isCreate)
                            <button type="button" class="pyf-act" data-pmf-act="fifo" title="Aplica el monto sin aplicar a los documentos abiertos, primero el vencimiento más antiguo" @disabled(! ($unapplied > 0) || ! count($openDocs))>Distribuir FIFO ahora</button>
                            <button type="button" class="pyf-act pmf-act--pri" data-pmf-act="apply" title="Aplica los montos capturados (en la moneda de cada documento)" @disabled(! count($openDocs))>Aplicar montos</button>
                        @endunless
                    </div>
                    <div class="pyf-tbl-wrap">
                        <table class="pyf-tbl">
                            <thead><tr><th>DOCUMENTO</th><th>VENCE</th><th>MONEDA</th><th class="is-r">SALDO</th><th class="is-r">APLICAR</th></tr></thead>
                            <tbody id="pmfOpenBody">
                                @unless ($isCreate)
                                    @forelse ($openDocs as $d)
                                        <tr @class(['pmf-late' => $d['late']])>
                                            <td class="pyf-mono">@if ($d['url'])<a class="pyf-lnk" href="{{ $d['url'] }}">{{ $d['number'] }}</a>@else{{ $d['number'] }}@endif</td>
                                            <td>{{ $d['due'] }}@if ($d['late']) <span class="pmf-overdue">vencido {{ $d['days_overdue'] }} d</span>@endif</td>
                                            <td>{{ $d['currency'] }}</td>
                                            <td class="is-r">{{ \App\Support\PaymentsV2\FichaData::money($d['balance']) }}</td>
                                            <td class="is-r"><input class="pyf-in pyf-mono pmf-alloc" type="text" inputmode="decimal" name="alloc[{{ $d['id'] }}]" data-balance="{{ $d['balance'] }}" placeholder="0.00" aria-label="Aplicar a {{ $d['number'] }}"></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="pyf-empty">La contraparte no tiene documentos abiertos.</td></tr>
                                    @endforelse
                                @else
                                    <tr><td colspan="5" class="pyf-empty">Elige {{ $in ? 'el cliente' : 'el proveedor' }} en Resumen para ver sus documentos abiertos.</td></tr>
                                @endunless
                            </tbody>
                        </table>
                    </div>
                    <p class="pyf-note">Los montos van en la moneda de cada documento; si la moneda del documento es distinta a la del pago se convierte con el tipo de cambio. FIFO: primero el vencimiento más antiguo.</p>
                </section>
            </div>

            {{-- ===== Conciliación ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="conciliacion" hidden>
                <section class="pyf-sec pyf-sec--main" aria-label="Conciliación bancaria">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Conciliación bancaria</span>
                        @if (! $isCreate && $canEdit)
                            @if ($reconciled)
                                <button type="button" class="pyf-act" data-pmf-act="unreconcile">Quitar conciliación</button>
                            @else
                                <button type="button" class="pyf-act pmf-act--pri" data-pmf-act="reconcile" @disabled($p->status !== 'aplicado') title="{{ $p->status === 'aplicado' ? 'Marcar como conciliado con el banco' : 'Solo se concilia un pago aplicado' }}">Conciliar</button>
                            @endif
                        @endif
                    </div>
                    @include('admin.payables-v2.ficha._kv', ['rows' => $reconcile, 'idp' => 'pmfRec'])
                </section>
                <section class="pyf-sec pyf-sec--side" aria-label="Movimiento bancario">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Movimiento bancario</span><span class="pmf-soon">Próximamente</span></div>
                    <p class="pyf-note">Ligar el pago con el movimiento del estado de cuenta del banco llegará con la conciliación automática.</p>
                </section>
            </div>

            @if ($in)
                {{-- ===== Complemento de pago (solo cobros) ===== --}}
                <div class="pyf-secs" data-sap-tab-panel="complemento" hidden>
                    <section class="pyf-sec pyf-sec--wide" aria-label="Complemento de pago">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Complemento de pago (REP)</span><span class="pmf-soon">Próximamente</span></div>
                        <p class="pyf-note">Timbrar y descargar el complemento de recepción de pagos de los cobros a facturas PPD llegará con la facturación electrónica.</p>
                    </section>
                </div>
            @endif

            {{-- ===== Comprobante ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="comprobante" hidden>
                <section class="pyf-sec pyf-sec--wide" aria-label="Comprobante">
                    <div class="pyf-sec__h">
                        <span class="pyf-sec__t">Comprobante del pago</span>
                        <span class="pyf-sec__meta">{{ $isCreate ? 'JPG, PNG, WEBP o PDF · máx. 5 MB' : 'PDF, JPG, PNG o XML · máx. 10 MB' }}</span>
                        @if (! $isCreate && $canFiles)
                            <button type="button" class="pyf-act pmf-act--pri" data-pmf-act="upload">+ Subir comprobante</button>
                        @endif
                    </div>
                    @if ($isCreate)
                        <div id="pmfProofPicker"></div>
                        <span class="pyf-fld__msg" id="msg-proof" role="alert" hidden></span>
                    @else
                        <div class="pyf-tbl-wrap">
                            <table class="pyf-tbl pyf-tbl--files">
                                <thead><tr><th>ARCHIVO</th><th>DE</th><th>TIPO</th><th>FECHA</th><th>SUBIÓ</th><th class="is-r">TAMAÑO</th><th></th></tr></thead>
                                <tbody id="pmfFilesBody">
                                    @if ($p->proof_path)
                                        <tr>
                                            <td><a class="pyf-lnk" href="{{ route('admin.payments.proof', $pid) }}" target="_blank" rel="noopener">Comprobante del pago</a></td>
                                            <td>Pago</td><td>{{ strtoupper(pathinfo($p->proof_path, PATHINFO_EXTENSION)) }}</td><td>{{ \App\Support\SapDate::d($p->created_at) }}</td><td>{{ $side[4]['v'] }}</td><td class="is-r">—</td>
                                            <td class="is-r"><a class="pyf-act" href="{{ route('admin.payments.proof', $pid) }}" target="_blank" rel="noopener">Ver</a></td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                        <p class="pyf-note" id="pmfFilesEmpty" @if ($p->proof_path || count($files)) hidden @endif>Sin comprobante. Súbelo con «+ Subir comprobante».</p>
                    @endif
                </section>
            </div>

            {{-- ===== Historial ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
                <section class="pyf-sec pyf-sec--wide" aria-label="Historial">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Historial</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
                    @if (count($history))
                        <ol class="pyf-tl">
                            @foreach ($history as $i => $e)
                                <li class="pyf-tl__i"><span class="pyf-tl__dot" style="background: {{ $i === 0 ? '#f97316' : '#9ca3af' }};"></span>
                                    <span class="pyf-tl__when">{{ $e['when'] }}</span><span class="pyf-tl__who">{{ $e['who'] }}</span><span class="pyf-tl__what">{{ $e['what'] }}</span></li>
                            @endforeach
                        </ol>
                    @else
                        <p class="pyf-empty">{{ $isCreate ? 'El historial empieza al guardar.' : 'Sin movimientos.' }}</p>
                    @endif
                </section>
            </div>
        </form>
    </div>

    @if (! $isCreate && $can('payments', 'delete'))
        @include('admin.payments-v2.delete-dialog')
    @endif
</x-sap.page>

<script>window.PMF_CONFIG = @json($config);</script>
@endsection

@include('admin.payments-v2._tour')

@push('scripts')
    <script src="{{ asset('js/admin/sap/payments-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/payments-delete.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/payments-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/payments-ficha.js')) }}"></script>
@endpush
