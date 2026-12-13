{{-- Pestaña 2 · Imágenes: galería con portada (posición 1), ALT por imagen, arrastrar/pegar/soltar. --}}
<section class="sapf-panel" data-sap-tab-panel="imagenes" id="sapfPanelImagenes" hidden>
    <div class="sapf-card" id="fld-images" data-field="images" data-tab="imagenes">
        <div class="sapf-card-head">
            <h2 class="sapf-card-title">Galería · <span id="sapfImgCount">{{ $product->images->count() }}</span> imágenes</h2>
            <p class="sapf-help">JPG o PNG de hasta 2 MB. La posición 1 es la <strong>portada</strong>. Arrastra para reordenar
                (en celular, mantén presionado). @if ($isView) En modo Ver el orden se guarda al momento. @endif</p>
        </div>

        <ul class="sapf-gallery" id="sapfGallery" aria-label="Imágenes del producto">
            @foreach ($product->images as $i => $img)
                <li class="sapf-tile" data-image-id="{{ $img->id }}" draggable="{{ $isView && !$canEdit ? 'false' : 'true' }}" tabindex="0"
                    aria-label="{{ $product->name }}, posición {{ $i + 1 }} de {{ $product->images->count() }}{{ $i === 0 ? ', portada' : '' }}">
                    <span class="sapf-tile-cover">Portada</span>
                    <img src="{{ $img->url }}" alt="{{ $img->alt_text }}" loading="lazy">
                    <div class="sapf-tile-tools">
                        <button type="button" data-img="left" title="Mover a la izquierda">←</button>
                        <button type="button" data-img="cover" title="Hacer portada">★</button>
                        <button type="button" data-img="right" title="Mover a la derecha">→</button>
                        <button type="button" data-img="remove" class="is-danger" title="Quitar imagen">×</button>
                    </div>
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
            <p><strong>Suelta aquí las imágenes</strong>, pégalas con Ctrl+V o</p>
            <button type="button" class="sapf-btn" id="sapfPickImages">Elegir archivos</button>
            <input type="file" id="sapfImageInput" accept="image/jpeg,image/png" multiple hidden>
            <p class="sapf-help">Las nuevas entran al final. Si la galería está vacía, la primera será la portada.</p>
        </div>
        <div id="sapfDeletedImages"></div>
    </div>

    <div class="sapf-card">
        <h3 class="sapf-card-title">Texto alternativo de la portada</h3>
        <div class="sapf-field is-wide" id="fld-cover_image_alt" data-field="cover_image_alt" data-tab="imagenes">
            <label for="sapfCoverAlt">ALT de la portada</label>
            <input type="text" id="sapfCoverAlt" name="cover_image_alt" maxlength="125" data-track
                   value="{{ $product->cover_image_alt ?? optional($product->images->first())->alt_text }}">
            <p class="sapf-help">Si lo dejas vacío se usa el ALT de la primera imagen.</p>
        </div>
    </div>
</section>
