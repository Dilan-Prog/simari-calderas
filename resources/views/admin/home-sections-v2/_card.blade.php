{{-- Una ficha del carrusel de fichas. $i = índice, $c = [image_url, text, link], $ro. --}}
<div class="hsx-card" data-hs-card>
    <div class="hsx-card__h"><b data-hs-card-n>Ficha {{ is_int($i) ? $i + 1 : '' }}</b>
        @unless ($ro)
            <button type="button" class="lgx-ib" data-card-mv="-1" aria-label="Subir ficha">↑</button><button type="button" class="lgx-ib" data-card-mv="1" aria-label="Bajar ficha">↓</button>
            <button type="button" class="lgx-ib lgx-ib--bad" data-card-rm aria-label="Quitar ficha">✕</button>
        @endunless
    </div>
    <div class="hsx-card__b">
        <img alt="" class="hsx-thumb" data-hs-thumb @if (! empty($c['image_url'])) src="{{ $c['image_url'] }}" @else hidden @endif>
        <div class="pyf-grid">
            <div class="pyf-fld is-full" data-fid="card_items_{{ $i }}_image_url" data-tab="config" data-label="Imagen">
                <label class="pyf-fld__l" for="hs-card-img-{{ $i }}">URL de imagen</label>
                <span class="pyf-ctl lgx-gal"><input id="hs-card-img-{{ $i }}" class="pyf-in" type="text" name="card_items[{{ $i }}][image_url]" value="{{ $c['image_url'] ?? '' }}" data-hs-img autocomplete="off" @if ($ro) readonly @endif>
                    @unless ($ro)<button type="button" class="lgx-btn" data-hs-gallery>Galería</button>@endunless</span>
                <span class="pyf-fld__msg" role="alert" hidden></span>
            </div>
            <div class="pyf-fld" data-fid="card_items_{{ $i }}_text" data-tab="config" data-label="Texto">
                <label class="pyf-fld__l" for="hs-card-text-{{ $i }}">Texto</label>
                <input id="hs-card-text-{{ $i }}" class="pyf-in" type="text" maxlength="120" name="card_items[{{ $i }}][text]" value="{{ $c['text'] ?? '' }}" placeholder="Ej: Envío gratis" autocomplete="off" @if ($ro) readonly @endif>
                <span class="pyf-fld__msg" role="alert" hidden></span>
            </div>
            @include('admin.home-sections-v2._link', ['name' => 'card_items[' . $i . '][link]', 'fid' => 'card_items_' . $i . '_link', 'label' => 'Destino del enlace', 'tab' => 'config', 'value' => $c['link'] ?? ['type' => '']])
        </div>
    </div>
</div>
