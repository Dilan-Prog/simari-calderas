@extends('admin.layouts.master')

{{--
    Cuentas por Cobrar v2 — ficha (Ver / Crear / Editar), portada de Finanzas-receivables.dc.html.
    Pestañas: Resumen (datos del documento) · Cobros aplicados (📎 comprobante por cobro) · Comprobantes · Cobranza
    (gestiones + Siguiente acción) · Factura (CFDI). Datos: App\Services\Finance\ReceivableV2Data::ficha().
    Lógica: js/admin/sap/receivables-ficha.js · estilos: css/admin/sap/receivables-ficha.css.
--}}
@php
    use App\Support\SapDate;

    $isNew = $f['isNew'];
    $isEdit = $mode === 'editar';
    $isView = $mode === 'ver';
    $editing = ! $isView;
    $u = $cfg['urls'];
    $form = $f['form'];
    $am = $f['amounts'];
    $cur = $form['currency'];
    $number = $f['number'] ?: 'Nueva cuenta por cobrar';
    $money = fn ($n, $c = null) => '$' . number_format((float) $n, 2) . (($c ?? $cur) !== 'MXN' ? ' ' . ($c ?? $cur) : '');
    $tones = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'],
    ];
    $stTone = $tones[$isNew ? 'neu' : $f['status_tone']] ?? $tones['neu'];

    $title = $isNew ? 'Nueva cuenta por cobrar' : ($isEdit ? 'Editar ' . $number : 'Cuenta por cobrar ' . $number);
    $breadcrumb = [['label' => 'Finanzas', 'url' => null], ['label' => 'Cuentas por cobrar', 'url' => $u['index']]];
    $breadcrumb[] = ['label' => $isNew ? 'Nueva' : $number, 'url' => $isEdit ? $u['show'] : null];
    if ($isEdit) $breadcrumb[] = ['label' => 'Editar', 'url' => null];

    $payTip = $isNew ? 'Guarda la cuenta por cobrar para registrar cobros' : ($cfg['canPay'] ? 'Registrar un cobro: reduce el saldo' : 'No hay saldo por cobrar');
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←'],
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'group' => 2, 'href' => $u['create'], 'permission' => ['receivables', 'create'], 'enabled' => $isView],
    ];
    if (! $isNew) {
        $actions[] = ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $u['show']];
        $actions[] = ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $u['edit'], 'permission' => ['receivables', 'edit'], 'enabled' => $f['status'] !== 'cancelada', 'shortcut' => 'Ctrl+E'];
    }
    $actions[] = ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'enabled' => $editing, 'tooltip' => $editing ? 'Guardar la cuenta por cobrar' : 'Abre Editar para cambiar datos'];
    $actions[] = $editing ? ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'x', 'group' => 2, 'shortcut' => 'Esc'] : ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'x', 'group' => 2, 'enabled' => false];
    $actions[] = ['id' => 'pay', 'label' => 'Registrar cobro', 'icon' => 'save', 'group' => 3, 'permission' => ['receivables', 'edit'], 'enabled' => $cfg['canPay'], 'tooltip' => $payTip];
    $actions[] = ['id' => 'remind', 'label' => 'Enviar recordatorio', 'icon' => 'flow', 'group' => 3, 'enabled' => false, 'badge' => 'Próximamente', 'tooltip' => 'Enviar recordatorio de cobranza: próximamente'];
    $actions[] = ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'danger' => true, 'permission' => ['receivables', 'delete'], 'enabled' => $isView && ! $isNew, 'shortcut' => 'Supr'];
    $actions[] = ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5'];
    $actions[] = ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'group' => 5, 'enabled' => ! $isNew, 'iconOnly' => true];

    $tabs = [['key' => 'resumen', 'label' => 'Resumen']];
    if (! $isNew) {
        $tabs[] = ['key' => 'cobros', 'label' => 'Cobros aplicados', 'badge' => count($f['payments']) ? ['type' => 'count', 'value' => count($f['payments'])] : null];
        $tabs[] = ['key' => 'comprobantes', 'label' => 'Comprobantes', 'badge' => count($f['attachments']) ? ['type' => 'count', 'value' => count($f['attachments'])] : null];
        $tabs[] = ['key' => 'cobranza', 'label' => 'Cobranza', 'badge' => count($f['activities']) ? ['type' => 'count', 'value' => count($f['activities'])] : null];
        $tabs[] = ['key' => 'factura', 'label' => 'Factura (CFDI)', 'badge' => $f['cfdi']['saved'] ? ['type' => 'ok'] : null];
    }
    $dis = $isView ? 'disabled' : '';
    $statusMsg = $isNew ? 'Nueva cuenta por cobrar: llena los campos obligatorios (*) y guarda' : ($isEdit ? 'Editando ' . $number : 'Modo ver · ' . $number . ' · ' . $f['status_label']);

    // Tablas (x-sap.mini-table)
    $payTable = [
        'id' => 'cobros', 'title' => 'Cobros aplicados', 'meta' => count($f['payments']) ? 'Pagado ' . $money($am['paid']) . ' de ' . $money($am['total']) : null,
        'columns' => [['label' => 'Folio'], ['label' => 'Fecha', 'type' => 'date'], ['label' => 'Método'], ['label' => 'Cuenta / banco'], ['label' => 'Referencia'], ['label' => 'Monto', 'right' => true], ['label' => 'Estatus'], ['label' => 'Comprobante']],
        'rows' => array_map(fn ($p) => ['cells' => [
            ['v' => $p['number'], 'mono' => true], ['v' => $p['date'], 'sort' => $p['iso']], $p['method'], $p['account'], $p['reference'],
            ['v' => $money($p['amount']), 'n' => $p['amount']], ['v' => $p['status'], 'chip' => $p['status'] === 'Conciliado' ? 'info' : 'ok'],
            ['v' => $p['proof'] ? '📎 ' . $p['proof']['name'] : '—', 'muted' => ! $p['proof']],
        ]], $f['payments']),
        'action' => $cfg['canPay'] ? ['label' => '+ Registrar cobro', 'event' => 'pay'] : null,
        'openLabel' => 'el comprobante del cobro',
    ];
    $attTable = [
        'id' => 'comprobantes', 'title' => 'Comprobantes', 'meta' => 'PDF, JPG, PNG o XML · hasta 10 MB',
        'columns' => [['label' => 'Archivo'], ['label' => 'Tipo'], ['label' => 'Cobro ligado'], ['label' => 'Fecha', 'type' => 'date'], ['label' => 'Subido por'], ['label' => 'Tamaño', 'right' => true, 'type' => 'number']],
        'rows' => array_map(fn ($a) => ['cells' => [
            ['v' => $a['name'], 'mono' => true], $a['type'], $a['payment'] ?: '—', $a['date'], $a['by'], ['v' => $a['size'], 'n' => $a['bytes']],
        ]], $f['attachments']),
        'action' => $cfg['canEdit'] ? ['label' => '+ Subir comprobante', 'event' => 'upload'] : null,
        'openLabel' => 'el comprobante', 'footTotals' => false,
    ];
    $actTable = [
        'id' => 'gestiones', 'title' => 'Gestiones de cobranza', 'meta' => count($f['activities']) ? count($f['activities']) . ' registradas' : null,
        'columns' => [['label' => 'Fecha', 'type' => 'date'], ['label' => 'Tipo'], ['label' => 'Contacto'], ['label' => 'Resultado'], ['label' => 'Promesa de pago', 'type' => 'date'], ['label' => 'Monto prometido', 'right' => true], ['label' => 'Registró']],
        'rows' => array_map(fn ($g) => ['cells' => [
            ['v' => $g['date'], 'sort' => $g['iso'], 'bold' => true], $g['type_label'], $g['contact'] ?: '—', $g['result'], ['v' => $g['promise'] ?: '—', 'sort' => $g['promise_iso'] ?? ''],
            ['v' => $g['promise_amount'] !== null ? $money($g['promise_amount']) : '—', 'n' => $g['promise_amount'] ?? 0], $g['by'],
        ]], $f['activities']),
        'action' => $cfg['canEdit'] ? ['label' => '+ Registrar gestión', 'event' => 'gestion'] : null,
        'openLabel' => 'la gestión', 'footTotals' => false,
    ];
    $cfdi = $f['cfdi'];
    $cfdiFilesTable = [
        'id' => 'cfdi-files', 'title' => 'XML y PDF de la factura', 'meta' => 'El XML timbrado llena los campos',
        'columns' => [['label' => 'Archivo'], ['label' => 'Tipo'], ['label' => 'Fecha', 'type' => 'date'], ['label' => 'Subido por'], ['label' => 'Total del XML', 'right' => true], ['label' => 'Tamaño', 'right' => true, 'type' => 'number']],
        'rows' => array_map(fn ($a) => ['cells' => [
            ['v' => $a['name'], 'mono' => true], $a['type'], $a['date'], $a['by'], ['v' => $a['cfdi_total'] !== null ? $money($a['cfdi_total']) : '—', 'n' => $a['cfdi_total'] ?? 0], ['v' => $a['size'], 'n' => $a['bytes']],
        ]], $cfdi['files']),
        'openLabel' => 'el archivo', 'footTotals' => false,
    ];
    $repTable = [
        'id' => 'reps', 'title' => 'Complementos de pago (REP)', 'meta' => 'Uno por cobro · factura PPD',
        'columns' => [['label' => 'Folio REP'], ['label' => 'Folio fiscal (UUID)'], ['label' => 'Fecha'], ['label' => 'Cobro'], ['label' => 'Parcialidad', 'right' => true, 'type' => 'number'], ['label' => 'Saldo anterior', 'right' => true], ['label' => 'Pagado', 'right' => true], ['label' => 'Saldo insoluto', 'right' => true], ['label' => 'Estatus']],
        'rows' => array_map(fn ($r) => ['cells' => [
            ['v' => $r['folio'], 'mono' => true], $r['uuid'], $r['date'], $r['payment'], ['v' => (string) $r['parc'], 'n' => $r['parc']],
            ['v' => $money($r['before']), 'n' => $r['before']], ['v' => $money($r['paid']), 'n' => $r['paid']], ['v' => $money($r['after']), 'n' => $r['after']], ['v' => $r['status'], 'chip' => 'warn'],
        ]], $cfdi['reps']),
        'footTotals' => false,
    ];
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/receivables-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/receivables-ficha.css')) }}">
@endpush

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true" :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$isNew ? 'crear' : $mode"
            module="Finanzas › Cuentas por cobrar" :back="$isEdit ? $u['show'] : $u['index']" :up="$u['index']" :status="$statusMsg" status-tone="info"
            :classic-url="$isNew ? route('admin.receivables.create') : route('admin.receivables.show', $f['id'])" find-scope="campos de la cuenta por cobrar">

    <div class="rf" id="rfRoot" data-mode="{{ $mode }}" data-config="{{ json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}">

        {{-- Encabezado del registro --}}
        <section class="rf-head" aria-label="Encabezado del registro">
            <div class="rf-head__row">
                <div class="rf-head__main">
                    <span class="rf-head__eyebrow">Cuenta por cobrar</span>
                    <div class="rf-head__titlebar">
                        <h1 class="rf-head__title">{{ $number }}</h1>
                        <span class="rf-pill" style="color: {{ $stTone[0] }}; background: {{ $stTone[1] }};"><span class="rf-pill__dot" style="background: {{ $stTone[2] }};"></span>{{ $isNew ? 'Borrador sin guardar' : $f['status_label'] }}</span>
                        <span class="rf-pill rf-pill--mode">{{ $isNew ? 'Creando' : ($isEdit ? 'Editando' : 'Modo ver') }}</span>
                    </div>
                    <div class="rf-head__keys">
                        <span>Cliente <b data-head-customer>{{ $form['customer'] ?: '—' }}</b></span>
                        <span>Emisión <b data-head-issue>{{ $form['issue_date'] ? SapDate::d($form['issue_date']) : '—' }}</b></span>
                        <span>Vencimiento <b data-head-due>{{ $form['due_date'] ? SapDate::d($form['due_date']) : '—' }}</b></span>
                        <span>Moneda <b data-head-currency>{{ $cur }}</b></span>
                        @if ($form['quote'])<span>Cotización <b>{{ $form['quote'] }}</b></span>@endif
                    </div>
                </div>
                @unless ($isNew)
                    <div class="rf-head__chips">
                        <div class="rf-num"><span class="rf-num__l">Total</span><span class="rf-num__v">{{ $money($am['total']) }}</span></div>
                        <div class="rf-num"><span class="rf-num__l">Pagado</span><span class="rf-num__v" style="color:#15803d">{{ $money($am['paid']) }}</span></div>
                        <div class="rf-num"><span class="rf-num__l">Saldo</span><span class="rf-num__v" @if ($am['balance'] > 0) style="color:#c2410c" @endif>{{ $money($am['balance']) }}</span></div>
                        <div class="rf-num"><span class="rf-num__l">Días vencido</span><span class="rf-num__v" @if ($am['days_overdue'] > 0) style="color:#b91c1c" @endif>{{ $am['days_overdue'] }}</span></div>
                    </div>
                @endunless
            </div>
            <x-sap.tabs :tabs="$tabs" page-key="receivables-ficha" class="rf-tabs" />
        </section>

        {{-- ── Resumen ─────────────────────────────────────────────── --}}
        <section data-sap-tab-panel="resumen" class="rf-panel{{ $isNew ? ' rf-panel--one' : '' }}">
            <form class="rf-form" id="rfForm" novalidate autocomplete="off" onsubmit="return false">
                <div class="rf-card">
                    <h2 class="rf-card__t">Documento</h2>
                    <div class="rf-grid">
                        <div class="sap-field rf-f rf-f--wide" data-f="customer_id">
                            <label class="sap-label" for="rf-customer">Cliente<span class="sap-label__req">*</span></label>
                            <select id="rf-customer" name="customer_id" class="sap-input" {{ $dis }} @if (! $isNew && $f['hasPayments']) data-locked="1" @endif>
                                <option value="">Sin elegir</option>
                                @foreach ($cfg['customers'] as $c)
                                    <option value="{{ $c['id'] }}" data-rfc="{{ $c['rfc'] }}" @selected((string) $form['customer_id'] === (string) $c['id'])>{{ $c['label'] }}</option>
                                @endforeach
                            </select>
                            @if (! $isNew && $f['hasPayments'] && $editing)<div class="sap-help">Con cobros aplicados el cliente ya no cambia.</div>@endif
                            <div class="rf-err" data-err="customer_id"></div>
                        </div>
                        <div class="sap-field rf-f rf-f--wide" data-f="quote_id">
                            <label class="sap-label rf-label--opt" for="rf-quote">Cotización de origen <span class="rf-opt">(opcional)</span></label>
                            <select id="rf-quote" name="quote_id" class="sap-input" {{ $dis }} data-f4-label="Cotización de origen (solo Aceptadas)">
                                <option value="">Sin cotización</option>
                                @foreach ($cfg['quotes'] as $q)
                                    <option value="{{ $q['id'] }}" @selected((string) $form['quote_id'] === (string) $q['id'])>{{ $q['number'] }} · {{ $q['customer'] }} · ${{ number_format($q['total'], 2) }} {{ $q['currency'] }}</option>
                                @endforeach
                                @if ($form['quote_id'] && ! collect($cfg['quotes'])->contains('id', $form['quote_id']))
                                    <option value="{{ $form['quote_id'] }}" selected>{{ $form['quote'] }}</option>
                                @endif
                            </select>
                            <div class="sap-help">Solo cotizaciones Aceptadas. Al elegirla se llenan cliente, moneda, subtotal, IVA y total.</div>
                            <div class="rf-err" data-err="quote_id"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="issue_date">
                            <label class="sap-label" for="rf-issue">Fecha de emisión<span class="sap-label__req">*</span></label>
                            <input type="date" id="rf-issue" name="issue_date" class="sap-input" value="{{ $form['issue_date'] }}" {{ $dis }} data-title="Fecha de emisión">
                            <div class="rf-err" data-err="issue_date"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="credit_days">
                            <label class="sap-label" for="rf-days">Días de crédito</label>
                            <input type="number" id="rf-days" name="credit_days" class="sap-input" min="0" max="3650" step="1" value="{{ $form['credit_days'] }}" {{ $dis }}>
                            <div class="sap-help">0 = contado. Calcula el vencimiento.</div>
                            <div class="rf-err" data-err="credit_days"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="due_date">
                            <label class="sap-label" for="rf-due">Vencimiento</label>
                            <input type="date" id="rf-due" name="due_date" class="sap-input" value="{{ $form['due_date'] }}" {{ $dis }} data-title="Vencimiento">
                            <div class="rf-err" data-err="due_date"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="currency">
                            <label class="sap-label" for="rf-cur">Moneda<span class="sap-label__req">*</span></label>
                            <select id="rf-cur" name="currency" class="sap-input" {{ $dis }}>
                                <option value="MXN" @selected($cur === 'MXN')>MXN · Peso mexicano</option>
                                <option value="USD" @selected($cur === 'USD')>USD · Dólar estadounidense</option>
                            </select>
                            <div class="rf-err" data-err="currency"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="exchange_rate" @if ($cur !== 'USD') hidden @endif>
                            <label class="sap-label" for="rf-rate">Tipo de cambio<span class="sap-label__req">*</span></label>
                            <input type="number" id="rf-rate" name="exchange_rate" class="sap-input" min="0.0001" step="0.0001" value="{{ $form['exchange_rate'] }}" {{ $dis }}>
                            <div class="rf-err" data-err="exchange_rate"></div>
                        </div>
                    </div>
                </div>
                <div class="rf-card">
                    <h2 class="rf-card__t">Importes</h2>
                    <div class="rf-grid">
                        <div class="sap-field rf-f" data-f="subtotal">
                            <label class="sap-label" for="rf-sub">Subtotal<span class="sap-label__req">*</span></label>
                            <input type="number" id="rf-sub" name="subtotal" class="sap-input rf-num-in" min="0" step="0.01" value="{{ $form['subtotal'] !== null ? number_format($form['subtotal'], 2, '.', '') : '' }}" {{ $dis }}>
                            <div class="rf-err" data-err="subtotal"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="tax_total">
                            <label class="sap-label" for="rf-tax">IVA</label>
                            <input type="number" id="rf-tax" name="tax_total" class="sap-input rf-num-in" min="0" step="0.01" value="{{ $form['tax_total'] !== null ? number_format($form['tax_total'], 2, '.', '') : '' }}" {{ $dis }}>
                            @if ($editing)<div class="sap-help"><button type="button" class="rf-link" data-iva16>Calcular 16 %</button></div>@endif
                            <div class="rf-err" data-err="tax_total"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="total">
                            <label class="sap-label" for="rf-total">Total</label>
                            <input type="number" id="rf-total" name="total" class="sap-input rf-num-in rf-num-in--total" min="0" step="0.01" value="{{ $form['total'] !== null ? number_format($form['total'], 2, '.', '') : '' }}" {{ $dis }}>
                            <div class="sap-help">Vacío = subtotal + IVA.@if (! $isNew && $am['paid'] > 0) No puede ser menor a lo pagado ({{ $money($am['paid']) }}).@endif</div>
                            <div class="rf-err" data-err="total"></div>
                        </div>
                        <div class="sap-field rf-f rf-f--full" data-f="notes">
                            <label class="sap-label" for="rf-notes">Notas</label>
                            <textarea id="rf-notes" name="notes" class="sap-textarea" rows="2" maxlength="5000" {{ $dis }}>{{ $form['notes'] }}</textarea>
                        </div>
                    </div>
                </div>
            </form>
            @unless ($isNew)
                <aside class="rf-card rf-side" aria-label="Saldo y antigüedad">
                    <h2 class="rf-card__t">Saldo</h2>
                    <dl class="rf-dl">
                        <dt>Total</dt><dd>{{ $money($am['total']) }}</dd>
                        <dt>Pagado</dt><dd>{{ $money($am['paid']) }}</dd>
                        <dt>Saldo</dt><dd class="is-strong">{{ $money($am['balance']) }}</dd>
                        @if ($cur !== 'MXN')<dt>Saldo en MXN</dt><dd>{{ $money($am['balance_mxn'], 'MXN') }}</dd>@endif
                        <dt>Antigüedad</dt><dd>{{ $am['age'] }}</dd>
                        <dt>Creó</dt><dd>{{ $f['createdBy'] }}</dd>
                    </dl>
                    @if ($cfg['canPay'])<button type="button" class="sap-btn sap-btn--primary rf-side__btn" data-act="pay">Registrar cobro</button>@endif
                </aside>
            @endunless
        </section>

        @unless ($isNew)
            {{-- ── Cobros aplicados ─────────────────────────────── --}}
            <section data-sap-tab-panel="cobros" class="rf-panel rf-panel--one" hidden>
                <div data-mt-host="cobros"><x-sap.mini-table :table="$payTable" /></div>
                <p class="rf-note">Cada cobro es un pago real (PAG-…) aplicado a esta cuenta. 📎 abre su comprobante. Para desaplicar un cobro usa Finanzas › Pagos.</p>
            </section>

            {{-- ── Comprobantes ─────────────────────────────────── --}}
            <section data-sap-tab-panel="comprobantes" class="rf-panel rf-panel--one" hidden>
                <div data-mt-host="comprobantes"><x-sap.mini-table :table="$attTable" /></div>
                <p class="rf-note">Se guardan en almacenamiento privado; solo los ve quien tiene permiso de Cuentas por cobrar. Doble clic o Ver abre la vista previa.</p>
            </section>

            {{-- ── Cobranza ─────────────────────────────────────── --}}
            <section data-sap-tab-panel="cobranza" class="rf-panel" hidden>
                <div class="rf-col">
                    <div data-mt-host="gestiones"><x-sap.mini-table :table="$actTable" /></div>
                </div>
                <aside class="rf-card rf-side" aria-label="Siguiente acción">
                    <h2 class="rf-card__t">Siguiente acción</h2>
                    <dl class="rf-dl">
                        <dt>Promesa de pago</dt>
                        <dd>{{ $f['next']['promise'] }}
                            @if ($f['next']['promise_status'])
                                @php $pt = $tones[$f['next']['promise_status'][1]]; @endphp
                                <span class="rf-pill rf-pill--sm" style="color: {{ $pt[0] }}; background: {{ $pt[1] }};">{{ $f['next']['promise_status'][0] }}</span>
                            @endif
                        </dd>
                        <dt>Saldo</dt><dd class="is-strong">{{ $money($am['balance']) }}</dd>
                        <dt>Días vencido</dt><dd @if ($am['days_overdue'] > 0) class="is-bad" @endif>{{ $am['days_overdue'] }}</dd>
                        <dt>Última gestión</dt><dd>{{ $f['next']['last'] }}</dd>
                        <dt>Responsable</dt><dd>{{ $f['next']['owner'] }}</dd>
                    </dl>
                    <div class="rf-soon">
                        <span><b>Recordatorios automáticos</b><br><span class="rf-soon__d">Correo o WhatsApp antes y después del vencimiento.</span></span>
                        <span class="sap-soon">Próximamente</span>
                    </div>
                </aside>
            </section>

            {{-- ── Factura (CFDI) ───────────────────────────────── --}}
            <section data-sap-tab-panel="factura" class="rf-panel rf-panel--one" hidden>
                <div class="rf-card">
                    <div class="rf-card__head">
                        <h2 class="rf-card__t">Factura (CFDI 4.0)</h2>
                        @if ($cfg['canEdit'])
                            <span class="rf-card__acts">
                                <button type="button" class="sap-btn" data-act="cfdi-xml">Adjuntar XML</button>
                                <button type="button" class="sap-btn" data-act="cfdi-pdf">Adjuntar PDF</button>
                                <button type="button" class="sap-btn sap-btn--primary" data-act="cfdi-save">Guardar datos del CFDI</button>
                            </span>
                        @endif
                    </div>
                    <div class="rf-warn" data-cfdi-warn @if (! $cfdi['warn']) hidden @endif role="alert">⚠ <span>{{ $cfdi['warn'] }}</span></div>
                    <form class="rf-grid" id="rfCfdi" novalidate autocomplete="off" onsubmit="return false">
                        <div class="sap-field rf-f rf-f--wide" data-f="uuid">
                            <label class="sap-label" for="rf-uuid">UUID (folio fiscal)</label>
                            <input type="text" id="rf-uuid" name="uuid" class="sap-input rf-mono" maxlength="36" placeholder="XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX" value="{{ $cfdi['uuid'] }}" @unless ($cfg['canEdit']) disabled @endunless>
                            <div class="rf-err" data-err="uuid"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="series_folio">
                            <label class="sap-label" for="rf-sf">Serie y folio</label>
                            <input type="text" id="rf-sf" name="series_folio" class="sap-input" maxlength="60" placeholder="Ej. A-1042" value="{{ $cfdi['series_folio'] }}" @unless ($cfg['canEdit']) disabled @endunless>
                            <div class="rf-err" data-err="series_folio"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="issue_date">
                            <label class="sap-label" for="rf-cfdi-date">Fecha de emisión</label>
                            <input type="date" id="rf-cfdi-date" name="issue_date" class="sap-input" value="{{ $cfdi['issue_date'] }}" data-title="Fecha de emisión del CFDI" @unless ($cfg['canEdit']) disabled @endunless>
                            <div class="rf-err" data-err="issue_date"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="receiver_rfc">
                            <label class="sap-label" for="rf-rfc">RFC receptor</label>
                            <input type="text" id="rf-rfc" name="receiver_rfc" class="sap-input rf-mono" maxlength="13" value="{{ $cfdi['receiver_rfc'] }}" @unless ($cfg['canEdit']) disabled @endunless>
                            <div class="rf-err" data-err="receiver_rfc"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="cfdi_use">
                            <label class="sap-label" for="rf-uso">Uso CFDI</label>
                            <select id="rf-uso" name="cfdi_use" class="sap-input" data-f4-url="{{ route('admin.sap-catalogs.index', 'cfdi-uses') }}" @unless ($cfg['canEdit']) disabled @endunless>
                                <option value="">Sin elegir</option>
                                @foreach ($cfg['cfdiUse'] as $k => $v)<option value="{{ $k }}" @selected($cfdi['cfdi_use'] === (string) $k)>{{ str_starts_with($v, (string) $k) ? $v : $k . ' · ' . $v }}</option>@endforeach
                                @if (($cfdi['cfdi_use'] ?? '') !== '' && ! array_key_exists($cfdi['cfdi_use'], $cfg['cfdiUse']))<option value="{{ $cfdi['cfdi_use'] }}" selected>{{ $cfdi['cfdi_use'] }} · (desactivado)</option>@endif
                            </select>
                            <div class="rf-err" data-err="cfdi_use"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="payment_method">
                            <label class="sap-label" for="rf-met">Método de pago</label>
                            <select id="rf-met" name="payment_method" class="sap-input" data-f4-url="{{ route('admin.sap-catalogs.index', 'sat-payment-methods') }}" @unless ($cfg['canEdit']) disabled @endunless>
                                @foreach ($cfg['cfdiMethod'] as $k => $v)<option value="{{ $k }}" @selected($cfdi['payment_method'] === (string) $k)>{{ str_starts_with($v, (string) $k) ? $v : $k . ' · ' . $v }}</option>@endforeach
                                @if (($cfdi['payment_method'] ?? '') !== '' && ! array_key_exists($cfdi['payment_method'], $cfg['cfdiMethod']))<option value="{{ $cfdi['payment_method'] }}" selected>{{ $cfdi['payment_method'] }} · (desactivado)</option>@endif
                            </select>
                            <div class="rf-err" data-err="payment_method"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="payment_form">
                            <label class="sap-label" for="rf-forma">Forma de pago</label>
                            <select id="rf-forma" name="payment_form" class="sap-input" data-f4-url="{{ route('admin.sap-catalogs.index', 'sat-payment-forms') }}" @unless ($cfg['canEdit']) disabled @endunless>
                                <option value="">Sin elegir</option>
                                @foreach ($cfg['cfdiForm'] as $k => $v)<option value="{{ $k }}" @selected($cfdi['payment_form'] === (string) $k)>{{ str_starts_with($v, (string) $k) ? $v : $k . ' · ' . $v }}</option>@endforeach
                                @if (($cfdi['payment_form'] ?? '') !== '' && ! array_key_exists($cfdi['payment_form'], $cfg['cfdiForm']))<option value="{{ $cfdi['payment_form'] }}" selected>{{ $cfdi['payment_form'] }} · (desactivado)</option>@endif
                            </select>
                            <div class="rf-err" data-err="payment_form"></div>
                        </div>
                        <div class="sap-field rf-f" data-f="total">
                            <label class="sap-label" for="rf-cfdi-total">Total del CFDI</label>
                            <input type="number" id="rf-cfdi-total" name="total" class="sap-input rf-num-in" min="0" step="0.01" value="{{ $cfdi['total'] !== null ? number_format($cfdi['total'], 2, '.', '') : '' }}" @unless ($cfg['canEdit']) disabled @endunless>
                            <div class="sap-help">Cuenta por cobrar: {{ $money($am['total']) }}</div>
                            <div class="rf-err" data-err="total"></div>
                        </div>
                    </form>
                </div>
                <div data-mt-host="cfdi-files"><x-sap.mini-table :table="$cfdiFilesTable" /></div>
                @if ($cfdi['payment_method'] === 'PPD')
                    <div class="rf-rep">
                        <div data-mt-host="reps"><x-sap.mini-table :table="$repTable" /></div>
                        <div class="rf-soon rf-soon--rep">
                            <span><b>Timbrar complemento de pago (REP)</b><br><span class="rf-soon__d">Aún no hay un PAC (proveedor de timbrado) conectado: los REP se listan como «Pendiente de timbrar» y se timbran fuera del sistema.</span></span>
                            <button type="button" class="sap-btn" disabled title="Próximamente: requiere un PAC conectado">Timbrar REP <span class="sap-soon">Próximamente</span></button>
                        </div>
                    </div>
                @else
                    <p class="rf-note">Con método PPD (pago en parcialidades o diferido) aquí se lista un complemento de pago (REP) por cada cobro.</p>
                @endif
            </section>
        @endunless
    </div>
</x-sap.page>
@endsection

@include('admin.receivables-v2._tour', ['mode' => $isNew ? 'crear' : $mode])

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/receivables-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/receivables-ficha.js')) }}"></script>
@endpush
