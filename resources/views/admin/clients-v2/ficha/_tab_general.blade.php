{{-- Pestaña General: «Información personal» (principal) e «Información adicional» (lateral). --}}
@php
    use App\Support\ClientCatalogs;
    use App\Support\TrafficChannel;
    $origin = array_filter([
        'Sitio y página de entrada' => implode(' → ', array_filter([$customer->channel_referrer, $customer->channel_page])),
        'Campaña' => (string) $customer->channel_campaign,
        'Clic de otras redes' => TrafficChannel::clickIdsText($customer->click_ids),
    ]);
    $statusOpts = array_map(fn ($s) => $s[0], ClientCatalogs::STATUS);
@endphp
<div class="clf-panel" data-sap-tab-panel="general" @if ($activeTab !== 'general') hidden @endif>
    <div class="clf-secs">
        <section class="clf-sec is-main">
            <div class="clf-sec__head"><span class="clf-sec__t">Información personal</span></div>
            <div class="clf-form">
                @include('admin.clients-v2.ficha._field', ['k' => 'name', 'l' => 'Nombre completo', 'req' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'company', 'l' => 'Empresa'])
                @include('admin.clients-v2.ficha._field', ['k' => 'email', 'l' => 'Email'])
                @include('admin.clients-v2.ficha._field', ['k' => 'phone', 'l' => 'Teléfono'])
                @include('admin.clients-v2.ficha._field', ['k' => 'wa', 'l' => 'WhatsApp', 'hint' => 'Vacío = el mismo que el teléfono'])
                @include('admin.clients-v2.ficha._field', ['k' => 'web', 'l' => 'Sitio web', 'link' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'rfc', 'l' => 'RFC', 'mono' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'tipo', 'l' => 'Tipo de persona', 'type' => 'f4', 'opts' => ClientCatalogs::TIPO_PERSONA, 'placeholder' => 'Seleccionar…'])
                @include('admin.clients-v2.ficha._field', ['k' => 'doc', 'l' => 'Tipo de documento', 'type' => 'f4', 'opts' => ClientCatalogs::DOCUMENT, 'placeholder' => 'Sin especificar'])
                @include('admin.clients-v2.ficha._field', ['k' => 'src', 'l' => '¿Cómo nos conoció?', 'type' => 'f4', 'req' => true, 'opts' => ClientCatalogs::sources(), 'placeholder' => 'Seleccionar…'])
            </div>
        </section>
        <section class="clf-sec is-side">
            <div class="clf-sec__head"><span class="clf-sec__t">Información adicional</span></div>
            <div class="clf-form">
                @include('admin.clients-v2.ficha._field', ['k' => 'status', 'l' => 'Estado del cliente', 'type' => 'f4', 'req' => true, 'full' => true, 'opts' => $statusOpts])
                @include('admin.clients-v2.ficha._field', ['k' => 'tags', 'l' => 'Etiquetas', 'type' => 'f4', 'multi' => true, 'full' => true, 'opts' => []])
                @if (\App\Models\AdVisit::supportsChannel())
                    @include('admin.clients-v2.ficha._field', ['k' => 'channel', 'l' => 'Llegó por', 'type' => 'f4', 'full' => true, 'opts' => TrafficChannel::all(), 'placeholder' => 'Sin dato',
                        'hint' => $customer->channel_manual ? 'corregido a mano' : null])
                    @foreach ($origin as $label => $text)
                        <label class="clf-f is-full"><span class="clf-f__l"><span class="clf-f__lt">{{ $label }}</span></span><input class="fld clf-in" readonly value="{{ $text }}" title="{{ $text }}"></label>
                    @endforeach
                @endif
                @include('admin.clients-v2.ficha._field', ['k' => 'notes', 'l' => 'Notas internas', 'type' => 'area', 'full' => true])
            </div>
        </section>
    </div>
</div>
