{{-- Pestaña 1 · Información básica --}}
@php
    $prefillSupplier = $product->getAttribute('prefill_supplier');
@endphp
<section class="sapf-panel" data-sap-tab-panel="informacion" id="sapfPanelInformacion">
    <div class="sapf-grid-main">
        <div class="sapf-card">
            <h2 class="sapf-card-title">Datos generales</h2>

            <div class="sapf-field is-wide" id="fld-name" data-field="name" data-tab="informacion" data-required>
                <label for="sapfName">Nombre del producto <span class="sapf-req">*</span></label>
                <input type="text" id="sapfName" name="name" maxlength="255" value="{{ $product->name }}" data-track autocomplete="off">
                <p class="sapf-help">Así aparece en la tienda, cotizaciones y facturas.</p>
            </div>

            @if ($hasMaterialTypes)
                <div class="sapf-field sapf-f4wrap" id="fld-material_type_id" data-field="material_type_id" data-tab="informacion" data-required>
                    <x-sap.f4-field id="f4-material_type_id" :disabled="$isView" name="material_type_id" label="Tipo de material" entity="material-types"
                        :value="$currentType['id'] ?? null"
                        :display="$currentType ? ($currentType['code'] . ' · ' . $currentType['name']) : null"
                        required clear-label="Limpiar tipo" />
                    <p class="sapf-help">
                        <span class="sapf-badge" id="sapfTipoBadge">{{ $currentType ? 'Asignado' : 'Sugerido por la categoría' }}</span>
                        Define qué se pide: un Servicio no lleva existencia.
                        <button type="button" class="sapf-link" id="sapfTipoSuggest" hidden>Usar sugerido</button>
                    </p>
                </div>
            @endif

            <div class="sapf-row">
                <div class="sapf-field" id="fld-sku" data-field="sku" data-tab="informacion">
                    <label for="sapfSku">SKU <span class="sapf-req">*</span>
                        <span class="sapf-badge">{{ $isCreate ? 'Automático' : 'Asignado' }}</span></label>
                    <input type="text" id="sapfSku" name="sku" value="{{ $product->sku }}" readonly class="is-locked">
                </div>
                <div class="sapf-field" id="fld-model" data-field="model" data-tab="informacion">
                    <label for="sapfModel">Modelo</label>
                    <input type="text" id="sapfModel" name="model" maxlength="100" value="{{ $product->model }}" data-track>
                </div>
            </div>

            <div class="sapf-field is-wide" id="fld-slug" data-field="slug" data-tab="informacion">
                <label for="sapfSlug">Slug (URL)
                    <span class="sapf-badge" id="sapfSlugBadge">{{ $isCreate ? 'Sugerido del nombre' : 'Asignado' }}</span>
                    <button type="button" class="sapf-link" id="sapfSlugSuggest" hidden>Usar sugerido</button>
                </label>
                <input type="text" id="sapfSlug" name="slug" maxlength="200" value="{{ $product->slug }}" data-track
                       data-manual="{{ $isCreate ? '0' : '1' }}" autocomplete="off">
                <p class="sapf-help">…/producto/<span id="sapfSlugPreview">{{ $product->slug ?: 'slug' }}</span></p>
            </div>

            <div class="sapf-row">
                <div class="sapf-field sapf-f4wrap" id="fld-brand_id" data-field="brand_id" data-tab="informacion" data-required>
                    <x-sap.f4-field id="f4-brand_id" :disabled="$isView" name="brand_id" label="Marca" entity="brands" :value="$product->brand_id"
                        :display="$product->brand->name ?? null" required clear-label="Limpiar marca" />
                </div>
                <div class="sapf-field sapf-f4wrap" id="fld-category_id" data-field="category_id" data-tab="informacion" data-required>
                    <x-sap.f4-field id="f4-category_id" :disabled="$isView" name="category_id" label="Categoría principal" entity="categories" :value="$product->category_id"
                        :display="$categoryPath ?: null" required clear-label="Limpiar categoría" help="Define specs y bloques" />
                </div>
            </div>

            @if ($isCreate)
                <div class="sapf-row">
                    <div class="sapf-field sapf-f4wrap" id="fld-primary_supplier_id" data-field="primary_supplier_id" data-tab="informacion">
                        <x-sap.f4-field id="f4-primary_supplier_id" :disabled="$isView" name="primary_supplier_id" label="Proveedor" entity="suppliers"
                            :value="$prefillSupplier['id'] ?? null" :display="$prefillSupplier['label'] ?? null"
                            clear-label="Limpiar proveedor" />
                        <p class="sapf-help">Queda como proveedor principal. Después puedes agregar más en Organización.</p>
                    </div>
                    <div class="sapf-field" id="fld-primary_supplier_sku" data-field="primary_supplier_sku" data-tab="informacion">
                        <label for="sapfSupplierSku">SKU del proveedor
                            <button type="button" class="sapf-link" id="sapfUseInternalSku">Usar SKU interno</button></label>
                        <input type="text" id="sapfSupplierSku" name="primary_supplier_sku" maxlength="100" data-track
                               placeholder="Elige proveedor primero" {{ empty($prefillSupplier) ? 'disabled' : '' }}>
                    </div>
                </div>
            @endif

            <div class="sapf-field is-wide" id="fld-short_description" data-field="short_description" data-tab="informacion">
                <label for="sapfShort">Descripción corta</label>
                <textarea id="sapfShort" name="short_description" rows="2" maxlength="500" data-track data-counter="500">{{ $product->short_description }}</textarea>
                <p class="sapf-help"><span data-counter-for="sapfShort">0</span> / 500</p>
            </div>

            <div class="sapf-field is-wide" id="fld-description" data-field="description" data-tab="informacion">
                <label for="sapfLong">Descripción completa</label>
                <div class="sapf-rte-toolbar" data-rte-for="sapfLong">
                    <button type="button" data-rte="b" title="Negritas"><b>B</b></button>
                    <button type="button" data-rte="i" title="Cursiva"><i>I</i></button>
                    <button type="button" data-rte="ul" title="Lista">• Lista</button>
                    <button type="button" data-rte="a" title="Enlace">Enlace</button>
                    <button type="button" data-rte="var" title="Insertar variable">{ } Variables</button>
                </div>
                <textarea id="sapfLong" name="description" rows="8" data-track>{{ $product->description }}</textarea>
                <p class="sapf-help">Acepta HTML. Variables: {marca}, {modelo}, {sku}…</p>
            </div>
        </div>

        <aside class="sapf-side">
            @if ($isCreate)
                <div class="sapf-card">
                    <h3 class="sapf-card-title">Empezar desde otro producto</h3>
                    <p class="sapf-help">Copia marca, categoría, proveedor, precio, costo, unidad, entrega, descripción corta, meta descripción, etiquetas y especificaciones. No copia nombre, SKU, SKU del proveedor ni imágenes.</p>
                    @if ($fromProduct)
                        <p class="sapf-note is-ok">Plantilla aplicada desde <strong>{{ $fromProduct->sku }} · {{ $fromProduct->name }}</strong> · revisa el precio.</p>
                    @endif
                    <button type="button" class="sapf-btn" id="sapfFromProduct">Elegir producto…</button>
                </div>
            @endif

            <div class="sapf-card">
                <h3 class="sapf-card-title">Lo obligatorio</h3>
                <ul class="sapf-checklist" id="sapfChecklist"></ul>
            </div>

            <div class="sapf-card">
                <h3 class="sapf-card-title">Disponibilidad</h3>
                <div class="sapf-field" id="fld-availability" data-field="availability" data-tab="informacion">
                    <label for="sapfAvail">Disponibilidad</label>
                    <select id="sapfAvail" name="availability" data-track>
                        @foreach (['available' => 'Disponible', 'on_order' => 'Sobre pedido', 'out_of_stock' => 'Agotado'] as $val => $lbl)
                            <option value="{{ $val }}" @selected(($product->availability ?? 'available') === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sapf-field" id="fld-lead_time_text" data-field="lead_time_text" data-tab="informacion" data-show-if-avail="on_order">
                    <label for="sapfLead">Tiempo de entrega (sobre pedido)</label>
                    <input type="text" id="sapfLead" name="lead_time_text" maxlength="150" value="{{ $product->lead_time_text }}" data-track
                           placeholder="Ej. 2 a 3 semanas">
                </div>
                <p class="sapf-help">«Borrador» no es una disponibilidad: es un producto inactivo (Activo apagado en Organización, o «Guardar como borrador»).</p>
            </div>
        </aside>
    </div>
</section>
