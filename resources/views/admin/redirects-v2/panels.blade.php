{{-- Redirecciones v2 · panel de la ficha. Variables de RedirectsV2\FichaController::render. --}}
@php $F = 'admin.logistics-v2.partials._field'; @endphp

<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Redirección">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Redirección</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'old_path', 'label' => 'URL anterior', 'req' => true, 'full' => true, 'tab' => 'general', 'mono' => true, 'maxlength' => 500, 'value' => $r->old_path, 'ro' => $ro,
                'placeholder' => '/producto/slug-anterior', 'hint' => $ro ? '' : 'Ruta de este sitio que ya no existe, ej. /producto/boiler-viejo'])
            @include($F, ['fid' => 'new_path', 'label' => 'URL nueva', 'req' => true, 'full' => true, 'tab' => 'general', 'mono' => true, 'maxlength' => 500, 'value' => $r->new_path, 'ro' => $ro,
                'placeholder' => '/producto/slug-nuevo', 'hint' => $ro ? '' : 'Ruta de este sitio (/producto/…) o dirección completa https://…'])
            @include($F, ['fid' => 'status_code', 'label' => 'Código', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => (string) ($r->status_code ?: 301), 'ro' => $ro,
                'options' => ['301' => '301 · Permanente (SEO: pasa el posicionamiento)', '302' => '302 · Temporal']])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Cómo funciona">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Cómo funciona</span></div>
        <p class="pyf-note">Quien abra la URL anterior llega a la nueva. Al cambiar el slug de un producto o categoría se crea sola; si después cambia otra vez, las anteriores saltan directo a la última.</p>
        @unless ($create)
            <p class="pyf-note"><a class="pyf-lnk" href="{{ url($r->old_path) }}" target="_blank" rel="noopener">Probar la URL anterior ↗</a></p>
            @if ($chain->isNotEmpty())
                <p class="pyf-note">También llegan aquí: @foreach ($chain as $c)<code>{{ $c }}</code> @endforeach</p>
            @endif
        @endunless
    </section>
</div>
