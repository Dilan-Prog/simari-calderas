{{-- Pestaña Direcciones: «Dirección fiscal» (principal) y «Dirección de envío» (lateral, con la nota del diseño). --}}
<div class="clf-panel" data-sap-tab-panel="direcciones" @if ($activeTab !== 'direcciones') hidden @endif>
    <div class="clf-secs">
        <section class="clf-sec is-main">
            <div class="clf-sec__head"><span class="clf-sec__t">Dirección fiscal</span></div>
            <div class="clf-form">
                @include('admin.clients-v2.ficha._field', ['k' => 'fStreet', 'l' => 'Calle y número', 'full' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'fCity', 'l' => 'Ciudad'])
                @include('admin.clients-v2.ficha._field', ['k' => 'fState', 'l' => 'Estado'])
                @include('admin.clients-v2.ficha._field', ['k' => 'fZip', 'l' => 'C.P.', 'mono' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'fCountry', 'l' => 'País'])
            </div>
        </section>
        <section class="clf-sec is-side">
            <div class="clf-sec__head"><span class="clf-sec__t">Dirección de envío</span></div>
            <div class="clf-form">
                @include('admin.clients-v2.ficha._field', ['k' => 'same', 'l' => 'Misma que fiscal', 'type' => 'switch', 'full' => true, 'onT' => 'Sí, usar la fiscal', 'offT' => 'No, otra dirección'])
                @include('admin.clients-v2.ficha._field', ['k' => 'sStreet', 'l' => 'Calle y número', 'full' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'sCity', 'l' => 'Ciudad'])
                @include('admin.clients-v2.ficha._field', ['k' => 'sZip', 'l' => 'C.P.', 'mono' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'sRef', 'l' => 'Referencia de ubicación', 'type' => 'area', 'full' => true])
            </div>
            <div class="clf-sec__note" title="La dirección predeterminada se usa en cotizaciones, envíos y servicios técnicos.">La dirección predeterminada se usa en cotizaciones, envíos y servicios técnicos.</div>
        </section>
    </div>
</div>
