{{-- Galería v2 · paneles de Subir y Ver (Ecommerce-gallery.dc.html). Variables de GalleryV2\FichaController::render. --}}
@php $F = 'admin.logistics-v2.partials._field'; @endphp
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/gallery-v2.css') }}?v={{ @filemtime(public_path('css/admin/sap/gallery-v2.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/gallery-v2.js') }}?v={{ @filemtime(public_path('js/admin/sap/gallery-v2.js')) }}"></script>
@endpush

@if ($create)
    <div class="pyf-secs" data-sap-tab-panel="info">
        <section class="pyf-sec pyf-sec--main" aria-label="Subir a la biblioteca">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Subir a la biblioteca</span><span class="pyf-sec__meta" data-gv-count>Hasta {{ $maxFiles }} por vez</span></div>
            <div class="pyf-fld is-full gv-up" data-fid="files" data-tab="info" data-label="Imágenes">
                <label class="gv-drop" data-gv-drop>
                    <input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,image/svg+xml,.svg,image/gif,image/bmp" data-gv-files data-max="{{ $maxFiles }}">
                    <b>Elige las imágenes o arrástralas aquí</b>
                    <span>JPG, PNG, WebP, SVG o GIF · máximo 8 MB cada una</span>
                </label>
                <span class="pyf-fld__msg" id="msg-files" role="alert" hidden></span>
                <ul class="gv-files" data-gv-list></ul>
            </div>
            <div class="pyf-grid">
                @include($F, ['fid' => 'url', 'label' => 'O pega la dirección de una imagen', 'full' => true, 'tab' => 'info', 'ro' => false, 'placeholder' => 'https://…', 'hint' => 'Se descarga una copia a la biblioteca'])
            </div>
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Qué pasa al subir">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Al subir</span></div>
            <p class="pyf-note">Quedan en la Biblioteca, listas para elegirse con «Galería» en productos, marcas, categorías, colecciones y banners.</p>
            <p class="pyf-note">Si un archivo ya estaba en la galería, no se repite.</p>
        </section>
    </div>
@else
    <div class="pyf-secs" data-sap-tab-panel="info">
        <section class="pyf-sec pyf-sec--main" aria-label="Imagen">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Imagen</span><a class="lgx-btn" href="{{ $r['img'] }}" target="_blank" rel="noopener">Ver en tamaño completo</a></div>
            <div class="gv-full"><img src="{{ $r['img'] }}" alt="{{ $r['alt'] ?: $r['name'] }}" data-gv-img><p class="gv-broken" hidden>No se pudo cargar la imagen: el archivo ya no está en su dirección.</p></div>
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Datos">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Datos</span></div>
            <div class="pyf-grid pyf-grid--1">
                @include($F, ['fid' => 'original_name', 'label' => 'Nombre', 'mono' => true, 'tab' => 'info', 'value' => $r['name'], 'ro' => true])
                @include($F, ['fid' => 'public_url', 'label' => 'Dirección pública', 'mono' => true, 'tab' => 'info', 'value' => \Illuminate\Support\Str::startsWith($r['img'], 'http') ? $r['img'] : url($r['img']), 'ro' => true])
                <div class="pyf-fld"><span class="pyf-fld__l">Dimensiones</span><input class="pyf-in" type="text" readonly value="—" data-gv-dim aria-label="Dimensiones"></div>
                @include($F, ['fid' => 'size', 'label' => 'Tamaño', 'tab' => 'info', 'value' => $size ?? '—', 'ro' => true])
                @if ($r['alt'] !== '')
                    @include($F, ['fid' => 'alt', 'label' => 'Texto ALT donde se usa', 'type' => 'area', 'tab' => 'info', 'value' => $r['alt'], 'ro' => true])
                @endif
            </div>
        </section>
    </div>

    <div class="pyf-secs" data-sap-tab-panel="uso" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Dónde se usa">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Dónde se usa</span></div>
            @if (! count($uses))
                <p class="pyf-empty">Ningún registro usa esta imagen: se puede eliminar.</p>
            @else
                <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                    <thead><tr><th>Tipo</th><th>Registro</th><th>Campo</th><th>Posición</th></tr></thead>
                    <tbody>
                        @foreach ($uses as $u)
                            <tr><td>{{ $u['kind'] }}</td><td>@if ($u['url'])<a class="pyf-lnk" href="{{ $u['url'] }}">{{ $u['name'] }}</a>@else{{ $u['name'] }}@endif</td><td>{{ $u['field'] }}</td><td>{{ $u['pos'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>

    <div class="pyf-secs" data-sap-tab-panel="duplicados" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Duplicados">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Imágenes casi iguales</span><a class="lgx-btn" href="{{ $dupsUrl }}">Abrir Duplicados</a></div>
            @if (count($copies) < 2)
                <p class="pyf-empty">El último escaneo no encontró otra imagen igual a esta.</p>
            @else
                <div class="gv-tiles">
                    @foreach ($copies as $c)
                        <a class="gv-tile {{ $c['me'] ? 'is-me' : '' }}" href="{{ $c['url'] }}" @if ($c['me']) aria-current="true" @endif>
                            <img src="{{ $c['img'] }}" alt="" loading="lazy"><b>{{ $c['name'] }}</b><span>{{ $c['me'] ? 'Esta imagen · ' : '' }}{{ $c['used'] ? 'Usado en ' . $c['used'] : 'Sin uso' }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Historial">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin movimientos registrados.'])
        </section>
    </div>
@endif
