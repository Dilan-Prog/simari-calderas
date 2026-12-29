{{-- Encabezado de objeto de la ficha (porte literal de Ficha.dc.html): foto 52 px, nombre, estatus con punto,
     modo, favorito, renglón de datos clave, cifras (Ver) o avance (Editar/Crear), y debajo las pestañas con la
     leyenda Completa / Pendiente. Los ids sapfHead* los actualiza products-ficha.js. --}}
@php
    $cover = $product->images->first();
    $statusLabel = $isCreate ? 'Borrador sin guardar' : ($product->is_active ? 'Activo' : 'Borrador · inactivo');
    $statusClass = $isCreate ? 'is-new' : ($product->is_active ? 'is-ok' : 'is-draft');
    $modeLabel = ['ver' => 'Modo ver', 'editar' => 'Editando', 'crear' => 'Creando'][$mode];
    $primarySupplier = $product->suppliers->firstWhere('pivot.is_primary', true) ?? $product->suppliers->first();
    $unitLabel = $product->stock_unit ? ($product->stock_unit === 'pieza' ? 'piezas' : $product->stock_unit) : 'piezas';
    $hv = fn ($t) => $t ? 'is-set' : 'is-empty';
    $typeTxt = $currentType ? ($currentType['code'] . ' · ' . $currentType['name']) : null;
    $supTxt = $primarySupplier ? ($primarySupplier->company_name . ' · ' . ($primarySupplier->pivot->sku ?: 'SKU pendiente')) : null;
    $lowStock = $product->reorder_point !== null && (int) $product->stock <= (int) $product->reorder_point;
@endphp
<section class="sapf-objhead" id="sapfObjHead">
    <div class="sapf-objhead-row">
        <button type="button" class="sapf-objhead-photo {{ $cover ? 'has-img' : '' }}" id="sapfHeadPhoto"
                title="{{ $cover ? 'Ver imágenes' : 'Subir imagen (o suelta aquí)' }}">
            @if ($cover)
                <img src="{{ $cover->url }}" alt="{{ $cover->alt_text ?: $product->name }}">
            @else
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
                <span class="sapf-objhead-photo-empty">Subir imagen</span>
            @endif
        </button>

        <div class="sapf-objhead-main">
            <div class="sapf-objhead-titlebar">
                <h1 class="sapf-objhead-title" id="sapfHeadTitle">{{ $isCreate ? 'Nuevo producto' : $product->name }}</h1>
                <span class="sapf-chip {{ $statusClass }}" id="sapfHeadStatus"><span class="sapf-chip-dot" aria-hidden="true"></span><span data-status-text>{{ $statusLabel }}</span><span id="sapfDirtyPill" hidden> · cambios sin guardar</span></span>
                <span class="sapf-chip is-mode is-{{ $mode }}" id="sapfHeadMode">
                    @if ($isView)
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    @elseif ($isCreate)
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg>
                    @else
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                    @endif
                    {{ $modeLabel }}
                </span>
                @unless ($isCreate)
                    @if (\Illuminate\Support\Facades\Route::has('admin.products-v2.favorites.toggle'))
                        <button type="button" class="sapf-fav" id="sapfFav" data-url="{{ route('admin.products-v2.favorites.toggle') }}"
                                data-id="{{ $product->id }}" aria-pressed="false" title="Agregar a favoritos">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 2 3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2Z"/></svg>
                        </button>
                    @endif
                @endunless

                {{-- Ver | Editar: lo arma la barra de acciones de <x-sap.page> (también en celular). --}}
            </div>

            <div class="sapf-objhead-meta">
                <span>Tipo <b id="sapfHeadTipo" class="{{ $hv($typeTxt) }}">{{ $typeTxt ?: 'Sin elegir' }}</b></span>
                <span>Nombre <b id="sapfHeadName" class="{{ $hv($product->name) }}">{{ $product->name ?: 'Sin nombre' }}</b></span>
                <span>SKU <b id="sapfHeadSku" class="is-mono {{ $hv($product->sku) }}">{{ $product->sku ?: '—' }}</b></span>
                <span>Marca <b id="sapfHeadBrand" class="{{ $hv($product->brand->name ?? null) }}">{{ $product->brand->name ?? 'Sin elegir' }}</b></span>
                <span>Categoría <b id="sapfHeadCat" class="{{ $hv($categoryPath) }}">{{ $categoryPath ?: 'Sin elegir' }}</b></span>
                <span class="sapf-objhead-sup" title="Proveedor: {{ $supTxt ?: 'Sin proveedor' }}">Proveedor <b id="sapfHeadSupplier" class="{{ $hv($supTxt) }}">{{ $supTxt ?: 'Sin proveedor' }}</b></span>
                {{-- Extra aprobado (D2): enlace a la lista de materiales. --}}
                @if ($boms->isNotEmpty())
                    @php $bom = $boms->firstWhere('is_active', true) ?? $boms->first(); @endphp
                    <span>Lista de materiales <a href="{{ route('admin.boms.show', $bom->id) }}">v{{ $bom->version }}{{ $bom->is_active ? ' · vigente' : '' }}</a>@if ($boms->count() > 1) <span class="sapf-muted">({{ $boms->count() }})</span>@endif</span>
                @elseif (!$isCreate && \Illuminate\Support\Facades\Route::has('admin.boms.create'))
                    <span>Lista de materiales <a href="{{ route('admin.boms.create', ['product_id' => $product->id]) }}">Crear</a></span>
                @endif
            </div>
        </div>

        @if ($isView)
            <div class="sapf-kpis">
                <div class="sapf-kpi" title="Precio de venta">
                    <span class="sapf-kpi-label">PRECIO</span>
                    <strong>${{ number_format((float) $product->price, 2) }}</strong>
                    <span class="sapf-kpi-sub">{{ $product->currency }} · {{ $product->price_includes_tax ? 'IVA incluido' : 'más IVA' }}</span>
                </div>
                <div class="sapf-kpi {{ $lowStock ? 'is-bad' : '' }}" title="Existencia y punto de reorden">
                    <span class="sapf-kpi-label">EXISTENCIA</span>
                    <strong>{{ number_format((int) $product->stock) }}</strong>
                    <span class="sapf-kpi-sub">{{ $unitLabel }} · reorden en {{ $product->reorder_point ?? '—' }}</span>
                </div>
                @if ($canSeeCosts)
                    <div class="sapf-kpi" id="sapfKpiMargin" title="Margen: (precio sin IVA − costo) ÷ precio sin IVA, igual que el desglose de Precio e inventario">
                        <span class="sapf-kpi-label">MARGEN</span>
                        <strong data-margin-value>—</strong>
                        <span class="sapf-kpi-sub">Costo ${{ number_format((float) $product->cost, 2) }}</span>
                    </div>
                @endif
            </div>
        @else
            <div class="sapf-progress" id="sapfProgress">
                <span class="sapf-progress-top"><span class="sapf-progress-label">AVANCE</span><span class="sapf-progress-right" id="sapfProgressRight">—</span></span>
                <span class="sapf-progress-text" id="sapfProgressText"><span class="sapf-progress-n" id="sapfProgressDone">0 de {{ $mediaSeoOptional ? 3 : 5 }}</span> secciones obligatorias completas</span>
                <span class="sapf-progress-bar" aria-hidden="true">
                    @for ($i = 0; $i < ($mediaSeoOptional ? 3 : 5); $i++)<span></span>@endfor
                </span>
            </div>
        @endif
    </div>

    <div class="sapf-tabsrow">
        <x-sap.tabs :tabs="$tabDefs" :active="$activeTab" page-key="products-ficha" />
        <span class="sapf-legend" title="Palomita verde: sección completa · Punto naranja: faltan campos obligatorios">
            <span><span class="sapf-legend-ok" aria-hidden="true"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>Completa</span>
            <span><span class="sapf-legend-dot" aria-hidden="true"></span>Pendiente</span>
        </span>
    </div>
</section>
