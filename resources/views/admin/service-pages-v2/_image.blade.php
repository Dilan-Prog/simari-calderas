{{-- Imagen de la galería. $i = índice, $img = [url (como se guarda), src (para verla), alt]. La primera es la portada. --}}
<li class="spx-tile" data-img @unless ($ro) draggable="true" @endunless>
    <img src="{{ $img['src'] }}" alt="" loading="lazy" draggable="false">
    <span class="pv-pill pv-pill--brand spx-tile__badge">Portada</span>
    @if ($ro)
        <span class="spx-tile__alt">{{ $img['alt'] !== '' ? 'ALT: ' . $img['alt'] : 'Sin ALT' }}</span>
    @else
        <input type="hidden" name="images[{{ $i }}][url]" value="{{ $img['url'] }}" data-img-url>
        <input class="pyf-in" type="text" name="images[{{ $i }}][alt]" value="{{ $img['alt'] }}" maxlength="255" placeholder="ALT: qué se ve" aria-label="ALT de la imagen" autocomplete="off">
        <span class="spx-tile__b">
            <button type="button" class="lgx-ib" data-img-move="-1" aria-label="Mover antes" title="Mover antes">←</button>
            <button type="button" class="lgx-ib" data-img-move="1" aria-label="Mover después" title="Mover después">→</button>
            <button type="button" class="lgx-ib lgx-ib--bad" data-img-del aria-label="Quitar la imagen" title="Quitar la imagen">✕</button>
        </span>
    @endif
</li>
