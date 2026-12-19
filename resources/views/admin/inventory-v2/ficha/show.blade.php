@extends('admin.layouts.master')

{{-- Ficha de existencias (Inventario v2): un producto en un almacén. Porte de Logistica-inventory.dc.html (pantalla
     ficha). Pestañas General (Datos + Valor del inventario), Existencias (stock por inventario), Kárdex (movimientos
     con saldo, lupa de SKU) e Historial (bitácora). Solo lectura: el stock cambia con documentos de inventario,
     movimientos de otros módulos o la edición masiva. --}}
@php
    use App\Http\Controllers\Backend\InventoryV2\InventoryCatalog as Cat;
    use App\Http\Controllers\Backend\WarehousesV2\WarehouseCatalog as WCat;

    $listUrl = route('admin.inventory-v2.index');
    $label = ($r['sku'] ? $r['sku'] . ' · ' : '') . $r['product'];
    $title = 'Existencias ' . $label;
    $breadcrumb = [
        ['label' => 'Logística y Almacén', 'url' => null],
        ['label' => 'Inventario', 'url' => $listUrl],
        ['label' => $r['sku'] ?: $r['product'], 'url' => null],
    ];
    $more = array_values(array_filter([
        ['print', 'Imprimir', 'Ctrl+P'],
        ! empty($links['reference']) ? ['reference', 'Abrir documento de referencia', ''] : null,
        ! empty($links['warehouse']) ? ['warehouse', 'Ver almacén ' . $r['wh_code'], ''] : null,
        $productUrl ? ['product', 'Ver producto', ''] : null,
    ]));
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de Inventario'],
        ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'group' => 2, 'href' => route('admin.inventory.docs.create'), 'permission' => ['inventory', 'create'], 'shortcut' => 'Ctrl+N', 'tooltip' => 'Crear documento de inventario'],
        ['id' => 'kardex', 'label' => 'Kárdex', 'icon' => 'flow', 'group' => 2, 'tooltip' => 'Ver kárdex del producto'],
        ['id' => 'bulk', 'label' => 'Edición masiva', 'icon' => 'import', 'group' => 2, 'href' => $links['bulk'], 'permission' => ['inventory', 'edit'], 'tooltip' => 'Edición masiva de stock del almacén ' . $r['wh_code']],
        ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 5, 'href' => $listUrl, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar en Inventario: regresa al listado'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
        ['id' => 'more', 'label' => 'Más', 'icon' => 'more', 'group' => 6, 'menu' => $more, 'tooltip' => 'Más acciones'],
    ];
    $IC = [
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'layers' => 'm12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83ZM2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17',
        'list' => 'M3 12h.01M3 18h.01M3 6h.01M8 12h13M8 18h13M8 6h13',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'box' => 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.3 7l8.7 5 8.7-5',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
    ];
    $low = $reorderPoint !== null && $r['stock'] <= $reorderPoint;
    $st = $r['free'] > 0 ? ['Disponible', 'ok'] : ($r['stock'] > 0 ? ['Todo reservado', 'warn'] : ['Sin stock', 'neu']);
    $tone = WCat::TONES[$st[1]];
    $counts = ['existencias' => $warehousesTable ? count($warehousesTable['rows']) : 0, 'kardex' => $kardex->count()];
    $money = fn ($n) => '$' . number_format((float) $n, 2);
    $config = [
        'kardexUrl' => Cat::showUrl($r['id']) . '?tab=kardex',
        'goUrl' => route('admin.inventory-v2.go'),
        'listUrl' => $listUrl,
        'warehouseId' => $r['warehouse_id'],
        'links' => array_filter($links + ['product' => $productUrl]),
    ];
@endphp

@section('title', $title . ' · Inventario')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/warehouses.css') }}?v={{ @filemtime(public_path('css/admin/sap/warehouses.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" mode="ver" module="Logística y Almacén › Inventario"
            :back="$listUrl" :up="$listUrl" :status="'Ficha de existencias en modo ver: ' . $label" status-tone="info"
            :classic-url="route('admin.inventory.index', ['warehouse_id' => $r['warehouse_id'], 'product_id' => $r['product_id']])" find-scope="existencias del producto">
    <x-slot:header>
        <section class="pvf-head" aria-label="Encabezado del registro">
            <div class="pvf-head__row">
                <div class="pvf-head__icon" aria-hidden="true" style="background: {{ WCat::tint($r['product_id']) }};"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $IC['box'] }}"></path></svg></div>
                <div class="pvf-head__main">
                    <span class="pvf-head__eyebrow">EXISTENCIAS · {{ $r['warehouse'] }}</span>
                    <div class="pvf-head__titlebar">
                        <h1 class="pvf-head__title">{{ $r['product'] }}</h1>
                        <span class="pvf-pill" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pvf-pill__dot" style="background: {{ $tone[2] }};"></span>{{ $st[0] }}</span>
                        <span class="pvf-pill pvf-pill--mode is-view"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC['eye'] }}"></path></svg>Modo ver</span>
                    </div>
                    <div class="pvf-head__keys">
                        <span>SKU <b>{{ $r['sku'] ?: '—' }}</b></span>
                        <span>Inventario <b>{{ $r['wh_code'] }}</b></span>
                        <span>Último movimiento <b>{{ $r['last_at'] ?: '—' }}</b></span>
                    </div>
                </div>
                <div class="pvf-head__chips">
                    <div class="pvf-numchip"><span class="pvf-numchip__l">STOCK</span><span class="pvf-numchip__v">{{ number_format($r['stock']) }}</span></div>
                    <div class="pvf-numchip"><span class="pvf-numchip__l">RESERVADO</span><span class="pvf-numchip__v">{{ number_format((float) $r['reserved']) }}</span></div>
                    <div class="pvf-numchip"><span class="pvf-numchip__l">LIBRE UTILIZACIÓN</span><span class="pvf-numchip__v">{{ number_format($r['free']) }}</span></div>
                </div>
            </div>
            <div class="pvf-head__tabsrow">
                <div class="pvf-tabs" role="tablist" aria-label="Secciones del registro" data-sap-tabs data-active="{{ $activeTab }}" data-page-key="inventory-ficha"
                     data-from-url="{{ request()->filled('tab') ? '1' : '0' }}">
                    @foreach ($tabs as $slug => [$tlabel, $icon])
                        @php $cnt = (int) ($counts[$slug] ?? 0); @endphp
                        <button type="button" class="pvf-tab" role="tab" id="sap-tab-{{ $slug }}" data-sap-tab="{{ $slug }}"
                                aria-selected="{{ $slug === $activeTab ? 'true' : 'false' }}" tabindex="{{ $slug === $activeTab ? '0' : '-1' }}">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $IC[$icon] }}"></path></svg>
                            {{ $tlabel }}
                            @if (isset($counts[$slug]))<span class="pvf-tab__count" @if ($cnt === 0) hidden @endif>{{ $cnt }}</span>@endif
                            <span data-sap-tab-badge hidden></span>
                        </button>
                    @endforeach
                </div>
            </div>
        </section>
    </x-slot:header>

    <div class="pvf" id="ivfRoot" data-mode="ver">
        <div class="pvf-main">
            @if (session('error'))
                <div class="pvf-err" role="alert"><span class="pvf-err__t">{{ session('error') }}</span></div>
            @endif

            {{-- General --}}
            <div class="pvf-panel" data-sap-tab-panel="general" @if ($activeTab !== 'general') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec is-main">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Datos de las existencias</span></div>
                        <div class="lg-kv">
                            <div class="lg-kv__row"><span class="lg-kv__k">Producto</span><span class="lg-kv__v">@if ($productUrl)<a href="{{ $productUrl }}">{{ $r['product'] }}</a>@else{{ $r['product'] }}@endif</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">SKU</span><span class="lg-kv__v">{{ $r['sku'] ?: '—' }}</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Inventario (almacén)</span><span class="lg-kv__v">@if (! empty($links['warehouse']))<a href="{{ $links['warehouse'] }}">{{ $r['warehouse'] }}</a>@else{{ $r['warehouse'] }}@endif</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Stock</span><span class="lg-kv__v">{{ number_format($r['stock']) }} {{ $r['unit'] }}</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Reservado (reservas activas)</span><span class="lg-kv__v">{{ number_format((float) $r['reserved']) }}</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Libre utilización</span><span class="lg-kv__v">{{ number_format($r['free']) }}</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Calidad</span><span class="lg-kv__v">0</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Bloqueado</span><span class="lg-kv__v">0</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Último movimiento</span><span class="lg-kv__v">{{ $r['last_at'] ?: '—' }}</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Notas del último movimiento</span><span class="lg-kv__v">{{ $r['notes'] ?: '—' }}</span></div>
                        </div>
                        <p class="lg-note">Libre utilización = stock − reservado. Calidad y Bloqueado aún no se registran en el sistema (se muestran en 0).</p>
                    </section>
                    <section class="pvf-sec is-side">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Valor del inventario</span></div>
                        <div class="lg-kv">
                            <div class="lg-kv__row"><span class="lg-kv__k">Costo unitario</span><span class="lg-kv__v">{{ $money($cost) }}</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Valor en este almacén</span><span class="lg-kv__v">{{ $money($value) }}</span></div>
                            <div class="lg-kv__row"><span class="lg-kv__k">Stock mínimo</span><span class="lg-kv__v" @if ($low) style="color: #a16207" @endif>{{ $reorderPoint !== null ? number_format($reorderPoint) : '—' }}</span></div>
                        </div>
                        @if ($low)<p class="lg-note">El stock está en o por debajo del punto de reorden del producto.</p>@endif
                    </section>
                </div>
            </div>

            {{-- Existencias: stock del producto por inventario --}}
            <div class="pvf-panel" data-sap-tab-panel="existencias" @if ($activeTab !== 'existencias') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec pvf-sec--tables is-main">
                        <x-sap.mini-table :table="$warehousesTable" />
                    </section>
                </div>
            </div>

            {{-- Kárdex: buscador de SKU (lupa) + movimientos con saldo --}}
            <div class="pvf-panel" data-sap-tab-panel="kardex" @if ($activeTab !== 'kardex') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec pvf-sec--tables is-main">
                        <div class="lg-finder">
                            <x-sap.f4-field name="kardex_product" id="ivfKardexProduct" label="Producto (SKU)" entity="products" :url="route('admin.inventory-v2.f4.products')"
                                            :value="$r['product_id']" :display="$label" title="Productos con existencias" placeholder="Busca por SKU o nombre" />
                            <span class="lg-finder__d">Elige otro producto con la lupa (F4) para ver su kárdex. El saldo se acumula por almacén.</span>
                        </div>
                        <x-sap.mini-table :table="$kardexTable" />
                    </section>
                </div>
            </div>

            {{-- Historial (bitácora de movimientos de este producto en este almacén) --}}
            <div class="pvf-panel" data-sap-tab-panel="historial" @if ($activeTab !== 'historial') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec is-main">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Historial</span><span class="pvf-sec__meta">Bitácora de inventario · {{ $r['warehouse'] }}</span></div>
                        @if ($history)
                            <ol class="pvf-tl">
                                @foreach ($history as $h)
                                    <li class="pvf-tl__item">
                                        <span class="pvf-tl__rail"><span class="pvf-tl__dot" style="background: {{ $h['dot'] }}"></span>@if (! $loop->last)<span class="pvf-tl__line"></span>@endif</span>
                                        <span class="pvf-tl__body">
                                            <span class="pvf-tl__what">{{ $h['what'] }}</span>
                                            <span class="pvf-tl__who">{{ $h['when_label'] }} · {{ $h['who'] }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <div class="pvf-sec__empty">Sin movimientos registrados todavía.</div>
                        @endif
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-sap.page>

<script>window.INVENTORY_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/inventory-v2-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/inventory-v2-ficha.js')) }}"></script>
@endpush
