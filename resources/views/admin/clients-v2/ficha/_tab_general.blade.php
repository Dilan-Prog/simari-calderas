{{-- Pestaña General: «Información personal» (principal) e «Información adicional» (lateral). --}}
@php
    use App\Support\ClientCatalogs;
    $statusOpts = array_map(fn ($s) => $s[0], ClientCatalogs::STATUS);
@endphp
<div class="clf-panel" data-sap-tab-panel="general" @if ($activeTab !== 'general') hidden @endif>
    <div class="clf-secs">
        <section class="clf-sec is-main">
            <div class="clf-sec__head"><span class="clf-sec__t">Información personal</span></div>
            <div class="clf-form">
                @include('admin.clients-v2.ficha._field', ['k' => 'name', 'l' => 'Nombre completo', 'req' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'company', 'l' => 'Empresa', 'req' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'email', 'l' => 'Email'])
                @include('admin.clients-v2.ficha._field', ['k' => 'phone', 'l' => 'Teléfono', 'req' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'wa', 'l' => 'WhatsApp', 'hint' => 'Vacío = el mismo que el teléfono'])
                @include('admin.clients-v2.ficha._field', ['k' => 'rfc', 'l' => 'RFC', 'mono' => true])
                @include('admin.clients-v2.ficha._field', ['k' => 'tipo', 'l' => 'Tipo de persona', 'type' => 'f4', 'opts' => ClientCatalogs::TIPO_PERSONA, 'placeholder' => 'Seleccionar…'])
                @include('admin.clients-v2.ficha._field', ['k' => 'doc', 'l' => 'Tipo de documento', 'type' => 'f4', 'opts' => ClientCatalogs::DOCUMENT, 'placeholder' => 'Sin especificar'])
                @include('admin.clients-v2.ficha._field', ['k' => 'src', 'l' => '¿Cómo nos conoció?', 'type' => 'f4', 'req' => true, 'opts' => ClientCatalogs::SOURCE, 'placeholder' => 'Seleccionar…'])
            </div>
        </section>
        <section class="clf-sec is-side">
            <div class="clf-sec__head"><span class="clf-sec__t">Información adicional</span></div>
            <div class="clf-form">
                @include('admin.clients-v2.ficha._field', ['k' => 'status', 'l' => 'Estado del cliente', 'type' => 'f4', 'req' => true, 'full' => true, 'opts' => $statusOpts])
                @include('admin.clients-v2.ficha._field', ['k' => 'tags', 'l' => 'Etiquetas', 'type' => 'f4', 'multi' => true, 'full' => true, 'opts' => []])
                @include('admin.clients-v2.ficha._field', ['k' => 'notes', 'l' => 'Notas internas', 'type' => 'area', 'full' => true])
            </div>
        </section>
    </div>
</div>
