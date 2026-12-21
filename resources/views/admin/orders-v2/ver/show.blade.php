@extends('admin.layouts.master')

{{--
    Requisición (antes Pedido) en modo ver — objeto SAP de solo lectura (PedidoVer.dc.html).
    Barra por estado: Aprobar / Rechazar… (Revisión) · Crear Orden de Compra (Aprobada, naranja) · Crear entrega (parcial)
    (con OC y pendiente) · Cambiar estado · Generar servicio. Debajo del encabezado va el «Flujo de documentos» ($page['flow']).
    Solo pinta $page (App\Services\Orders\OrderObjectPage::build); no lleva lógica de negocio.
    Estilos: css/admin/sap/orders-ver.css · comportamiento: js/admin/sap/orders-ver.js

    ===== Forma de $page que consume esta vista (todo con ?? → «—» si falta) =====
    Copia: scratchpad/orders-ver-shape.md
    Importes: número (se formatea "$1,234.56") o texto ya formateado. Fechas: texto ya formateado.
    tone: 'ok' | 'warn' | 'bad' | 'info' | 'neu'.
    ROW (fila etiqueta/valor): {l, v, sub?, mono?, strong?(bool|600|700|800), strike?, tone?, pill?{fg,bg,dot}, chips?[{t,tip?,tone?}], href?}

    $page = [
      'header' => [
        'id', 'number' => 'PED-2026-0057',
        'status' => ['key', 'label', 'tone'],          // estado mostrado (Borrador si is_draft)
        'isDraft' => bool,
        'customer' => ['id', 'name', 'rfc', 'href'|null] | null,
        'quote' => ['id', 'number', 'href'|null, 'date'|null] | null,   // cotización origen
        'po' => ['number', 'href'|null] | null,                        // OC del cliente
        'warehouse' => ['code', 'name'] | null,
        'updated', 'updatedBy', 'currency' => 'MXN',
      ],
      'urls' => ['index', 'delivery' => POST entregas|null, 'status'|null, 'approve'|null, 'reject'|null, 'purchaseOrder'|null, 'history'|null, 'print'|null],
      'perm' => ['canEdit' => bool, 'canPurchase' => bool],
      'flow' => ['steps' => [[key, label, tone, done, current]], 'cards' => [[k, t, f, st, tone, d, href?, tab?]], 'note'],
      'purchase' => ['rows' => [[id, number, supplier, order_date_txt, expected_txt, status_label, status_tone, total, href, items]], 'lines' => [...]],
      'today' => 'Y-m-d' (opcional),
      'tiles' => [ ['l', 'v', 's', 'tone'?(ok|warn|bad|info|link), 'bar'?(0..100), 'tab'?, 'href'?] ×6 ],
         // Total · Partidas · Avance de entrega · Pendiente por entregar · Fecha de entrega · Cotización origen
      'tabs' => [ ['key' => resumen|partidas|ordenes|entregas|documentos|servicio|registro, 'label', 'count'?] ],
      'summary' => ['general' => [ROW], 'customer' => [ROW], 'delivery' => [ROW], 'totals' => [ROW]],
      'items' => [
        'rows' => [[ 'id', 'pos', 'sku', 'name', 'unit', 'is_service', 'qty_ordered', 'qty_delivered', 'qty_pending',
                     'progress_pct', 'warehouse_code', 'delivery_date', 'unit_price'|null, 'amount'|null,
                     'situation' => ['label', 'tone'], 'legacy_delivered' ]],
        'total' => ['lines', 'qty_ordered', 'qty_delivered', 'qty_pending', 'progress_pct', 'amount'],
      ],
      'deliveries' => [
        'rows' => [[ 'date', 'remision'|null, 'pos', 'name', 'qty', 'unit', 'user', 'warehouse_code'|null ]],   // más reciente primero
        'legacy' => int, 'pendingTotal' => int, 'canRegister' => bool,
      ],
      'documents' => [[ 'type', 'number', 'href'|null, 'date'|null, 'amount'|null, 'detail', 'status' => ['label', 'tone'] ]],
      'service' => [ 'status' => ['label', 'tone'], 'rows' => [ROW], 'items' => [['pos', 'sku', 'name', 'qty', 'tech']], 'href'|null ] | null,
      'log' => [ 'rows' => [ROW], 'changes' => [[ 'date', 'user', 'event', 'before'|null, 'after', 'tone', 'detail' ]] ],  // más reciente primero
      'statuses' => [[ 'key', 'label', 'tone', 'hint', 'disabled' => bool, 'why'|null, 'needsReason' => bool ]],
    ];
--}}

@php
    use Illuminate\Support\Facades\Route as R;

    $h = $page['header'] ?? [];
    $perm = $page['perm'] ?? [];
    $urls = $page['urls'] ?? [];
    $oid = $h['id'] ?? null;
    $number = (string) ($h['number'] ?? '');
    $cur = (string) ($h['currency'] ?? 'MXN');

    // Tonos (PD_SIT / PD_ST del diseño): [fg, bg, dot]
    $tonePal = [
        'ok'   => ['fg' => '#15803d', 'bg' => '#e6f4ea', 'dot' => '#16a34a'],
        'warn' => ['fg' => '#a16207', 'bg' => '#fef3c7', 'dot' => '#f59e0b'],
        'bad'  => ['fg' => '#b91c1c', 'bg' => '#fde8e8', 'dot' => '#dc2626'],
        'info' => ['fg' => '#1d4ed8', 'bg' => '#e8effd', 'dot' => '#2563eb'],
        'neu'  => ['fg' => '#4b5563', 'bg' => '#f0f1f3', 'dot' => '#9ca3af'],
        'brand' => ['fg' => '#c2410c', 'bg' => '#ffedd5', 'dot' => '#ea580c'],
    ];
    $toneAlias = ['good' => 'ok', 'success' => 'ok', 'warning' => 'warn', 'danger' => 'bad', 'error' => 'bad',
        'neutral' => 'neu', 'muted' => 'neu', 'default' => 'neu', 'blue' => 'info', 'primary' => 'info'];
    $pill = function ($tone) use ($tonePal, $toneAlias) {
        $t = (string) ($tone ?? 'neu');
        $t = $toneAlias[$t] ?? $t;
        return $tonePal[$t] ?? $tonePal['neu'];
    };
    // Importe: número → "$1,234.56"; texto se respeta; vacío → «—».
    $money = function ($n) {
        if ($n === null || $n === '') return '—';
        if (! is_numeric($n)) return (string) $n;
        $n = (float) $n;
        return ($n < 0 ? '−' : '') . '$' . number_format(abs($n), 2);
    };
    // Cantidad: entero sin decimales; texto se respeta; vacío → «—».
    $qty = function ($n) {
        if ($n === null || $n === '') return '—';
        if (! is_numeric($n)) return (string) $n;
        return number_format((float) $n, fmod((float) $n, 1) ? 2 : 0);
    };
    $txt = fn ($v) => ($v === null || $v === '') ? '—' : (string) $v;

    // Íconos (const FI del diseño, lucide 24 × 24)
    $fi = [
        'info'  => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'list'  => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'truck' => 'M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14M7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM17 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
        'doc'   => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        'svc'   => 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
        'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
        'eye'   => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'lock'  => 'M19 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2ZM7 11V7a5 5 0 0 1 10 0v4',
        'order' => 'M16 3h5v5M8 3H3v5M12 22v-8.3a4 4 0 0 0-1.172-2.872L3 3M15 9l6-6',
        'cart'  => 'M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4ZM3 6h18M16 10a4 4 0 0 1-8 0',
    ];
    $tabIcon = ['resumen' => 'info', 'partidas' => 'list', 'ordenes' => 'cart', 'entregas' => 'truck', 'documentos' => 'doc', 'servicio' => 'svc', 'registro' => 'clock'];

    $defaultTabs = [
        ['key' => 'resumen', 'label' => 'Resumen'], ['key' => 'partidas', 'label' => 'Partidas'],
        ['key' => 'ordenes', 'label' => 'Órdenes de compra'], ['key' => 'entregas', 'label' => 'Entregas'], ['key' => 'documentos', 'label' => 'Documentos'],
        ['key' => 'servicio', 'label' => 'Servicio técnico'], ['key' => 'registro', 'label' => 'Registro'],
    ];
    $tabs = ! empty($page['tabs']) ? $page['tabs'] : $defaultTabs;
    $tabKeys = array_column($tabs, 'key');
    $activeTab = (string) request()->query('tab', '');
    if (! in_array($activeTab, $tabKeys, true)) $activeTab = $tabKeys[0] ?? 'resumen';

    $listUrl = $urls['index'] ?? (R::has('admin.orders-v2.index') ? route('admin.orders-v2.index') : url('/admin/pedidos-v2'));
    $canEdit = ! empty($perm['canEdit']);
    $flow = $page['flow'] ?? null;

    // Estado / entregas para las acciones
    $stKey = (string) ($h['status']['key'] ?? '');
    $isCancelled = in_array($stKey, ['cancelado', 'cancelled', 'canceled', 'rechazado'], true);
    $dl = $page['deliveries'] ?? [];
    $itemRows = $page['items']['rows'] ?? [];
    $pendingItems = collect($itemRows)->filter(fn ($i) => empty($i['is_service']) && (float) ($i['qty_pending'] ?? 0) > 0)->values();
    $canRegister = array_key_exists('canRegister', $dl) ? (bool) $dl['canRegister'] : (! $isCancelled && $pendingItems->isNotEmpty());
    $statuses = $page['statuses'] ?? [];

    // Barra de acciones del diseño (PedidoVer): Atrás | Aprobar · Rechazar… · Crear Orden de Compra · Crear entrega (parcial) ·
    // Cambiar estado · Generar servicio | Historial | Actualizar · Imprimir. Sin Editar: la requisición viene de la cotización.
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'arrow-left', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $listUrl,
            'iconOnly' => true, 'tooltip' => 'Atrás: regresa a la vista general de Requisiciones'],
    ];
    if ($canEdit && ! empty($urls['approve'])) {
        $actions[] = ['id' => 'ov-approve', 'label' => 'Aprobar', 'icon' => 'check', 'group' => 2, 'primary' => true,
            'tooltip' => 'Aprobar: pasa la requisición de Revisión a Aprobada'];
    }
    if ($canEdit && ! empty($urls['reject'])) {
        $actions[] = ['id' => 'ov-reject', 'label' => 'Rechazar…', 'icon' => 'close', 'group' => 2,
            'tooltip' => 'Rechazar: pide el motivo (ayuda de búsqueda F4)'];
    }
    if (! empty($urls['purchaseOrder'])) {
        $actions[] = ['id' => 'ov-po', 'label' => 'Crear Orden de Compra', 'icon' => 'package', 'group' => 2,
            'tooltip' => 'Crear Orden de Compra: abre la pantalla de la OC con las posiciones pendientes de esta requisición'];
    }
    if ($canEdit) {
        $actions[] = ['id' => 'ov-delivery', 'label' => 'Crear entrega (parcial)', 'icon' => 'package', 'group' => 2,
            'enabled' => $canRegister,
            'tooltip' => $canRegister ? 'Crear entrega (parcial): elige cuánto entregar de cada posición con pendiente'
                : ($dl['why'] ?? ($isCancelled ? 'La requisición está ' . mb_strtolower($h['status']['label'] ?? 'cancelada') : 'No hay material pendiente de entregar'))];
        $actions[] = ['id' => 'ov-status', 'label' => 'Cambiar estado', 'icon' => 'flow', 'group' => 2,
            'tooltip' => 'Cambiar estado: Revisión o Cancelada a mano; los demás los pone el flujo'];
    }
    if ($canEdit && ! empty($urls['service'])) {
        $svcNum = $page['service']['number'] ?? null;
        $actions[] = ['id' => 'ov-service', 'label' => 'Generar servicio', 'icon' => 'technician', 'group' => 2,
            'tooltip' => $svcNum ? 'La requisición ya tiene el servicio técnico ' . $svcNum . ' · lo muestra en la pestaña Servicio técnico'
                : 'Generar servicio: crea la orden de servicio técnico de la requisición con sus técnicos'];
    }
    // Reseñas de productos: «Pedir reseña» (enlace /r/{token} de la requisición; diálogo en js/admin/product-reviews-request.js).
    $rvRequest = $oid && \App\Support\ProductReviews::supported() && auth()->user()?->hasPermission('sales-orders', 'edit')
        ? route('admin.product-reviews.request.prepare', ['sales', $oid]) : null;
    if ($rvRequest) {
        $actions[] = ['id' => 'rv-request', 'label' => 'Pedir reseña', 'icon' => 'star', 'group' => 3,
            'tooltip' => 'Pedir reseña: genera el enlace para que el cliente califique los productos entregados'];
    }
    if (! empty($urls['history'])) {
        $actions[] = ['id' => 'history', 'label' => 'Historial', 'icon' => 'history', 'group' => 3,
            'href' => $urls['history'], 'tooltip' => 'Historial: todos los cambios de la requisición'];
    }
    $actions[] = ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 4, 'iconOnly' => true,
        'tooltip' => 'Actualizar: vuelve a leer la requisición'];
    $actions[] = ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 4, 'iconOnly' => true,
        'tooltip' => 'Imprimir / PDF de la requisición (Ctrl+P)'];

    $breadcrumb = [
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Requisiciones', 'url' => $listUrl],
        ['label' => $number !== '' ? $number : '—', 'url' => null],
    ];

    $verConfig = [
        'id'       => $oid,
        'number'   => $number,
        'status'   => $h['status'] ?? null,
        'today'    => $page['today'] ?? null,
        'urls'     => [
            'delivery' => $urls['delivery'] ?? null,
            'approve'  => $urls['approve'] ?? null,
            'reject'   => $urls['reject'] ?? null,
            'purchaseOrder' => $urls['purchaseOrder'] ?? null,
            'f4'       => R::has('admin.sap.f4.search') ? route('admin.sap.f4.search') : null,
            'status'   => $urls['status'] ?? null,
            'service'  => $urls['service'] ?? null,
            'print'    => $urls['print'] ?? null,
        ],
        'canEdit'     => $canEdit,
        'canRegister' => $canRegister,
        'cancelled'   => $isCancelled,
        'rejectReasons' => $page['rejectReasons'] ?? [],
        'warehouses' => $page['warehouses'] ?? [],
        'nextDelivery' => $dl['next'] ?? null,
        'flash' => $page['flash'] ?? null,
        'pending'  => $pendingItems->map(fn ($i) => [
            'id' => $i['id'] ?? null, 'pos' => (string) ($i['pos'] ?? ''), 'sku' => (string) ($i['sku'] ?? ''),
            'name' => (string) ($i['name'] ?? ''), 'unit' => (string) ($i['unit'] ?? ''),
            'ordered' => (float) ($i['qty_ordered'] ?? 0), 'delivered' => (float) ($i['qty_delivered'] ?? 0),
            'pending' => (float) ($i['qty_pending'] ?? 0),
        ])->values(),
        'statuses' => collect($statuses)->map(fn ($s) => [
            'key' => $s['key'] ?? null, 'label' => $s['label'] ?? ($s['key'] ?? ''), 'hint' => $s['hint'] ?? '',
            'disabled' => ! empty($s['disabled']), 'why' => $s['why'] ?? null,
            'needsReason' => ! empty($s['needsReason']) || in_array($s['key'] ?? '', ['cancelado', 'cancelled'], true),
            'dot' => $pill($s['tone'] ?? 'neu')['dot'],
        ])->values(),
        'tabs'     => collect($tabs)->map(fn ($t) => ['key' => $t['key'], 'label' => $t['label'] ?? $t['key']])->values(),
    ];
@endphp

@section('title', ($number !== '' ? 'Requisición ' . $number : 'Requisición') . ' · Requisiciones')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/orders-ver.css') }}?v={{ @filemtime(public_path('css/admin/sap/orders-ver.css')) }}">
@endpush

@section('content')
<x-sap.page :title="'Requisición ' . $number" :breadcrumb="$breadcrumb" :actions="$actions" mode="ver" module="Ventas y CRM › Requisiciones"
            :back="$listUrl" :up="$listUrl" :status-meta="'?tab=' . $activeTab" find-scope="datos de la requisición">
    <x-slot:header>
        @include('admin.orders-v2.ver._header')
    </x-slot:header>

    <div class="ov-body" id="ovRoot" data-ov-id="{{ $oid }}">
        @foreach ($tabs as $t)
            <div role="tabpanel" id="ov-panel-{{ $t['key'] }}" aria-labelledby="ov-tab-{{ $t['key'] }}" data-ov-panel="{{ $t['key'] }}"
                 @if ($t['key'] !== $activeTab) hidden @endif>
                @includeIf('admin.orders-v2.ver._tab_' . $t['key'])
            </div>
        @endforeach
    </div>

    {{-- Chip «Solo lectura» de la barra de acciones: orders-ver.js lo pone junto a la ruta. --}}
    <template id="ovReadOnlyChip">
        <span class="ov-ro" title="Solo lectura: la requisición viene de una cotización aceptada; se cambia con Aprobar, Rechazar, la orden de compra y las entregas"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fi['lock'] }}"></path></svg>Solo lectura</span>
    </template>
</x-sap.page>
<script>window.SAP_ORDER_VER = @json($verConfig);</script>
@include('admin.orders-v2.ver._actions', ['page' => $page])
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/orders-ver.js') }}?v={{ @filemtime(public_path('js/admin/sap/orders-ver.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/orders-ver-more.js') }}?v={{ @filemtime(public_path('js/admin/sap/orders-ver-more.js')) }}"></script>
@endpush

@if ($rvRequest ?? null)
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/admin/sap/product-reviews.css') }}?v={{ @filemtime(public_path('css/admin/sap/product-reviews.css')) }}">
    @endpush
    @push('scripts')
        <span data-rv-request="{{ $rvRequest }}" hidden></span>
        <script src="{{ asset('js/admin/product-reviews-request.js') }}?v={{ @filemtime(public_path('js/admin/product-reviews-request.js')) }}"></script>
    @endpush
@endif
