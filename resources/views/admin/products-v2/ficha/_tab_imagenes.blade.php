{{-- Pestaña 2 · Imágenes: galería con portada (posición 1), ALT por imagen, arrastrar/pegar/soltar. --}}
<section class="sapf-panel" data-sap-tab-panel="imagenes" id="sapfPanelImagenes" hidden>
    <div class="sapf-card has-bar" id="fld-images" data-field="images" data-tab="imagenes">
        <div class="sapf-card-bar">
            <h2 class="sapf-card-title">Galería · <span id="sapfImgCount">{{ $product->images->count() }}</span>@if ($mediaSeoOptional) <span class="sapf-opt">(opcional)</span>@elseif (! $isView) <span class="sapf-req" aria-hidden="true">*</span>@endif</h2>
            <p class="sapf-card-note">@if ($isView)Arrastra o usa las flechas para reordenar: el orden se guarda al momento. La posición 1 es la portada.@else La primera imagen es la portada. JPG, PNG o WebP de hasta 5 MB.@endif</p>
        </div>

        {{-- Selección múltiple: clic, Ctrl/Cmd+clic (agrega o quita) y Shift+clic (rango); Esc limpia. --}}
        <div class="sapf-imgsel" id="sapfImgSel" role="toolbar" aria-label="Acciones de las imágenes seleccionadas" hidden>
            <span class="sapf-imgsel-n"><b data-imgsel-count>0</b> <span data-imgsel-label>imágenes seleccionadas</span></span>
            <button type="button" class="sapf-btn is-sm" data-imgsel="start" title="La primera seleccionada queda como portada">Mover al inicio</button>
            <button type="button" class="sapf-btn is-sm" data-imgsel="end">Mover al final</button>
            @unless ($isView)
                <button type="button" class="sapf-btn is-sm is-danger-outline" data-imgsel="remove">Quitar (<span data-imgsel-count>0</span>)</button>
            @endunless
            <button type="button" class="sapf-link" data-imgsel="clear" title="Esc">Quitar selección</button>
        </div>
        @unless ($isView)
            <div class="sapf-ordernote" id="sapfOrderNote" role="status" hidden>
                <span class="sapf-ordernote-dot" aria-hidden="true"></span>
                <span>Orden modificado</span>
                <span aria-hidden="true">·</span>
                <button type="button" class="sapf-link" data-order-save>Guardar</button>
            </div>
        @endunless

        <ul class="sapf-gallery" id="sapfGallery" aria-label="Imágenes del producto" data-multiselect
            title="Clic selecciona · Ctrl+clic agrega o quita · Shift+clic selecciona un rango">
            @foreach ($product->images as $i => $img)
                <li class="sapf-tile" data-image-id="{{ $img->id }}" draggable="{{ $isView && !$canEdit ? 'false' : 'true' }}" tabindex="0"
                    aria-label="{{ $product->name }}, posición {{ $i + 1 }} de {{ $product->images->count() }}{{ $i === 0 ? ', portada' : '' }}">
                    <span class="sapf-tile-media">
                        <img src="{{ $img->url }}" alt="{{ $img->alt_text }}" loading="lazy">
                        <span class="sapf-tile-pos" data-img-pos>{{ $i + 1 }}</span>
                        <span class="sapf-tile-cover">Portada</span>
                    </span>
                    <div class="sapf-tile-tools"><button type="button" data-img="left" title="Mover a la izquierda" aria-label="Mover a la izquierda"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg></button><button type="button" data-img="right" title="Mover a la derecha" aria-label="Mover a la derecha"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button><button type="button" data-img="cover" class="is-text" title="Hacer portada">Hacer portada</button><button type="button" data-img="remove" class="is-danger" title="Quitar imagen" aria-label="Quitar imagen"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg></button></div>
                    <label class="sapf-tile-alt">
                        <span>ALT</span>
                        <input type="text" name="existing_alts[{{ $img->id }}]" maxlength="125" value="{{ $img->alt_text }}" data-track
                               placeholder="Describe la imagen">
                        <button type="button" class="sapf-link" data-alt-use-name>Usar nombre del producto</button>
                    </label>
                </li>
            @endforeach
        </ul>

        <div class="sapf-dropzone" id="sapfDropzone" tabindex="0">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
            <strong class="sapf-dropzone-title">Suelta aquí las imágenes</strong>
            <span class="sapf-dropzone-sub">o pega con Ctrl+V · entran al final · la primera es la portada</span>
            <span class="sapf-dropzone-btns">
                <button type="button" class="sapf-btn is-sm" id="sapfPickImages">Elegir archivos</button>
                <button type="button" class="sapf-btn is-sm" id="sapfPickExisting" title="Usa una imagen que ya está en otro producto (mismo archivo, no se duplica)">Elegir existente</button>
                <button type="button" class="sapf-btn is-sm" id="sapfPickUrl" title="Descarga la imagen de una dirección web al guardar">Desde URL</button>
            </span>
            <span class="sapf-urlrow" id="sapfUrlRow" hidden>
                <input type="url" id="sapfUrlInput" placeholder="https://… (JPG, PNG o WebP)" maxlength="2048" autocomplete="off" aria-label="URL de la imagen">
                <button type="button" class="sapf-btn is-sm is-primary" id="sapfUrlAdd">Agregar</button>
                <button type="button" class="sapf-link" id="sapfUrlCancel">Cancelar</button>
            </span>
            <input type="file" id="sapfImageInput" accept="image/jpeg,image/png,image/webp" multiple hidden>
        </div>
        <div class="sapf-upbar" id="sapfUploadBar" role="progressbar" aria-label="Subiendo archivos" hidden>
            <span class="sapf-upbar-label">Subiendo…</span>
            <span class="sapf-upbar-track"><span class="sapf-upbar-fill" data-upbar-fill></span></span>
            <span class="sapf-upbar-pct" data-upbar-pct></span>
        </div>
        <div id="sapfDeletedImages"></div>
    </div>

    <div class="sapf-card">
        <h3 class="sapf-card-title">Texto alternativo de la portada <span class="sapf-opt">(opcional)</span></h3>
        <div class="sapf-field is-wide" id="fld-cover_image_alt" data-field="cover_image_alt" data-tab="imagenes">
            <label for="sapfCoverAlt">ALT de la portada</label>
            <input type="text" id="sapfCoverAlt" name="cover_image_alt" maxlength="125" data-track
                   value="{{ $product->cover_image_alt ?? optional($product->images->first())->alt_text }}">
            <p class="sapf-help">Si lo dejas vacío se usa el ALT de la primera imagen.</p>
        </div>
    </div>
</section>
