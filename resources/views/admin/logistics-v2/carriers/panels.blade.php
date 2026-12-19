{{-- Paqueterías v2 · paneles de la ficha (Logistica-carriers.dc.html). Variables de CarriersV2\FichaController::render. --}}
@php $F = 'admin.logistics-v2.partials._field'; @endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Datos de la paquetería">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Datos de la paquetería</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'name', 'label' => 'Nombre', 'req' => true, 'tab' => 'general', 'maxlength' => 120, 'value' => $c->name, 'ro' => $ro])
            @include($F, ['fid' => 'code', 'label' => 'Código', 'req' => true, 'tab' => 'general', 'mono' => true, 'maxlength' => 50, 'value' => $c->code, 'ro' => $ro, 'hint' => $ro ? '' : 'Ej: DHL, FEDEX'])
            @include($F, ['fid' => 'phone', 'label' => 'Teléfono', 'tab' => 'general', 'mono' => true, 'maxlength' => 30, 'value' => $c->phone, 'ro' => $ro])
            @include($F, ['fid' => 'website', 'label' => 'Sitio web', 'tab' => 'general', 'maxlength' => 255, 'value' => $c->website, 'ro' => $ro, 'placeholder' => 'https://'])
            @include($F, ['fid' => 'meta_line', 'label' => 'Línea descriptiva', 'full' => true, 'tab' => 'general', 'maxlength' => 120, 'value' => $c->meta_line, 'ro' => $ro, 'hint' => $ro ? '' : 'Ej: Terrestre · 55 5270 8300'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Estado">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Estado</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'is_active', 'label' => 'Estado', 'type' => 'switch', 'full' => true, 'tab' => 'general', 'value' => (bool) $c->is_active, 'ro' => $ro, 'onT' => 'Activa', 'offT' => 'Inactiva'])
        </div>
        <p class="pyf-note">Inactiva ya no aparece al crear envíos ni recolecciones.</p>
    </section>
</div>

{{-- ===== Insignia ===== --}}
<div class="pyf-secs" data-sap-tab-panel="insignia" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Insignia en listados">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Insignia en listados</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'initials', 'label' => 'Iniciales', 'tab' => 'insignia', 'mono' => true, 'maxlength' => 3, 'value' => $c->initials, 'ro' => $ro, 'hint' => $ro ? '' : 'Ej: ES (máx. 3)'])
            @include($F, ['fid' => 'bg_color', 'label' => 'Color de fondo', 'tab' => 'insignia', 'mono' => true, 'maxlength' => 7, 'value' => $c->bg_color, 'ro' => $ro, 'placeholder' => '#E8EFFD'])
            @include($F, ['fid' => 'text_color', 'label' => 'Color de texto', 'tab' => 'insignia', 'mono' => true, 'maxlength' => 7, 'value' => $c->text_color, 'ro' => $ro, 'placeholder' => '#1D4ED8'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Vista previa">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa</span></div>
        <div class="lgx-preview" data-lgx-badge-preview>
            <span class="lgx-preview__badge" data-pv-badge style="background: {{ $c->bg_color ?: '#f0f1f3' }}; color: {{ $c->text_color ?: '#374151' }}">{{ $c->initials ?: '—' }}</span>
            <span><b data-pv-name>{{ $c->name ?: 'Paquetería' }}</b><br><span class="pv-pill {{ $c->is_active ? 'pv-pill--ok' : 'pv-pill--neu' }}">{{ $c->is_active ? 'Activa' : 'Inactiva' }}</span></span>
        </div>
        <p class="pyf-note">Así se ve en la columna Transportista de Envíos.</p>
    </section>
</div>

{{-- ===== Rastreo ===== --}}
<div class="pyf-secs" data-sap-tab-panel="rastreo" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="URL de rastreo">
        <div class="pyf-sec__h"><span class="pyf-sec__t">URL de rastreo</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'tracking_url_template', 'label' => 'URL de rastreo', 'full' => true, 'tab' => 'rastreo', 'maxlength' => 255, 'value' => $c->tracking_url_template, 'ro' => $ro,
                'hint' => $ro ? '' : 'Ej: https://rastreo.com/?guia= · al final se agrega el número de guía (o usa {guia} donde va)'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Prueba">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Prueba</span></div>
        @include('admin.logistics-v2.partials._kv', ['rows' => [
            ['Guía de ejemplo', $sampleGuia],
            $sample ? ['Enlace resultante', $sample, '#1d4ed8', $sample] : ['Enlace resultante', 'Sin URL: el cliente no verá enlace de rastreo', '#a16207'],
        ]])
    </section>
</div>

@unless ($create)
    {{-- ===== Envíos ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="envios" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Envíos con la paquetería">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Envíos con {{ $c->name }}</span><span class="pyf-sec__meta">{{ $shipCount }} envíos{{ $shipCount > count($ships) ? ' · últimos ' . count($ships) : '' }}</span></div>
            @if ($ships->isEmpty())
                <p class="pyf-empty">Ningún envío usa esta paquetería.</p>
            @else
                <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                    <thead><tr><th>Orden</th><th>Destino</th><th>Guía</th><th>Estatus</th><th>Enviado</th></tr></thead>
                    <tbody>
                        @foreach ($ships as $s)
                            <tr><td class="pyf-mono"><a class="pyf-lnk" href="{{ $s['url'] }}">{{ $s['order'] }}</a></td><td>{{ $s['dest'] }}</td><td class="pyf-mono">{{ $s['guia'] }}</td>
                                <td><span class="pv-pill pv-pill--{{ $s['status_tone'] }}">{{ $s['status_label'] }}</span></td><td class="pyf-mono">{{ $s['sent'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
            <p class="pyf-note"><a class="pyf-lnk" href="{{ route('admin.shipments-v2.index', ['car' => $c->id]) }}">Ver todos en Envíos filtrando por esta paquetería →</a></p>
        </section>
    </div>

    {{-- ===== Recolecciones ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="recolecciones" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Recolecciones asignadas">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Recolecciones asignadas</span><span class="pyf-sec__meta">{{ $pickCount }} recolecciones</span></div>
            @if ($picks->isEmpty())
                <p class="pyf-empty">Ninguna recolección asignada a esta paquetería.</p>
            @else
                <div class="pyf-tbl-wrap"><table class="pyf-tbl">
                    <thead><tr><th>Folio</th><th>Qué se recolecta</th><th>Programada</th><th>Estatus</th></tr></thead>
                    <tbody>
                        @foreach ($picks as $p)
                            <tr><td class="pyf-mono"><a class="pyf-lnk" href="{{ route('admin.pickups-v2.show', $p->id) }}">{{ $p->number }}</a></td>
                                <td>{{ \App\Http\Controllers\Backend\PickupsV2\PickupCatalog::what($p) }}</td><td class="pyf-mono">{{ \App\Support\SapDate::d($p->scheduled_date, '—') }}</td>
                                <td><span class="pv-pill pv-pill--{{ \App\Http\Controllers\Backend\PickupsV2\PickupCatalog::TONES[$p->status] ?? 'neu' }}">{{ \App\Support\PickupStatus::label($p->status) }}</span></td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>

    {{-- ===== Historial ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="historial" hidden>
        <section class="pyf-sec pyf-sec--wide" aria-label="Historial de cambios">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial de cambios</span><span class="pyf-sec__meta">Desde Auditoría</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $history, 'empty' => 'Sin cambios registrados en Auditoría.'])
        </section>
    </div>
@endunless

@unless ($ro)
    @push('lgx-outside')
        <script>
            // Vista previa de la insignia mientras se edita (Iniciales, colores y nombre).
            (function () {
                var f = document.getElementById('lgxForm'), b = document.querySelector('[data-pv-badge]'), n = document.querySelector('[data-pv-name]');
                if (!f || !b) return;
                var hex = /^#[0-9a-fA-F]{6}$/;
                f.addEventListener('input', function () {
                    var v = function (k) { var el = f.querySelector('[name="' + k + '"]'); return el ? el.value.trim() : ''; };
                    b.textContent = v('initials').toUpperCase() || '—';
                    if (hex.test(v('bg_color'))) b.style.background = v('bg_color');
                    if (hex.test(v('text_color'))) b.style.color = v('text_color');
                    if (n) n.textContent = v('name') || 'Paquetería';
                });
            })();
        </script>
    @endpush
@endunless
