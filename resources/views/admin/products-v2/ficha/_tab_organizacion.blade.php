{{-- Pestaña 4 · Organización: categorías, etiquetas, visibilidad, SEO/OG, canónica, FAQ y proveedores. --}}
@php
    $isCanonical = !$product->canonical_product_id && !$product->canonical_url;
    $switches = [
        'is_active'               => ['Activo', 'Apagado = Borrador (no se ve en la tienda ni en cotizaciones nuevas).', $product->is_active ?? true],
        'publish_on_website'      => ['Publicar en sitio web', 'Se muestra en la tienda en línea.', $product->publish_on_website ?? true],
        'show_in_merchant_center' => ['Google Merchant Center', 'Se envía en el feed de Google Shopping.', $product->show_in_merchant_center ?? true],
        'is_featured'             => ['Destacado', 'Aparece en secciones de destacados.', $product->is_featured ?? false],
        'is_new'                  => ['Nuevo', 'Muestra la insignia «Nuevo».', $product->is_new ?? true],
        'is_recommended'          => ['Recomendado', 'Muestra la insignia «Recomendado».', $product->is_recommended ?? false],
        'accepts_msi'             => ['Meses sin intereses', 'Ofrece MSI en la página del producto.', $product->accepts_msi ?? false],
    ];
@endphp
<section class="sapf-panel" data-sap-tab-panel="organizacion" id="sapfPanelOrganizacion" hidden>
    <div class="sapf-grid2">
        <div class="sapf-stack">
            <div class="sapf-card">
                <h2 class="sapf-card-title">Clasificación</h2>
                <div class="sapf-field sapf-f4wrap is-wide" id="fld-additional_category_ids" data-field="additional_category_ids" data-tab="organizacion">
                    <x-sap.f4-field id="f4-additional_category_ids" :disabled="$isView" name="additional_category_ids" label="Categorías adicionales" entity="categories" multi placeholder="Buscar y agregar categorías… (F4)"
                        :value="$additionalCats->pluck('id')->all()" :display="$additionalCats->all()"
                        clear-label="Limpiar selección" help="La categoría principal nunca se repite como adicional." />
                </div>
                <div class="sapf-field sapf-f4wrap is-wide" id="fld-tags" data-field="tags" data-tab="organizacion">
                    <x-sap.f4-field id="f4-tags_list" :disabled="$isView" name="tags_list" label="Etiquetas" entity="tags" multi allow-create placeholder="Sin etiquetas · F4 o lupa para agregar"
                        :value="$tagsList" :display="collect($tagsList)->map(fn ($t) => ['id' => $t, 'label' => $t])->all()" clear-label="Quitar todas" />
                    <input type="hidden" name="tags" id="sapfTagsJson" value="{{ json_encode($tagsList, JSON_UNESCAPED_UNICODE) }}">
                </div>
            </div>

            <div class="sapf-card">
                <h3 class="sapf-card-title">Visibilidad en tienda</h3>
                <div class="sapf-switches">
                @foreach ($switches as $field => [$label, $hint, $on])
                    <div class="sapf-switch" id="fld-{{ $field }}" data-field="{{ $field }}" data-tab="organizacion">
                        <label>
                            <input type="checkbox" name="{{ $field }}" value="1" data-bool data-track @checked($on)>
                            <span class="sapf-switch-ui" aria-hidden="true"></span>
                            <span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span>
                        </label>
                    </div>
                @endforeach
                </div>
            </div>

            @unless ($isCreate)
                <div class="sapf-card" id="sapfSuppliers" data-product-id="{{ $product->id }}">
                    <div class="sapf-card-titlerow">
                        <h3 class="sapf-card-title">Proveedores</h3>
                        @if ($canEdit)
                            <button type="button" class="sapf-btn is-sm" id="sapfSupplierAdd">+ Agregar</button>
                        @endif
                    </div>
                    <p class="sapf-help">Se guarda al momento, sin esperar a «Guardar».</p>
                    <table class="sapf-table" id="sapfSupplierTable">
                        <thead><tr><th>Proveedor</th><th>SKU</th><th class="num">Costo</th><th class="num">Días</th><th>Principal</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($product->suppliers as $s)
                            <tr data-pivot-id="{{ $s->pivot->id }}">
                                <td>{{ $s->company_name }}</td>
                                <td><input type="text" maxlength="100" value="{{ $s->pivot->sku }}" data-sup="sku"></td>
                                <td class="num"><input type="text" inputmode="decimal" value="{{ $s->pivot->cost }}" data-sup="cost" @unless($canSeeCosts) disabled @endunless></td>
                                <td class="num"><input type="text" inputmode="numeric" value="{{ $s->pivot->lead_time_days }}" data-sup="lead_time_days"></td>
                                <td><input type="radio" name="sapf_primary_supplier" data-sup="is_primary" @checked($s->pivot->is_primary)></td>
                                <td><button type="button" class="sapf-link is-danger" data-sup-remove>Quitar</button></td>
                            </tr>
                        @empty
                            <tr data-empty><td colspan="6" class="sapf-muted">Sin proveedores.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @endunless
        </div>

        <div class="sapf-stack">
            <div class="sapf-card">
                <h2 class="sapf-card-title">SEO</h2>
                <div class="sapf-field is-wide" id="fld-seo_title" data-field="seo_title" data-tab="organizacion" data-required>
                    <span class="sapf-labelrow"><label for="sapfSeoTitle">Título SEO <span class="sapf-req">*</span></label>
                        <span class="sapf-labelrow-end"><span class="sapf-badge is-info" id="sapfSeoBadge">{{ $product->seo_title ? 'Asignado' : 'Sugerido del nombre' }}</span>
                        <button type="button" class="sapf-link" id="sapfSeoSuggest" hidden>Usar sugerido</button>
                        <span class="sapf-count"><span data-counter-for="sapfSeoTitle">0</span>/60</span></span></span>
                    <input type="text" id="sapfSeoTitle" name="seo_title" maxlength="60" value="{{ $product->seo_title }}" data-track
                           data-manual="{{ $product->seo_title ? '1' : '0' }}" data-counter="60">
                    <p class="sapf-help">30–60 car.</p>
                </div>
                <div class="sapf-field is-wide" id="fld-seo_description" data-field="seo_description" data-tab="organizacion" data-required>
                    <span class="sapf-labelrow"><label for="sapfSeoDesc">Meta descripción <span class="sapf-req">*</span></label>
                        <span class="sapf-count"><span data-counter-for="sapfSeoDesc">0</span>/160</span></span>
                    <textarea id="sapfSeoDesc" name="seo_description" rows="2" maxlength="160" data-track data-counter="160">{{ $product->seo_description }}</textarea>
                    <p class="sapf-help">Lo ideal es 120–160 car.</p>
                </div>
                <div class="sapf-field is-wide" id="fld-seo_keywords" data-field="seo_keywords" data-tab="organizacion">
                    <label for="sapfSeoKw">Palabras clave <span class="sapf-opt">(opcional)</span></label>
                    <input type="text" id="sapfSeoKw" name="seo_keywords" maxlength="255" value="{{ $product->seo_keywords }}" data-track
                           placeholder="separadas por comas">
                </div>
                <span class="sapf-gpreview-lbl">Vista previa en Google</span>
                <div class="sapf-gpreview" aria-label="Vista previa en Google">
                    <span class="sapf-gpreview-url">equitermindustries.com.mx › producto › <span data-gpreview-slug>{{ $product->slug }}</span></span>
                    <span class="sapf-gpreview-title" data-gpreview-title></span>
                    <span class="sapf-gpreview-desc" data-gpreview-desc></span>
                </div>
            </div>

            <div class="sapf-card">
                <h2 class="sapf-card-title">Redes sociales (Open Graph)</h2>
                <div class="sapf-field is-wide" id="fld-og_title" data-field="og_title" data-tab="organizacion">
                    <label for="sapfOgTitle">Título para redes <span class="sapf-opt">(opcional)</span></label>
                    <input type="text" id="sapfOgTitle" name="og_title" maxlength="255" value="{{ $product->og_title }}" data-track>
                </div>
                <div class="sapf-field is-wide" id="fld-og_description" data-field="og_description" data-tab="organizacion">
                    <label for="sapfOgDesc">Descripción para redes <span class="sapf-opt">(opcional)</span></label>
                    <textarea id="sapfOgDesc" name="og_description" rows="2" data-track>{{ $product->og_description }}</textarea>
                </div>
                <div class="sapf-row">
                    <div class="sapf-field" id="fld-og_image" data-field="og_image" data-tab="organizacion">
                        <label for="sapfOgImage">Imagen para redes (URL)</label>
                        <input type="url" id="sapfOgImage" name="og_image" maxlength="255" value="{{ $product->og_image }}" data-track placeholder="https://…">
                    </div>
                    <div class="sapf-field" id="fld-og_image_alt" data-field="og_image_alt" data-tab="organizacion">
                        <label for="sapfOgAlt">ALT de la imagen para redes</label>
                        <input type="text" id="sapfOgAlt" name="og_image_alt" maxlength="125" value="{{ $product->og_image_alt }}" data-track>
                    </div>
                </div>
            </div>

            <div class="sapf-card">
                <h2 class="sapf-card-title">URL canónica</h2>
                <div class="sapf-field sapf-check is-wide" id="fld-is_canonical" data-field="is_canonical" data-tab="organizacion">
                    <label><input type="checkbox" name="is_canonical" value="1" data-bool data-track id="sapfIsCanonical" @checked($isCanonical)>
                        Esta es la URL canónica (usa su propia página)</label>
                </div>
                <div class="sapf-canonical-alt" id="sapfCanonicalAlt" @if ($isCanonical) hidden @endif>
                    <div class="sapf-field sapf-f4wrap" id="fld-canonical_product_id" data-field="canonical_product_id" data-tab="organizacion">
                        <x-sap.f4-field id="f4-canonical_product_id" :disabled="$isView" name="canonical_product_id" label="Producto canónico" entity="products"
                            :value="$canonicalProduct->id ?? null"
                            :display="$canonicalProduct ? ($canonicalProduct->sku . ' · ' . $canonicalProduct->name) : null"
                            :params="['exclude' => $product->id]" clear-label="Limpiar producto" />
                    </div>
                    <div class="sapf-field" id="fld-canonical_url" data-field="canonical_url" data-tab="organizacion">
                        <label for="sapfCanonicalUrl">o URL personalizada</label>
                        <input type="url" id="sapfCanonicalUrl" name="canonical_url" maxlength="255" data-track
                               value="{{ $product->canonical_product_id ? '' : $product->canonical_url }}" placeholder="https://…">
                    </div>
                </div>
                @unless ($isCreate)
                    <div class="sapf-field sapf-check is-wide" id="fld-redirect_old_slug" data-field="redirect_old_slug" data-tab="organizacion">
                        <label><input type="checkbox" name="redirect_old_slug" value="1" data-bool data-track checked>
                            Si cambia el slug, redirigir la URL anterior a la nueva (301)</label>
                    </div>
                @endunless
            </div>

            <div class="sapf-card">
                <div class="sapf-card-titlerow">
                    <h2 class="sapf-card-title">Preguntas frecuentes</h2>
                    <button type="button" class="sapf-btn is-sm" id="sapfFaqAdd">+ Agregar pregunta</button>
                </div>
                <div id="fld-faq_items" data-field="faq_items" data-tab="organizacion">
                    <ol class="sapf-faqs" id="sapfFaqs">
                        @foreach ($faqs as $faq)
                            <li class="sapf-faq">
                                <input type="text" class="sapf-faq-q" value="{{ $faq['question'] ?? '' }}" placeholder="Pregunta" data-track>
                                <textarea class="sapf-faq-a" rows="2" placeholder="Respuesta" data-track>{{ $faq['answer'] ?? '' }}</textarea>
                                <button type="button" class="sapf-link is-danger" data-faq-remove>Quitar</button>
                            </li>
                        @endforeach
                    </ol>
                    <p class="sapf-help" id="sapfFaqEmpty" @if (count($faqs)) hidden @endif>Sin preguntas frecuentes.</p>
                </div>
            </div>
        </div>
    </div>
</section>
