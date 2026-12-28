@extends('admin.layouts.master')

{{-- Cuentas por pagar v2 · Ficha (Crear / Ver / Editar). Porte de la ficha de Finanzas-payables.dc.html (M.head, M.tabs,
     M.validate, M.copy). Mismas pestañas en los tres modos; en Ver los campos son de solo lectura. --}}
@php
    $p = $payable;
    $isCreate = $mode === 'crear';
    $isView = $mode === 'ver';
    $isEdit = $mode === 'editar';
    $pid = $p->id;
    $ro = $isView;
    $cancelled = $p->status === 'cancelada';
    $user = auth()->user();
    $can = fn ($m, $a) => $user && $user->hasPermission($m, $a);
    // Archivos privados de Finanzas (XML / PDF del CFDI y pestaña Archivos): subir y quitar con payables·edit.
    $canFiles = \App\Services\Finance\FinanceAttachmentService::can($user, 'payable', 'edit');

    $indexUrl = route('admin.payables-v2.index');
    $showUrl = $pid ? route('admin.payables-v2.show', $pid) : null;
    $editUrl = $pid && ! $cancelled ? route('admin.payables-v2.edit', $pid) : null;
    $createUrl = route('admin.payables-v2.create');

    $title = $isCreate ? 'Nueva cuenta por pagar' : ($isEdit ? 'Editar ' . $p->number : 'Cuenta por pagar ' . $p->number);
    $breadcrumb = [['label' => 'Finanzas', 'url' => null], ['label' => 'Cuentas por pagar', 'url' => $indexUrl]];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nueva', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $p->number, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $p->number, 'url' => null];
    }

    $canPay = $pid && $open && $balance > 0;
    if ($isCreate) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Cuentas por pagar'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Guardar cuenta por pagar (Ctrl+S)'],
            ['id' => 'save-new', 'label' => 'Guardar y crear otra', 'icon' => 'plus', 'shortcut' => 'Ctrl+Shift+S', 'group' => 2, 'tooltip' => 'Guarda y deja un formulario limpio para la siguiente (Ctrl+Shift+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false, 'tooltip' => 'Deshacer la última edición (Ctrl+Z)'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false, 'tooltip' => 'Rehacer (Ctrl+Y)'],
        ];
    } elseif ($isEdit) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $showUrl, 'tooltip' => 'Atrás: regresa a la ficha'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 1, 'href' => $showUrl, 'tooltip' => 'Ver: regresa a la ficha en modo ver'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Guardar cambios (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha (Esc)'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false, 'tooltip' => 'Deshacer la última edición (Ctrl+Z)'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false, 'tooltip' => 'Rehacer (Ctrl+Y)'],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Cuentas por pagar'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'pencil', 'shortcut' => 'Ctrl+E', 'group' => 1, 'href' => $editUrl, 'enabled' => (bool) $editUrl, 'permission' => ['payables', 'edit'],
                'tooltip' => $editUrl ? 'Editar: habilita los campos de todas las pestañas (Ctrl+E)' : 'Editar: un documento cancelado no se puede editar'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'shortcut' => 'Ctrl+D', 'group' => 2, 'href' => route('admin.payables-v2.create', ['copy' => $pid]), 'permission' => ['payables', 'create'],
                'tooltip' => 'Copiar: nueva cuenta por pagar con los mismos datos (sin factura, OC ni CFDI)'],
            ['id' => 'pay', 'label' => 'Registrar pago', 'icon' => 'money', 'group' => 3, 'enabled' => $canPay, 'permission' => ['payments', 'create'],
                'tooltip' => $canPay ? 'Registrar un pago y aplicarlo a este documento' : ($cancelled ? $p->number . ' está cancelada: no admite pagos' : $p->number . ' no tiene saldo pendiente')],
            ['id' => 'cancel-doc', 'label' => 'Cancelar documento', 'icon' => 'x', 'group' => 3, 'enabled' => ! $cancelled, 'permission' => ['payables', 'edit'],
                'tooltip' => $cancelled ? 'Ya está cancelada' : 'Cancelar documento: solo sin pagos aplicados (pide confirmación)'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 4, 'danger' => true, 'permission' => ['payables', 'delete'],
                'tooltip' => 'Eliminar: solo si no tiene pagos aplicados (pide confirmación)'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 5, 'tooltip' => 'Actualizar (F5)'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 5, 'tooltip' => 'Imprimir la ficha (Ctrl+P)'],
        ];
    }

    $classic = $pid ? route('admin.payables.show', ['id' => $pid, 'clasica' => 1]) : route('admin.payables.index', ['clasica' => 1]);
    $initialStatus = session('success') ?: session('error');
    $initialTone = session('error') ? 'bad' : 'ok';

    $supplierOpts = ['' => 'Selecciona un proveedor…'] + $suppliers;
    $poOpts = ['' => 'Sin orden de compra'];
    foreach ($purchaseOrders as $o) {
        $poOpts[$o['value']] = $o['label'];
    }
    $curOpts = ['MXN' => 'MXN · Peso mexicano', 'USD' => 'USD · Dólar'];
    $num = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 2, '.', '');

    $config = [
        'mode' => $mode,
        'id' => $pid,
        'number' => $p->number,
        'status' => $p->status,
        'saveUrl' => $isCreate ? route('admin.payables-v2.store') : ($pid ? route('admin.payables-v2.update', $pid) : null),
        'showUrl' => $showUrl,
        'indexUrl' => $indexUrl,
        'createUrl' => $createUrl,
        'cancelUrl' => $pid ? route('admin.payables-v2.cancel', $pid) : null,
        'payUrl' => $pid ? route('admin.payables-v2.payments.store', $pid) : null,
        'copyOf' => $copyOf,
        'prefillNote' => $prefillNote,
        'updatedAt' => $p->updated_at?->toIso8601String(),
        'paid' => $paid,
        'balance' => $balance,
        'open' => $open,
        'daysOver' => $daysOver,
        'currency' => $p->currency ?: 'MXN',
        'supplierId' => $p->supplier_id,
        'supplierName' => $header['supplier'],
        'origSupplier' => $p->exists ? (string) $p->supplier_id : null,
        'origCurrency' => $p->exists ? $p->currency : null,
        'hasPayments' => $hasPayments,
        'today' => now()->toDateString(),
        'methods' => collect($methods)->map(fn ($l, $id) => ['id' => (string) $id, 'label' => $l])->values(),
        'methodsUrl' => route('admin.sap-catalogs.payment-methods.index'),
        'accounts' => array_values($accounts),
        'poParty' => collect($purchaseOrders)->mapWithKeys(fn ($o) => [$o['value'] => $o['party']]),
        // Factura del proveedor y Archivos (piezas compartidas FinanceAttachment / FinanceCfdi / SAP.files).
        'total' => (float) $p->total,
        'canFiles' => $canFiles && (bool) $pid,
        'cfdiUrl' => $pid ? route('admin.payables-v2.cfdi.store', $pid) : null,
        'filesUrl' => route('admin.finance-attachments.store'),
        'cfRows' => $cfRows,
        'docRows' => $docRows,
    ];
@endphp

@section('title', $title . ' · Cuentas por pagar')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-ficha.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-payment.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-payment.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Finanzas › Cuentas por pagar"
            :back="$isEdit ? $showUrl : $indexUrl" :up="$indexUrl" :classic-url="$classic" find-scope="datos de la cuenta por pagar"
            :status="$initialStatus" :status-tone="$initialTone">
    <x-slot:header>
        @include('admin.payables-v2.ficha._header')
    </x-slot:header>

    <div class="pyf" id="pyfRoot" data-mode="{{ $mode }}">
        @if ($isEdit)
            <div class="pyf-band" role="status">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4"></path></svg>
                <b>Editando: {{ $p->number }}</b>
                <span id="pyfEditSub">Sin cambios todavía · los campos están habilitados en todas las pestañas</span>
            </div>
        @endif
        @if ($cancelled && ! $isCreate)
            <div class="pyf-cband" role="status">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span><b>{{ $p->number }} está cancelada.</b> Solo lectura: no admite pagos ni cambios.</span>
            </div>
        @endif
        @unless ($isView)
            <div class="pyf-ok" role="status" id="pyfOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="pyf-ok__t" id="pyfOkText"></span>
                <a class="pyf-ok__pri" id="pyfOkVer" href="#" hidden>Ver ficha →</a>
                <a class="pyf-ok__sec" id="pyfOkOther" href="{{ $createUrl }}" hidden>Crear otra cuenta por pagar</a>
            </div>
            <div class="pyf-err" role="alert" id="pyfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="pyf-err__t" id="pyfErrText"></span>
                <button type="button" class="pyf-err__pri" id="pyfErrGo">Ir al error →</button>
                <button type="button" class="pyf-err__sec" id="pyfErrNext" hidden>Siguiente error</button>
                <button type="button" class="pyf-err__sec" id="pyfErrReload" hidden>Recargar la ficha</button>
            </div>
        @endunless

        <form id="pyfForm" class="pyf-form" novalidate onsubmit="return false" autocomplete="off">
            @csrf
            @if ($isEdit)
                <input type="hidden" name="expected_updated_at" value="{{ $config['updatedAt'] }}">
            @endif

            {{-- ===== Resumen ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="resumen">
                <section class="pyf-sec pyf-sec--main" aria-label="Proveedor y origen">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Proveedor y origen</span></div>
                    <div class="pyf-grid">
                        @include('admin.payables-v2.ficha._field', ['fid' => 'supplier_id', 'label' => 'Proveedor', 'type' => 'select', 'req' => true, 'full' => true, 'tab' => 'resumen',
                            'value' => $p->supplier_id, 'options' => $supplierOpts, 'display' => $p->supplier_id ? $header['supplier'] : ''])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'purchase_order_id', 'label' => 'Orden de compra', 'opt' => true, 'type' => 'select', 'tab' => 'resumen',
                            'value' => $p->purchase_order_id, 'options' => $poOpts, 'display' => $p->purchase_order_id ? ($poOpts[$p->purchase_order_id] ?? '') : 'Sin orden de compra'])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'supplier_invoice', 'label' => 'Folio de factura del proveedor', 'mono' => true, 'tab' => 'resumen',
                            'hint' => 'Hasta 60 caracteres', 'value' => $p->supplier_invoice, 'maxlength' => 60])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'notes', 'label' => 'Notas', 'type' => 'area', 'full' => true, 'tab' => 'resumen', 'value' => $p->notes, 'maxlength' => 5000])
                    </div>
                </section>
                <section class="pyf-sec pyf-sec--side" aria-label="Saldo del documento">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Saldo del documento</span></div>
                    @include('admin.payables-v2.ficha._kv', ['rows' => $balanceSide, 'idp' => 'pyfBal'])
                    <p class="pyf-note">Proceso Procure-to-Pay: Por pagar › Pago parcial › Pagada. Se genera desde una orden de compra aceptada o recibida, o manualmente.</p>
                </section>
                <section class="pyf-sec pyf-sec--main" aria-label="Fechas e importes">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Fechas e importes</span></div>
                    <div class="pyf-grid">
                        @include('admin.payables-v2.ficha._field', ['fid' => 'issue_date', 'label' => 'Fecha de emisión', 'type' => 'date', 'req' => true, 'tab' => 'resumen',
                            'hint' => 'DD/MM/AAAA · F4 abre el calendario', 'value' => $p->issue_date])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'credit_days', 'label' => 'Días de crédito', 'tab' => 'resumen', 'hint' => '0 a 3650',
                            'value' => $p->credit_days, 'inputmode' => 'numeric', 'maxlength' => 4])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'due_date', 'label' => 'Vencimiento', 'type' => 'date', 'tab' => 'resumen',
                            'hint' => 'DD/MM/AAAA · vacío = emisión + días de crédito', 'value' => $isCreate ? null : $p->due_date])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'currency', 'label' => 'Moneda', 'type' => 'select', 'req' => true, 'tab' => 'resumen',
                            'value' => $p->currency ?: 'MXN', 'options' => $curOpts, 'display' => $curOpts[$p->currency ?: 'MXN'] ?? $p->currency])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'exchange_rate', 'label' => 'Tipo de cambio (MXN por USD)', 'tab' => 'resumen', 'hint' => 'Solo en USD',
                            'value' => $p->currency === 'USD' ? rtrim(rtrim(number_format((float) $p->exchange_rate, 4, '.', ''), '0'), '.') : '', 'inputmode' => 'decimal', 'mono' => true])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'subtotal', 'label' => 'Subtotal', 'req' => true, 'tab' => 'resumen', 'value' => $num($p->subtotal), 'inputmode' => 'decimal', 'mono' => true])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'tax_total', 'label' => 'Impuestos (IVA)', 'tab' => 'resumen', 'hint' => 'IVA 16 %', 'value' => $num($p->tax_total), 'inputmode' => 'decimal', 'mono' => true])
                        @include('admin.payables-v2.ficha._field', ['fid' => 'total', 'label' => 'Total', 'tab' => 'resumen', 'hint' => 'Vacío = subtotal + IVA', 'value' => $num($p->total), 'inputmode' => 'decimal', 'mono' => true])
                    </div>
                </section>
            </div>

            @include('admin.payables-v2.ficha._panels')
        </form>
    </div>
</x-sap.page>

@if ($isView && $can('payables', 'delete'))
    @includeIf('admin.payables-v2.partials.delete-dialog')
@endif

<script>window.PYF_CONFIG = @json($config);</script>
@endsection

@include('admin.payables-v2._tour')

@push('scripts')
    <script src="{{ asset('js/admin/sap/payables-payment.js') }}?v={{ @filemtime(public_path('js/admin/sap/payables-payment.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/payables-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/payables-ficha.js')) }}"></script>
@endpush
