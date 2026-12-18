@extends('admin.layouts.master')

{{-- Documento de inventario · Crear / Editar (Logistica-inventory.dc.html, aprobado 16 dic 2026).
     Pestañas: General (acceso SAP MI01) · Agregar Inventario (hoja de posiciones) · Kárdex (buscador de SKU) ·
     Conciliar inventario (mal contados + reconteo). La hoja vive en inventory-docs.js y viaja en items_json. --}}
@php
    use App\Models\InventoryDocument;
    use App\Support\SapDate;

    $d = $doc;
    $isCreate = $mode === 'crear';
    $posted = $d->isPosted();
    $ro = $posted;
    $indexUrl = route('admin.inventory.docs.index');
    $createUrl = route('admin.inventory.docs.create');
    $selfUrl = $isCreate ? $createUrl : route('admin.inventory.docs.edit', $d);
    $title = $isCreate ? 'Crear documento de inventario' : 'Documento ' . $d->number;
    $breadcrumb = [['label' => 'Logística', 'url' => null], ['label' => 'Gestión de materiales', 'url' => null],
        ['label' => 'Inventarios', 'url' => $indexUrl], ['label' => $isCreate ? 'Crear' : $d->number, 'url' => null]];

    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Inventarios'],
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'shortcut' => 'Ctrl+N', 'group' => 1, 'href' => $createUrl, 'permission' => ['inventory', 'create'], 'tooltip' => 'Crear otro documento de inventario'],
        ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'enabled' => ! $posted,
            'permission' => ['inventory', $isCreate ? 'create' : 'edit'], 'tooltip' => $posted ? 'Contabilizado: solo lectura' : 'Guardar el documento (Ctrl+S)'],
    ];
    if (! $isCreate) {
        $actions[] = ['id' => 'post', 'label' => 'Contabilizar diferencias', 'icon' => 'check', 'group' => 3, 'enabled' => ! $posted && ! $d->block_posting,
            'permission' => ['inventory', 'edit'], 'tooltip' => $posted ? 'Ya contabilizado' : ($d->block_posting ? 'Tiene «Bloqueo de contabilización» (General)' : 'Genera un ajuste de inventario por cada posición con diferencia')];
        $actions[] = ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 4, 'danger' => true, 'enabled' => ! $posted,
            'permission' => ['inventory', 'delete'], 'tooltip' => $posted ? 'Contabilizado: se anula con un ajuste contrario' : 'Eliminar el documento (solo sin contabilizar)'];
    }
    $actions[] = ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 5, 'href' => $selfUrl, 'tooltip' => 'Actualizar (F5)'];

    $st = InventoryDocument::STATUSES[$d->status ?: 'por_contar'];
    $tones = ['ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'], 'info' => ['#1d4ed8', '#e8effd', '#2563eb']];
    $tone = $tones[$st[1]] ?? $tones['info'];
    $wh = $warehouses->firstWhere('id', $d->warehouse_id);
    $nPos = $d->exists ? $d->items->count() : 0;

    $items = $d->exists ? $d->items : collect();
    $mal = $items->filter(fn ($i) => $i->difference() !== null && $i->difference() !== 0);
    $tabs = [
        ['key' => 'general', 'label' => 'General'],
        ['key' => 'posiciones', 'label' => 'Agregar Inventario', 'count' => $nPos],
        ['key' => 'kardex', 'label' => 'Kárdex', 'count' => count($kardex['rows'])],
        ['key' => 'conciliar', 'label' => 'Conciliar inventario', 'count' => $mal->count()],
    ];

    $kxTypes = ['entrada' => ['Entrada', 'ok'], 'salida' => ['Salida', 'bad'], 'trasS' => ['Traspaso salida', 'neu'], 'trasE' => ['Traspaso entrada', 'neu'],
        'ajuste' => ['Ajuste', 'warn'], 'reserva' => ['Reserva', 'info'], 'asignado' => ['Asignado', 'brand']];
    $kxCount = collect($kardex['rows'])->countBy('type');
    $kxTable = [
        'id' => 'kardex', 'title' => 'Movimientos del producto', 'openLabel' => 'el movimiento', 'footTotals' => false,
        'meta' => $kardex['found'] ? count($kardex['rows']) . ' movimientos · ' . ($kxCount['entrada'] ?? 0) . ' entradas · ' . ($kxCount['salida'] ?? 0) . ' salidas · '
            . (($kxCount['trasS'] ?? 0) + ($kxCount['trasE'] ?? 0)) . ' traspasos · ' . ($kxCount['reserva'] ?? 0) . ' reservas · ' . ($kxCount['asignado'] ?? 0) . ' asignados · saldo por centro y almacén' : 'Sin producto seleccionado',
        'columns' => [['label' => 'FECHA', 'type' => 'date'], ['label' => 'CENTRO'], ['label' => 'ALMACÉN'], ['label' => 'TIPO'],
            ['label' => 'CANTIDAD', 'right' => true, 'type' => 'number'], ['label' => 'SALDO', 'right' => true, 'type' => 'number'], ['label' => 'REFERENCIA']],
        'rows' => collect($kardex['rows'])->map(fn ($r) => ['cells' => [
            ['v' => $r['date'], 'mono' => true], ['v' => $r['center']], ['v' => $r['wh']],
            ['v' => $kxTypes[$r['type']][0] ?? $r['type'], 'chip' => $kxTypes[$r['type']][1] ?? 'neu'],
            ['v' => $r['signed'] ? (($r['qty'] > 0 ? '+' : '−') . abs($r['qty'])) : (string) $r['qty'], 'n' => $r['qty']],
            ['v' => (string) $r['balance'], 'n' => $r['balance']], ['v' => $r['ref']],
        ]])->values()->all(),
    ];

    $concTable = [
        'id' => 'conciliacion', 'title' => 'Productos mal contados', 'openLabel' => 'la posición', 'footTotals' => false,
        'meta' => $mal->count() . ' con diferencia · Teórico = stock del sistema',
        'columns' => [['label' => 'SKU'], ['label' => 'DESCRIPCIÓN'], ['label' => 'LOTE'], ['label' => 'TEÓRICO', 'right' => true, 'type' => 'number'],
            ['label' => 'CONTADO', 'right' => true, 'type' => 'number'], ['label' => 'RECONTEO', 'right' => true, 'type' => 'number'],
            ['label' => 'DIFERENCIA', 'right' => true, 'type' => 'number'], ['label' => 'ESTADO']],
        'rows' => $mal->map(function ($i) {
            $df = $i->difference();
            $state = $i->is_new_product ? ['Alta nueva', 'brand'] : ($df > 0 ? ['Sobrante', 'warn'] : ['Faltante', 'bad']);
            return ['cells' => [
                ['v' => $i->sku, 'mono' => true, 'bold' => true], ['v' => $i->description ?: '—'], ['v' => $i->lot ?: '—'],
                ['v' => (string) $i->book_qty, 'n' => $i->book_qty], ['v' => (string) $i->counted_qty, 'n' => $i->counted_qty],
                ['v' => $i->recount_qty === null ? '—' : (string) $i->recount_qty, 'n' => $i->recount_qty], ['v' => ($df > 0 ? '+' : '') . $df, 'n' => $df],
                ['v' => $state[0], 'chip' => $state[1]],
            ]];
        })->values()->all(),
    ];
    $cuadran = $items->filter(fn ($i) => $i->difference() === 0)->count();
    $sinContar = $items->filter(fn ($i) => $i->finalQty() === null)->count();

    $opt = fn ($arr) => collect($arr)->mapWithKeys(fn ($v, $k) => [$k => $k . ' · ' . $v])->all();
    $whOpts = $warehouses->mapWithKeys(fn ($w) => [$w->id => $w->code])->all();
    $val = fn ($k, $def = null) => old($k, $d->{$k} ?? $def);
@endphp

@section('title', $title . ' · Inventarios')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-ficha.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/inventory-docs.css') }}?v={{ @filemtime(public_path('css/admin/sap/inventory-docs.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$isCreate ? 'crear' : 'editar'" module="Logística › Inventarios"
            :back="$indexUrl" :up="$indexUrl" find-scope="datos del documento" :f4-selects="true" :sap-dates="true"
            :status="session('success') ?: session('error') ?: ((isset($errors) && $errors->any()) ? $errors->first() : null)" :status-tone="(session('error') || (isset($errors) && $errors->any())) ? 'bad' : 'ok'">
    <x-slot:header>
        <section class="pyf-head" aria-label="Encabezado del documento de inventario">
            <div class="pyf-head__row">
                <div class="pyf-head__tile" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8v8l9 5 9-5V8ZM3 8l9 5 9-5M12 13v8"></path></svg></div>
                <div class="pyf-head__main">
                    <span class="pyf-head__eyebrow">{{ $isCreate ? 'CREAR DOCUMENTO DE INVENTARIO · ACCESO' : 'EDITAR DOCUMENTO DE INVENTARIO' }}</span>
                    <div class="pyf-head__titlebar">
                        <h1 class="pyf-head__title">{{ $isCreate ? 'Nuevo documento de inventario' : 'Documento ' . $d->number }}</h1>
                        <span class="pyf-chip" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pyf-chip__dot" style="background: {{ $tone[2] }};"></span>{{ $st[0] }}</span>
                        <span class="pyf-chip" style="color: #c2410c; background: #fff4ec;">{{ $isCreate ? '+ Creando' : ($posted ? 'Solo lectura' : 'Editando') }}</span>
                    </div>
                    <div class="pyf-head__keys">
                        <span>Número de inventario <b class="pyf-mono">{{ $isCreate ? 'Al guardar' : $d->number }}</b></span>
                        <span>Fecha documento <b>{{ SapDate::d($d->doc_date) }}</b></span>
                        <span>Recuento planificado <b>{{ SapDate::d($d->plan_date) }}</b></span>
                        <span>Centro / Almacén <b>{{ $d->center }} / {{ $wh?->code ?? '—' }}</b></span>
                    </div>
                </div>
                <div class="pyf-head__chips">
                    <div class="pyf-kpi"><span class="pyf-kpi__l">POSICIONES</span><span class="pyf-kpi__v" data-ivd-npos>{{ $nPos }}</span></div>
                    @unless ($isCreate)<div class="pyf-kpi"><span class="pyf-kpi__l">CON DIFERENCIA</span><span class="pyf-kpi__v" style="color: {{ $mal->count() ? '#b91c1c' : '#15803d' }};">{{ $mal->count() }}</span></div>@endunless
                </div>
            </div>
            <x-sap.tabs class="pyf-tabs" :tabs="$tabs" active="{{ request('tab', 'general') }}" page-key="inventory-doc" />
        </section>
    </x-slot:header>

    <div class="ivd" id="ivdRoot">
        @if ($posted)
            <div class="ivd-band" role="status"><b>Contabilizado</b> el {{ SapDate::dt($d->posted_at) }}: el documento es de solo lectura. Para corregirlo se registra un ajuste contrario.</div>
        @elseif ($d->block_posting)
            <div class="ivd-band ivd-band--warn" role="status"><b>Bloqueo de contabilización</b> activo: quítalo en General para poder contabilizar las diferencias.</div>
        @endif

        <form id="ivdForm" method="POST" action="{{ $isCreate ? route('admin.inventory.docs.store') : route('admin.inventory.docs.update', $d) }}" autocomplete="off" novalidate>
            @csrf
            @unless ($isCreate) @method('PUT') @endunless
            <input type="hidden" name="items_json" id="ivdItems" value="">

            {{-- ===== General: acceso estilo SAP ===== --}}
            <div class="pyf-secs" data-sap-tab-panel="general">
                <section class="pyf-sec pyf-sec--wide ivd-sap" aria-label="Fechas">
                    <div class="ivd-body">
                        <div class="ivd-row"><label for="fld-doc_date">Fecha documento<span class="pyf-req">&nbsp;*</span></label>
                            <input id="fld-doc_date" name="doc_date" type="date" class="pyf-in" data-sap-date data-title="Fecha documento" value="{{ SapDate::iso($val('doc_date')) }}" @disabled($ro)></div>
                        <div class="ivd-row"><label for="fld-plan_date">Fecha planif. recuento<span class="pyf-req">&nbsp;*</span></label>
                            <input id="fld-plan_date" name="plan_date" type="date" class="pyf-in" data-sap-date data-title="Fecha planificada de recuento" value="{{ SapDate::iso($val('plan_date')) }}" @disabled($ro)></div>
                    </div>
                </section>
                <section class="pyf-sec pyf-sec--wide ivd-sap" aria-label="Lugar del inventario">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Lugar del inventario</span></div>
                    <div class="ivd-body">
                        <div class="ivd-row"><label for="fld-center">Centro<span class="pyf-req">&nbsp;*</span></label>
                            <select id="fld-center" name="center" class="pyf-in" data-f4-title="Seleccionar centro" @disabled($ro)>
                                @foreach ($opt(InventoryDocument::CENTERS) as $k => $l)<option value="{{ $k }}" @selected((string) $val('center', '1000') === (string) $k)>{{ $l }}</option>@endforeach
                            </select></div>
                        <div class="ivd-row"><label for="fld-warehouse_id">Almacén<span class="pyf-req">&nbsp;*</span></label>
                            <select id="fld-warehouse_id" name="warehouse_id" class="pyf-in" data-f4-title="Seleccionar almacén" @disabled($ro)>
                                <option value="">Selecciona…</option>
                                @foreach ($warehouses as $w)<option value="{{ $w->id }}" data-name="{{ $w->name }}" @selected((string) $val('warehouse_id') === (string) $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach
                            </select>
                            @unless ($ro)
                                <span class="ivd-row__x">
                                    @if (auth()->user()?->hasPermission('inventory', 'create'))<button type="button" class="ivd-mini ivd-mini--add" data-ivd-wh="new" title="Dar de alta un almacén (se crea con la siguiente clave)">+ Nuevo almacén</button>@endif
                                    @if (auth()->user()?->hasPermission('inventory', 'edit'))<button type="button" class="ivd-mini" data-ivd-wh="edit" title="Cambiar el nombre del almacén elegido (la clave se conserva)">✎ Editar almacén</button>@endif
                                </span>
                            @endunless
                        </div>
                        <div class="ivd-row"><label for="fld-special_stock">Stock especial</label>
                            <select id="fld-special_stock" name="special_stock" class="pyf-in" data-f4-title="Seleccionar stock especial" @disabled($ro)>
                                <option value="">Sin stock especial</option>
                                @foreach ($opt(InventoryDocument::SPECIAL_STOCK) as $k => $l)<option value="{{ $k }}" @selected((string) $val('special_stock') === (string) $k)>{{ $l }}</option>@endforeach
                            </select></div>
                    </div>
                </section>
                <section class="pyf-sec pyf-sec--wide ivd-sap" aria-label="Otras especificaciones">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Otras especificaciones</span></div>
                    <div class="ivd-body">
                        @foreach ([['block_posting', 'Bloqueo de contabilización', false], ['freeze_book', 'Fijar valores de libros', false], ['batches', 'Inventario por lotes', true]] as [$k, $l, $def])
                            <div class="ivd-row"><label for="fld-{{ $k }}">{{ $l }}</label>
                                <span><input type="hidden" name="{{ $k }}" value="0"><label class="ivd-check"><input id="fld-{{ $k }}" type="checkbox" name="{{ $k }}" value="1" @checked((bool) old($k, $d->exists ? $d->{$k} : $def)) @disabled($ro)> Sí</label></span></div>
                        @endforeach
                        <div class="ivd-row"><label for="fld-inv_reference">Referencia del inventario</label>
                            <input id="fld-inv_reference" name="inv_reference" class="pyf-in pyf-mono" maxlength="60" value="{{ $val('inv_reference') }}" @disabled($ro)></div>
                        <div class="ivd-row"><label for="fld-group_code">Grupo de inventario</label>
                            <select id="fld-group_code" name="group_code" class="pyf-in" data-f4-title="Seleccionar grupo de inventario" @disabled($ro)>
                                <option value="">Sin grupo</option>
                                @foreach ($opt(InventoryDocument::GROUPS) as $k => $l)<option value="{{ $k }}" @selected((string) $val('group_code') === (string) $k)>{{ $l }}</option>@endforeach
                            </select></div>
                        <div class="ivd-row"><label for="fld-notes">Notas</label>
                            <input id="fld-notes" name="notes" class="pyf-in" maxlength="1000" value="{{ $val('notes') }}" @disabled($ro)></div>
                    </div>
                </section>
            </div>
        </form>

        {{-- ===== Agregar Inventario: hoja de posiciones ===== --}}
        <div class="pyf-secs" data-sap-tab-panel="posiciones" hidden>
            <section class="pyf-sec pyf-sec--wide" aria-label="Posiciones del documento">
                <div class="pyf-sec__h"><span class="pyf-sec__t">Posiciones del documento</span></div>
                <div class="ivd-sheet"><table id="ivdGrid" data-ivd-grid="pos">
                    <thead><tr><th>#</th><th>SKU <span class="pyf-req">*</span></th><th>Descripción</th><th>Lote</th><th class="is-r">Cantidad</th><th><span class="sap-sr-only">Quitar</span></th></tr></thead>
                    <tbody></tbody>
                </table></div>
                <div class="ivd-foot">
                    @unless ($ro)<button type="button" class="ivd-btn" data-ivd-add="pos">+ Agregar fila</button>@endunless
                    <span class="ivd-foot__sum" data-ivd-sum="pos"></span>
                </div>
            </section>
        </div>

        {{-- ===== Kárdex ===== --}}
        <div class="pyf-secs" data-sap-tab-panel="kardex" hidden>
            <section class="pyf-sec pyf-sec--wide" aria-label="Buscar producto">
                <div class="pyf-sec__h"><span class="pyf-sec__t">Buscar producto</span></div>
                <form class="ivd-finder" method="GET" action="{{ $selfUrl }}" id="ivdKxForm">
                    <input type="hidden" name="tab" value="kardex">
                    <label for="ivdKx">SKU</label>
                    <span class="ivd-sku {{ ($kardex['sku'] ?? '') !== '' && ! $kardex['found'] ? 'is-bad' : '' }}">
                        <input id="ivdKx" name="kx" value="{{ $kardex['sku'] ?? '' }}" autocomplete="off" title="Escribe el SKU y Enter, o F4 / lupa para buscarlo">
                        <button type="button" class="ivd-lupa" data-ivd-kx-f4 aria-label="Buscar SKU (F4)" title="Buscar SKU (F4)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14ZM20 20l-3.5-3.5"></path></svg></button>
                    </span>
                    <span class="ivd-finder__desc {{ ($kardex['sku'] ?? '') !== '' && ! $kardex['found'] ? 'is-bad' : '' }}">{{ $kardex['found'] ? $kardex['name'] : (($kardex['sku'] ?? '') !== '' ? 'SKU no encontrado · usa la lupa (F4)' : 'Escribe el SKU o búscalo con la lupa (F4)') }}</span>
                    <button type="submit" class="ivd-btn">Ejecutar</button>
                </form>
            </section>
            <section class="pyf-sec pyf-sec--wide" aria-label="Movimientos del producto">
                <x-sap.mini-table :table="$kxTable" />
            </section>
        </div>

        {{-- ===== Conciliar inventario ===== --}}
        <div class="pyf-secs" data-sap-tab-panel="conciliar" hidden>
            <section class="pyf-sec pyf-sec--wide" aria-label="Productos mal contados · reconteo">
                <div class="pyf-sec__h"><span class="pyf-sec__t">Productos mal contados · reconteo</span>
                    <span style="margin-left:auto;font-size:12px;color:#4b5563;">Teórico = stock del sistema en el almacén · captura el reconteo en Cantidad</span></div>
                <div class="ivd-sheet"><table data-ivd-grid="rec">
                    <thead><tr><th>#</th><th>SKU</th><th>Descripción</th><th>Lote</th><th class="is-r">Teórico</th><th class="is-r">Contado</th><th class="is-r">Reconteo</th><th class="is-r">Diferencia</th></tr></thead>
                    <tbody></tbody>
                </table></div>
                <div class="ivd-foot"><span class="ivd-foot__sum" data-ivd-sum="rec"></span></div>
            </section>
            <section class="pyf-sec" aria-label="Productos mal contados (guardado)">
                <x-sap.mini-table :table="$concTable" />
            </section>
            <section class="pyf-sec pyf-sec--side" aria-label="Resumen">
                <div class="pyf-sec__h"><span class="pyf-sec__t">Resumen</span></div>
                <div class="ivd-kv">
                    <span>Posiciones</span><b>{{ $nPos }}</b>
                    <span>Cuadran</span><b style="color:#15803d">{{ $cuadran }}</b>
                    <span>Con diferencia</span><b style="color:{{ $mal->count() ? '#b91c1c' : '#17191c' }}">{{ $mal->count() }}</b>
                    <span>Sin contar</span><b>{{ $sinContar }}</b>
                    <span>SKU nuevos (alta pendiente)</span><b>{{ $items->where('is_new_product', true)->count() }}</b>
                </div>
                <div class="ivd-note">La tabla y el resumen se calculan con lo guardado. «Contabilizar diferencias» (barra de acciones) genera un ajuste por cada posición del catálogo con diferencia.</div>
            </section>
        </div>

        @unless ($isCreate)
            <form id="ivdPost" method="POST" action="{{ route('admin.inventory.docs.post', $d) }}" hidden>@csrf</form>
        @endunless
    </div>
</x-sap.page>
@endsection

@push('scripts')
    <script>window.IVD_CONFIG = @json($config + ['readonly' => $ro]);</script>
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/inventory-docs.js') }}?v={{ @filemtime(public_path('js/admin/sap/inventory-docs.js')) }}"></script>
@endpush
