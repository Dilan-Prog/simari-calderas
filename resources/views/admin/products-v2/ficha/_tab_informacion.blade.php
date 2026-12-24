{{-- Pestaña 1 · Información básica --}}
@php
    $prefillSupplier = $product->getAttribute('prefill_supplier');
@endphp
<section class="sapf-panel" data-sap-tab-panel="informacion" id="sapfPanelInformacion">
    <div class="sapf-grid-main">
        <div class="sapf-card has-bar">
            <div class="sapf-card-bar">
                <h2 class="sapf-card-title">Datos generales</h2>
                <span class="sapf-card-note"><span class="sapf-req">*</span> obligatorio</span>
            </div>
            <div class="sapf-card-body sapf-grid3">

            <div class="sapf-field is-span2" id="fld-name" data-field="name" data-tab="informacion" data-required>
                <label for="sapfName">Nombre del producto <span class="sapf-req">*</span></label>
                <input type="text" id="sapfName" name="name" maxlength="255" value="{{ $product->name }}" data-track autocomplete="off">
                <p class="sapf-help">Así aparece en la tienda, cotizaciones y facturas. Del nombre se sugieren el slug y el título SEO.</p>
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

                <div class="sapf-field" id="fld-sku" data-field="sku" data-tab="informacion">
                    <span class="sapf-labelrow"><label for="sapfSku">SKU <span class="sapf-req">*</span></label>
                        <span class="sapf-badge is-info" @if ($isCreate) title="Lo asigna el sistema al abrir «Crear»: el siguiente consecutivo después del último producto." @endif>{{ $isCreate ? 'Automático' : 'Asignado' }}</span></span>
                    <input type="text" id="sapfSku" name="sku" value="{{ $product->sku }}" readonly class="is-locked is-mono" aria-required="true" aria-describedby="msg-sku" title="{{ $isCreate ? 'Consecutivo automático: no se edita' : 'El SKU no se cambia' }}">
                    @if ($isCreate)<p class="sapf-help" id="msg-sku" title="Formato ALMC-0000: consecutivo del último producto + 1. Obligatorio y único (máx. 100). Solo lectura.">Consecutivo automático · ALMC-0000</p>@else<p class="sapf-help" id="msg-sku">No se cambia: lo usan cotizaciones y facturas.</p>@endif
                </div>

            <div class="sapf-field" id="fld-slug" data-field="slug" data-tab="informacion">
                <span class="sapf-labelrow"><label for="sapfSlug">Slug (URL)</label>
                    <span class="sapf-badge is-info" id="sapfSlugBadge">{{ $isCreate ? 'Sugerido del nombre' : 'Asignado' }}</span>
                    <button type="button" class="sapf-link" id="sapfSlugSuggest" hidden>Usar sugerido</button>
                </span>
                <input type="text" id="sapfSlug" name="slug" maxlength="200" value="{{ $product->slug }}" data-track
                       data-manual="{{ $isCreate ? '0' : '1' }}" autocomplete="off">
                <p class="sapf-help">…/producto/<b class="sapf-slugshow" id="sapfSlugPreview">{{ $product->slug ?: 'slug' }}</b></p>
                @unless ($isCreate)
                    @php
                        $oldUrls = ($product->slug && \Illuminate\Support\Facades\Schema::hasTable('redirects'))
                            ? \App\Models\Redirect::where('new_path', '/producto/' . $product->slug)->orderByDesc('updated_at')->pluck('old_path')
                            : collect();
                    @endphp
                    <label class="sapf-slugredir" id="fld-redirect_old_slug" data-field="redirect_old_slug" data-tab="informacion">
                        <input type="checkbox" name="redirect_old_slug" value="1" data-bool data-track checked @disabled($isView)>
                        Si cambia el slug, redirigir la URL anterior a la nueva (301)
                    </label>
                    @if ($oldUrls->isNotEmpty())
                        <p class="sapf-help sapf-oldurls">Redirigen aquí:
                            @foreach ($oldUrls->take(5) as $u)<code>{{ $u }}</code>@endforeach
                            @if ($oldUrls->count() > 5) y {{ $oldUrls->count() - 5 }} más @endif
                            @if (\Illuminate\Support\Facades\Route::has('admin.redirects-v2.index'))
                                · <a href="{{ route('admin.redirects-v2.index', ['q' => '/producto/' . $product->slug]) }}">Administrar</a>
                            @endif
                        </p>
                    @endif
                @endunless
            </div>

                <div class="sapf-field sapf-f4wrap" id="fld-brand_id" data-field="brand_id" data-tab="informacion" data-required>
                    <x-sap.f4-field id="f4-brand_id" :disabled="$isView" name="brand_id" label="Marca" entity="brands" allow-create :value="$product->brand_id"
                        :display="$product->brand->name ?? null" required clear-label="Limpiar marca" placeholder="Selecciona una marca… (F4)" />
                    <p class="sapf-help">F4 o lupa: buscar o crear</p>
                </div>
                <div class="sapf-field sapf-f4wrap" id="fld-category_id" data-field="category_id" data-tab="informacion" data-required>
                    <x-sap.f4-field id="f4-category_id" :disabled="$isView" name="category_id" label="Categoría principal" entity="categories" :value="$product->category_id"
                        :display="$categoryPath ?: null" required clear-label="Limpiar categoría" help="Define specs y bloques" />
                </div>

                <div class="sapf-field" id="fld-model" data-field="model" data-tab="informacion">
                    <label for="sapfModel">Modelo <span class="sapf-opt">(opcional)</span></label>
                    <input type="text" id="sapfModel" name="model" maxlength="100" value="{{ $product->model }}" data-track>
                </div>

            {{-- Crear, Ver y Editar (18 dic 2026): al editar se llena con el proveedor principal actual. --}}
                    <div class="sapf-field sapf-f4wrap" id="fld-primary_supplier_id" data-field="primary_supplier_id" data-tab="informacion">
                        <x-sap.f4-field id="f4-primary_supplier_id" :disabled="$isView" name="primary_supplier_id" label="Proveedor" entity="suppliers" allow-create
                            :value="$prefillSupplier['id'] ?? null" :display="$prefillSupplier['label'] ?? null"
                            clear-label="Limpiar proveedor" />
                        <p class="sapf-help">Queda como principal; {{ $isCreate ? 'más' : 'todos' }} en Organización.</p>
                    </div>
                    {{-- SKU del proveedor: la misma lupa (F4) que Marca y Proveedor, con el catálogo del proveedor elegido (elegir, agregar, editar). --}}
                    <div class="sapf-field sapf-f4wrap" id="fld-primary_supplier_sku" data-field="primary_supplier_sku" data-tab="informacion">
                        <x-sap.f4-field id="f4-primary_supplier_sku" :disabled="$isView || empty($prefillSupplier)" name="primary_supplier_sku" label="SKU del proveedor" entity="supplier-skus"
                            :value="$prefillSupplier['sku'] ?? null" :display="$prefillSupplier['sku'] ?? null"
                            :params="['supplier_id' => $prefillSupplier['id'] ?? null]" :placeholder="empty($prefillSupplier) ? 'Elige proveedor primero' : 'Selecciona un SKU… (F4)'"
                            clear-label="Limpiar SKU del proveedor" />
                        <p class="sapf-help" id="sapfSupplierSkuHelp">F4 o lupa: elegir, agregar o editar · <button type="button" class="sapf-link" id="sapfUseInternalSku">Usar SKU interno</button></p>
                    </div>

            <div class="sapf-field is-span2" id="fld-short_description" data-field="short_description" data-tab="informacion">
                <span class="sapf-labelrow"><label for="sapfShort">Descripción corta <span class="sapf-opt">(opcional)</span></label>
                    <span class="sapf-count"><span data-counter-for="sapfShort">0</span>/500</span></span>
                <textarea id="sapfShort" name="short_description" rows="2" maxlength="500" data-track data-counter="500">{{ $product->short_description }}</textarea>
            </div>

            <div class="sapf-field is-full" id="fld-description" data-field="description" data-tab="informacion">
                <label for="sapfLong">Descripción completa <span class="sapf-opt">(opcional)</span></label>
                <div class="sapf-rte">
                <div class="sapf-rte-toolbar" data-rte-for="sapfLong">
                    <button type="button" data-rte="b" title="Negritas"><b>B</b></button>
                    <button type="button" data-rte="i" title="Cursiva"><i>I</i></button>
                    <button type="button" data-rte="ul" title="Lista">• Lista</button>
                    <button type="button" data-rte="a" title="Enlace">Enlace</button>
                    <button type="button" data-rte="var" title="Insertar variable">{ } Variables</button>
                </div>
                <textarea id="sapfLong" name="description" rows="8" data-track>{{ $product->description }}</textarea>
                </div>
                <p class="sapf-help">Acepta HTML. Variables: {marca}, {modelo}, {sku}…</p>
            </div>
            </div>
        </div>

        <aside class="sapf-side">
            @if ($isCreate)
                <div class="sapf-card">
                    <h3 class="sapf-card-title"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#c2410c" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="14" height="14" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>Empezar desde otro producto</h3>
                    <p class="sapf-help is-clip" title="Copia marca, categoría, proveedor, precio, costo, unidad, entrega, descripción corta, meta descripción, etiquetas y especificaciones. No copia nombre, SKU, SKU del proveedor ni imágenes.">Copia marca, categoría, proveedor, precio, specs y SEO; no nombre, SKU, SKU del proveedor ni imágenes.</p>
                    @if ($fromProduct)
                        <p class="sapf-note is-ok">Plantilla aplicada desde <strong>{{ $fromProduct->sku }} · {{ $fromProduct->name }}</strong> · revisa el precio.</p>
                    @endif
                    <button type="button" class="sapf-btn" id="sapfFromProduct">Elegir producto…</button>
                </div>
            @endif

            <div class="sapf-card">
                <div class="sapf-card-titlerow"><h3 class="sapf-card-title">Lo obligatorio</h3><span class="sapf-checklist-count" id="sapfChecklistCount"></span></div>
                <ul class="sapf-checklist" id="sapfChecklist"></ul>
                @if ($isCreate)
                    <p class="sapf-help">Imágenes y especificaciones solo avisan: hoy se exige nombre, SKU, marca, categoría y precio.</p>
                @endif
            </div>

            <div class="sapf-card">
                @php
                    $availCode = $product->availability ?: ($product->exists ? 'available' : 'draft');
                    $availDefs = \App\Http\Controllers\Backend\ProductsV2\ValueHelpController::AVAILABILITY;
                    $availDef = $availDefs[$availCode] ?? [$availCode, '', '#6b7280'];
                @endphp
                <div class="sapf-field sapf-f4wrap" id="fld-availability" data-field="availability" data-tab="informacion">
                    <x-sap.f4-field id="f4-availability" :disabled="$isView" name="availability" label="Disponibilidad" entity="availability"
                        :value="$availCode" :display="$availDef[0]" :row-meta="['dot' => $availDef[2], 'description' => $availDef[1]]" default="draft" required
                        title="Seleccionar disponibilidad" clear-label="Usar predeterminada (Borrador)" placeholder="Borrador" />
                    <p class="sapf-help">F4 o lupa: Borrador, Disponible, Sobre pedido, Agotado o Descontinuado</p>
                </div>
                <div class="sapf-field" id="fld-lead_time_text" data-field="lead_time_text" data-tab="informacion" data-show-if-avail="on_order">
                    <label for="sapfLead">Tiempo de entrega (sobre pedido)</label>
                    <input type="text" id="sapfLead" name="lead_time_text" maxlength="150" value="{{ $product->lead_time_text }}" data-track
                           placeholder="Ej. 2 a 3 semanas">
                </div>
            </div>
        </aside>
    </div>
</section>
