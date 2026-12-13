{{-- Encabezado de objeto de la ficha: foto, nombre, estatus, modo, favorito, datos clave y cifras/avance. --}}
@php
    $cover = $product->images->first();
    $statusLabel = $isCreate ? 'Borrador sin guardar' : ($product->is_active ? 'Activo' : 'Borrador · inactivo');
    $statusClass = $isCreate ? 'is-draft' : ($product->is_active ? 'is-ok' : 'is-draft');
    $modeLabel = ['ver' => 'Modo ver', 'editar' => 'Editando', 'crear' => 'Creando'][$mode];
    $primarySupplier = $product->suppliers->firstWhere('pivot.is_primary', true) ?? $product->suppliers->first();
    $availLabels = ['available' => 'Disponible', 'on_order' => 'Sobre pedido', 'out_of_stock' => 'Agotado'];
@endphp
<section class="sapf-objhead" id="sapfObjHead">
    <div class="sapf-objhead-photo" id="sapfHeadPhoto" tabindex="0" role="button"
         title="{{ $cover ? 'Ver imágenes' : 'Subir imagen' }}">
        @if ($cover)
            <img src="{{ $cover->url }}" alt="{{ $cover->alt_text ?: $product->name }}">
        @else
            <span class="sapf-objhead-photo-empty">Subir imagen</span>
        @endif
    </div>

    <div class="sapf-objhead-main">
        <div class="sapf-objhead-titlebar">
            <h1 class="sapf-objhead-title" id="sapfHeadTitle">{{ $isCreate ? 'Nuevo producto' : $product->name }}</h1>
            <span class="sapf-chip {{ $statusClass }}" id="sapfHeadStatus">{{ $statusLabel }}</span>
            <span class="sapf-chip is-mode" id="sapfHeadMode">{{ $modeLabel }}</span>
            <span class="sapf-chip is-warn" id="sapfDirtyPill" hidden>Cambios sin guardar</span>
            @unless ($isCreate)
                @if (\Illuminate\Support\Facades\Route::has('admin.products-v2.favorites.toggle'))
                    <button type="button" class="sapf-fav" id="sapfFav" data-url="{{ route('admin.products-v2.favorites.toggle') }}"
                            data-id="{{ $product->id }}" aria-pressed="false" title="Agregar a favoritos">☆</button>
                @endif
            @endunless

            {{-- Celular: Ver | Editar segmentado --}}
            @unless ($isCreate)
                <div class="sapf-segment" role="group" aria-label="Modo">
                    <a href="{{ route('admin.products-v2.show', ['id' => $product->id, 'modo' => 'ver']) }}"
                       class="{{ $isView ? 'is-on' : '' }}">Ver</a>
                    @if ($canEdit)
                        <a href="{{ route('admin.products-v2.show', ['id' => $product->id, 'modo' => 'editar']) }}"
                           class="{{ $mode === 'editar' ? 'is-on' : '' }}">Editar</a>
                    @endif
                </div>
            @endunless
        </div>

        <dl class="sapf-objhead-meta">
            <div><dt>Tipo</dt><dd id="sapfHeadTipo">{{ $currentType ? ($currentType['code'] . ' · ' . $currentType['name']) : 'Sin elegir' }}</dd></div>
            <div><dt>SKU</dt><dd id="sapfHeadSku">{{ $product->sku }}</dd></div>
            <div><dt>Marca</dt><dd id="sapfHeadBrand">{{ $product->brand->name ?? 'Sin elegir' }}</dd></div>
            <div><dt>Categoría</dt><dd id="sapfHeadCat">{{ $categoryPath ?: 'Sin elegir' }}</dd></div>
            <div><dt>Proveedor</dt><dd id="sapfHeadSupplier">
                @if ($primarySupplier)
                    {{ $primarySupplier->company_name }} · {{ $primarySupplier->pivot->sku ?: 'SKU pendiente' }}
                @else
                    Sin proveedor
                @endif
            </dd></div>
            @if ($boms->isNotEmpty())
                @php $bom = $boms->firstWhere('is_active', true) ?? $boms->first(); @endphp
                <div><dt>Lista de materiales</dt><dd>
                    <a href="{{ route('admin.boms.show', $bom->id) }}">v{{ $bom->version }}{{ $bom->is_active ? ' · vigente' : '' }}</a>
                    @if ($boms->count() > 1) <span class="sapf-muted">({{ $boms->count() }} versiones)</span> @endif
                </dd></div>
            @elseif (!$isCreate && \Illuminate\Support\Facades\Route::has('admin.boms.create'))
                <div><dt>Lista de materiales</dt><dd>
                    <a href="{{ route('admin.boms.create', ['product_id' => $product->id]) }}">Crear lista de materiales</a>
                </dd></div>
            @endif
        </dl>
    </div>

    <div class="sapf-objhead-side">
        @if ($isView)
            <div class="sapf-kpis">
                <div class="sapf-kpi">
                    <span class="sapf-kpi-label">Precio</span>
                    <strong>${{ number_format((float) $product->price, 2) }}</strong>
                    <span class="sapf-kpi-sub">{{ $product->currency }} · {{ $product->price_includes_tax ? 'IVA incluido' : 'más IVA' }}</span>
                </div>
                <div class="sapf-kpi {{ ($product->reorder_point !== null && $product->stock <= $product->reorder_point) ? 'is-bad' : '' }}">
                    <span class="sapf-kpi-label">Existencia</span>
                    <strong>{{ number_format((int) $product->stock) }} {{ $product->stock_unit }}</strong>
                    <span class="sapf-kpi-sub">
                        {{ $availLabels[$product->availability] ?? $product->availability }}
                        @if ($product->reorder_point !== null) · reorden en {{ $product->reorder_point }} @endif
                    </span>
                </div>
                @if ($canSeeCosts)
                    <div class="sapf-kpi" id="sapfKpiMargin">
                        <span class="sapf-kpi-label">Margen</span>
                        <strong data-margin-value>—</strong>
                        <span class="sapf-kpi-sub">Costo ${{ number_format((float) $product->cost, 2) }}</span>
                    </div>
                @endif
            </div>
        @else
            <div class="sapf-progress" id="sapfProgress">
                <span class="sapf-kpi-label">Avance</span>
                <div class="sapf-progress-bar" aria-hidden="true">
                    @for ($i = 0; $i < 5; $i++)<span></span>@endfor
                </div>
                <span class="sapf-progress-text" id="sapfProgressText">—</span>
            </div>
        @endif
    </div>
</section>
