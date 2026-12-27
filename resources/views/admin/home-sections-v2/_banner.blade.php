{{-- Imagen + destino + texto alternativo. $p = prefijo ('banner_', 'left_', 'right_', 'pcb_banner_'), $w = valores. --}}
@include($F, ['fid' => $p . 'image_url', 'label' => 'URL de imagen', 'full' => true, 'tab' => 'config', 'value' => $w[$p . 'image_url'] ?? null, 'gallery' => true])
@include('admin.home-sections-v2._link', ['name' => $p . 'link', 'label' => 'Destino del enlace', 'tab' => 'config', 'value' => $w[$p . 'link'] ?? ['type' => '']])
@include($F, ['fid' => $p . 'alt', 'label' => 'Texto alternativo', 'tab' => 'config', 'value' => $w[$p . 'alt'] ?? null, 'hint' => 'Describe la imagen: accesibilidad y SEO'])
<div class="lgx-img is-full" data-hs-preview="{{ $p }}image_url" @if (empty($w[$p . 'image_url'])) hidden @endif><img src="{{ $w[$p . 'image_url'] ?? '' }}" alt="" loading="lazy"></div>
