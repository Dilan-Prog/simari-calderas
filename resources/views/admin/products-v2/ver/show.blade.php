@extends('admin.layouts.master')

{{--
    Producto en modo ver — objeto SAP de solo lectura (tablero 15 · ProductoVer.dc.html).
    Solo pinta $page (App\Services\Products\ProductObjectPage::build, contrato en
    side-session-notes/…/contrato-producto-modo-ver.md); no lleva lógica de negocio.
    Estilos: css/admin/sap/products-ver.css · comportamiento: js/admin/sap/products-ver.js
--}}

@php
    use Illuminate\Support\Facades\Route as R;

    $h = $page['header'] ?? [];
    $perm = $page['perm'] ?? [];
    $pid = $h['id'] ?? null;

    // Íconos del diseño (const FI de ProductoVer.dc.html)
    $fi = [
        'info'  => 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.3 7l8.7 5 8.7-5',
        'img'   => 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM21 15l-3.09-3.09a2 2 0 0 0-2.82 0L6 21',
        'price' => 'M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
        'org'   => 'M20 10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2.5a1 1 0 0 1-.8-.4l-.9-1.2A1 1 0 0 0 15 3h-2a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM20 21a1 1 0 0 0 1-1v-3a1 1 0 0 0-1-1h-2.9a1 1 0 0 1-.88-.55l-.42-.85a1 1 0 0 0-.92-.6H13a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM3 5a2 2 0 0 0 2 2h3M3 3v13a2 2 0 0 0 2 2h3',
        'spec'  => 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
        'block' => 'M3 3h7v9H3ZM14 3h7v5h-7ZM14 12h7v9h-7ZM3 16h7v5H3Z',
        'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
        'lock'  => 'M19 11H5a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2ZM7 11V7a5 5 0 0 1 10 0v4',
        'eye'   => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'doc'   => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4',
    ];
    // Pestaña → ícono por omisión (PV_TABS)
    $tabIcon = ['informacion' => 'info', 'imagenes' => 'img', 'precio' => 'price', 'organizacion' => 'org',
        'especificaciones' => 'spec', 'bloques' => 'block', 'registro' => 'clock'];

    $tabs = $page['tabs'] ?? [];
    $tabKeys = array_column($tabs, 'key');
    $activeTab = (string) request()->query('tab', '');
    if (! in_array($activeTab, $tabKeys, true)) $activeTab = $tabKeys[0] ?? 'informacion';
    $tabLabel = collect($tabs)->firstWhere('key', $activeTab)['label'] ?? '';

    $listUrl = $h['listUrl'] ?? (R::has('admin.products-v2.index') ? route('admin.products-v2.index') : url('/admin/productos-v2'));

    // Barra de acciones del diseño: Atrás | Editar · Copiar · Eliminar | Historial | Actualizar · Imprimir · Vista previa
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'arrow-left', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $listUrl,
            'iconOnly' => true, 'tooltip' => 'Atrás: regresa a la vista general de Productos'],
    ];
    if (! empty($perm['canEdit']) && ! empty($h['editUrl'])) {
        // id propio (no «edit») para que la página no lo convierta en el segmentado Ver | Editar: en el diseño es un botón naranja.
        $actions[] = ['id' => 'pv-edit', 'label' => 'Editar', 'icon' => 'pencil', 'shortcut' => 'Ctrl+E', 'group' => 2, 'primary' => true,
            'href' => $h['editUrl'], 'tooltip' => 'Editar: abre el producto para cambiarlo'];
    }
    if (! empty($perm['canCreate'])) {
        $actions[] = ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'shortcut' => 'Ctrl+D', 'group' => 2,
            'tooltip' => 'Copiar: crear un producto nuevo a partir de este'];
    }
    if (! empty($perm['canDelete'])) {
        $actions[] = ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 2, 'danger' => true,
            'tooltip' => 'Eliminar: pide confirmación antes de mandar a la papelera'];
    }
    if (! empty($h['historyUrl'])) $actions[] = ['id' => 'history', 'label' => 'Historial', 'icon' => 'history', 'shortcut' => 'Ctrl+Shift+H', 'group' => 3,
        'href' => $h['historyUrl'] ?? null, 'tooltip' => 'Historial: todos los cambios del producto'];
    $actions[] = ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 4, 'iconOnly' => true,
        'tooltip' => 'Actualizar: vuelve a leer el producto'];
    $actions[] = ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 4, 'iconOnly' => true,
        'tooltip' => 'Imprimir la ficha (Ctrl+P)'];
    $actions[] = ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'eye', 'group' => 4, 'iconOnly' => true,
        'enabled' => ! empty($h['storeUrl']),
        'tooltip' => ! empty($h['storeUrl']) ? 'Vista previa en la tienda' : 'Vista previa: el producto no tiene página en la tienda'];

    $breadcrumb = [
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => $listUrl],
        ['label' => $h['sku'] ?? '', 'url' => null],
    ];

    $verConfig = [
        'id'         => $pid,
        'sku'        => $h['sku'] ?? '',
        'storeUrl'   => $h['storeUrl'] ?? null,
        'copyUrl'    => R::has('admin.products-v2.create') ? route('admin.products-v2.create') . '?from=' . $pid : null,
        'updated'    => $h['updated'] ?? '',
        'tabs'       => collect($tabs)->map(fn ($t) => ['key' => $t['key'], 'label' => $t['label']])->values(),
    ];
@endphp

@section('title', ($h['name'] ?? 'Producto') . ' · Productos')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-ver.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-ver.css')) }}">
@endpush

@section('content')
<x-sap.page :f4-selects="true" :sap-dates="true" :title="$h['name'] ?? ''" :breadcrumb="$breadcrumb" :actions="$actions" mode="ver" module="Ecommerce › Productos"
            :back="$listUrl" :up="$listUrl" :status-meta="'?tab=' . $activeTab" find-scope="datos del producto">
    <x-slot:header>
        @include('admin.products-v2.ver._header')
    </x-slot:header>

    <div class="pv-body" id="pvRoot" data-pv-id="{{ $pid }}">
        @if (! empty($lock))
            <div class="pv-lock" id="sapfLockBanner" role="status">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fi['lock'] }}"></path></svg>
                <span><b>{{ $lock['by'] ?? 'Otro usuario' }} está editando este producto{{ !empty($lock['since']) ? ' desde las ' . $lock['since'] : '' }}.</b>
                    Lo que ves puede cambiar al guardar.@if (!empty($lock['tab'])) Pestaña que tiene abierta: {{ $lock['tab'] }}.@endif</span>
            </div>
        @endif

        @foreach ($tabs as $t)
            <div role="tabpanel" id="pv-panel-{{ $t['key'] }}" aria-labelledby="pv-tab-{{ $t['key'] }}" data-pv-panel="{{ $t['key'] }}"
                 @if ($t['key'] !== $activeTab) hidden @endif>
                @includeIf('admin.products-v2.ver._tab_' . $t['key'])
            </div>
        @endforeach
    </div>

    {{-- Chip «Solo lectura» de la barra de acciones: products-ver.js lo pone junto a la ruta. --}}
    <template id="pvReadOnlyChip">
        <span class="pv-ro" title="Solo lectura: usa «Editar» para cambiar el producto"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fi['lock'] }}"></path></svg>Solo lectura</span>
    </template>
</x-sap.page>
@if (! empty($perm['canDelete']))
    @includeIf('admin.products-v2.partials.delete-dialog', ['deleteProduct' => $product ?? null])
@endif
<script>window.SAP_VER_CONFIG = @json($verConfig);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/products-ver.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-ver.js')) }}"></script>
    @if (! empty($perm['canDelete']))
        <script src="{{ asset('js/admin/sap/products-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-delete.js')) }}"></script>
    @endif
@endpush
