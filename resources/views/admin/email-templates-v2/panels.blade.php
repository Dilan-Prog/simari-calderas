{{-- Plantillas de correo v2 · paneles de la ficha (Plantillas-correo.dc.html). Variables de EmailTemplatesV2\FichaController::render. --}}
@php $F = 'admin.logistics-v2.partials._field'; @endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos de la plantilla">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos de la plantilla</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'name', 'label' => 'Nombre', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $t->name])
            @include($F, ['fid' => 'purpose', 'label' => 'Para qué es', 'type' => 'select', 'req' => true, 'tab' => 'general', 'options' => $uses, 'value' => $use, 'hint' => $ro ? '' : 'Define qué variables y bloques puedes usar'])
            @if ($create)
                <div class="pyf-fld" data-fid="base" data-tab="general" data-label="Empezar desde">
                    <label class="pyf-fld__l" for="fld-base">Empezar desde</label>
                    <select id="fld-base" class="pyf-in" data-f4 data-f4-block data-f4-title="Empezar desde" aria-label="Empezar desde" data-tpl-base>
                        <option value="">Diseño básico</option>
                        @foreach ($bases as $b)<option value="{{ $b->id }}" data-use="{{ $b->purpose }}" @if ($b->purpose !== $use) hidden @endif>{{ $b->name }}</option>@endforeach
                    </select>
                    <span class="pyf-fld__hint">Copia el diseño de otra plantilla del mismo uso</span>
                </div>
            @else
                @include($F, ['fid' => 'created_by', 'label' => 'Creada por', 'tab' => 'general', 'value' => $by, 'lock' => true])
            @endif
            @include($F, ['fid' => 'subject', 'label' => 'Asunto', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 255, 'value' => $t->subject, 'hint' => 'Así se verá: —'])
        </div>
        @if ($t->is_system)
            <p class="pyf-note">Plantilla del sistema: puedes cambiar su texto y su diseño, pero no eliminarla.</p>
        @endif
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Disponibilidad">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Disponibilidad</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $t->is_active, 'onT' => 'Activa · se puede elegir', 'offT' => 'Inactiva · no se ofrece'])
        </div>
        <p class="pyf-note">Si un envío no tiene plantilla elegida, sale con su diseño de siempre: ningún correo deja de enviarse.</p>
    </section>
</div>

{{-- ===== Diseño ===== --}}
<div class="pyf-secs" data-sap-tab-panel="design" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Diseño del correo">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Diseño del correo</span>
            @unless ($ro)<button type="button" class="lgx-btn etb-toblocks" data-to-blocks @if (! $code) hidden @endif>Pasar a bloques</button>@endunless
        </div>
        <div class="pyf-fld etb-err" data-fid="design" data-tab="design" data-label="Diseño"><span class="pyf-fld__msg" id="msg-design" role="alert" hidden></span></div>
        <input type="hidden" name="mode" value="{{ $code ? 'code' : 'blocks' }}">
        <input type="hidden" name="blocks_json" value="">

        {{-- Plantillas anteriores hechas con código --}}
        <div class="etb-code" data-etb-code @if (! $code) hidden @endif>
            <div class="etb-code__src">
                <label class="pyf-fld__l" for="fld-html_body">Código HTML</label>
                <textarea id="fld-html_body" name="html_body" class="pyf-in pyf-in--area" rows="24" spellcheck="false" @if ($ro) readonly @endif>{{ $code ? $t->html_body : '' }}</textarea>
            </div>
            <iframe class="etb-code__view" title="Vista del correo" sandbox="" data-etb-codeview></iframe>
        </div>

        <div class="etb {{ $ro ? 'is-ro' : '' }}" data-etb @if ($code) hidden @endif>
            @unless ($ro)<aside class="etb-pal" aria-label="Bloques" data-etb-pal></aside>@endunless
            <div class="etb-mid">
                <div class="etb-bar">
                    <div class="etb-seg" role="group" aria-label="Tamaño de la vista">
                        <button type="button" data-etb-size="desk" aria-pressed="true">Escritorio</button><button type="button" data-etb-size="mob" aria-pressed="false">Móvil</button>
                    </div>
                    <span data-etb-count></span>
                    <span class="etb-bar__r">Las variables se llenan al enviar</span>
                </div>
                <div class="etb-paper" data-etb-paper>
                    <div class="etb-subj"><b>Asunto:</b> <span data-etb-subj></span></div>
                    <div data-etb-canvas></div>
                </div>
            </div>
            @unless ($ro)<aside class="etb-props" aria-label="Propiedades del bloque" data-etb-props></aside>@endunless
        </div>
        @unless ($ro)<p class="pyf-note" data-etb-note>Los bloques de «Datos del sistema» se llenan solos con cada envío; si no hay ese dato, el bloque no sale. Deshacer y rehacer: Ctrl+Z / Ctrl+Y.</p>@endunless
    </section>
</div>

{{-- ===== Variables ===== --}}
<div class="pyf-secs" data-sap-tab-panel="vars" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Variables">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Variables de «<span data-vars-use>{{ $uses[$use] }}</span>»</span><span class="pyf-sec__meta">El sistema las llena al enviar</span></div>
        <div class="pyf-tbl-wrap"><table class="pyf-tbl">
            <thead><tr><th>Dato</th><th>Código</th><th>Ejemplo</th><th>Si no hay dato</th><th>En esta plantilla</th></tr></thead>
            <tbody data-vars-body></tbody>
        </table></div>
    </section>
</div>

@unless ($create)
    {{-- ===== Dónde se usa ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="uso" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Dónde se usa">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Envíos que salen con esta plantilla</span></div>
            @if (! $sends)
                <p class="pyf-empty">Ningún envío la tiene elegida.@if ($use === 'cotizacion') Se puede elegir al enviar una cotización.@elseif ($use === 'pedido') Elígela en <a class="pyf-lnk" href="{{ route('admin.order-emails-v2.index') }}">Correos de pedidos</a>.@endif</p>
            @else
                <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                    <thead><tr><th>Módulo</th><th>Envío</th><th>Destino</th><th>Cómo sale</th></tr></thead>
                    <tbody>
                        @foreach ($sends as $s)
                            <tr><td>{{ $s['module'] }}</td><td>@if ($s['url'])<a class="pyf-lnk" href="{{ $s['url'] }}">{{ $s['send'] }}</a>@else<b>{{ $s['send'] }}</b>@endif</td><td>{{ $s['to'] }}</td><td>{{ $s['how'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
@endunless

@if ($ro && $canEdit)
    {{-- ===== Prueba ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="prueba" hidden>
        <section class="pyf-sec pyf-sec--main" aria-label="Enviar prueba">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Enviar prueba</span></div>
            <div class="pyf-grid">
                @include($F, ['fid' => 'to', 'label' => 'Mandar a', 'tab' => 'prueba', 'ro' => false, 'maxlength' => 190, 'inputmode' => 'email', 'value' => auth()->user()?->email, 'hint' => 'Solo llega a esta dirección'])
                @include($F, ['fid' => 'with', 'label' => 'Llenar con', 'type' => 'select', 'tab' => 'prueba', 'ro' => false, 'value' => 'ej',
                    'options' => ['ej' => 'Datos de ejemplo'] + (in_array($use, ['cotizacion', 'pedido'], true) ? ['ult' => $use === 'pedido' ? 'El último pedido real' : 'La última cotización real'] : [])])
            </div>
            <p class="pyf-note">Sale lo que está guardado, con «[PRUEBA]» en el asunto.</p>
            <div class="lgx-actrow"><button type="button" class="lgx-btn lgx-btn--pri" data-tpl-test>Enviar prueba</button></div>
        </section>
    </div>
@endif

@unless ($create)
    {{-- ===== Historial ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Historial de cambios">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de cambios</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin cambios registrados en Auditoría.'])
        </section>
    </div>
@endunless

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/email-templates.css') }}?v={{ @filemtime(public_path('css/admin/sap/email-templates.css')) }}">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/admin/sap/email-templates.js') }}?v={{ @filemtime(public_path('js/admin/sap/email-templates.js')) }}"></script>
@endpush
