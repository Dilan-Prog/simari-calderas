{{-- Carritos abandonados v2 · paneles de la ficha (Ecommerce-abandoned-carts.dc.html). Variables de AbandonedCartsV2\FichaController::show. --}}
@php
    $P = 'admin.logistics-v2.partials.';
    $F = $P . '_field';
    $m = fn ($n) => \App\Support\LogisticsV2\Grid::money($n);
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Cliente / contacto">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Cliente / contacto</span>
            @if ($client)<a class="lgx-btn" href="{{ $client }}">Ver ficha de cliente</a>@endif</div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'name', 'label' => 'Nombre', 'full' => true, 'tab' => 'general', 'value' => $who['name'], 'hint' => $c->customer ? 'Cliente con cuenta' : ($c->contact_name ? 'Capturado en el checkout' : 'No dejó su nombre')])
            @include($F, ['fid' => 'email', 'label' => 'Correo', 'tab' => 'general', 'value' => $who['email'] ?: 'Sin correo', 'hint' => $c->customer ? 'De su cuenta o del checkout' : 'Del checkout'])
            @include($F, ['fid' => 'phone', 'label' => 'Teléfono', 'tab' => 'general', 'value' => $who['phone'] ?: 'Sin teléfono'])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Actividad">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Actividad</span></div>
        @include($P . '_kv', ['rows' => $activity])
        <p class="pyf-note">Sale de la lista al convertirse en orden o al descartarlo.</p>
    </section>
</div>

{{-- ===== Artículos ===== --}}
<div class="pyf-secs" data-sap-tab-panel="articulos" hidden>
    <section class="pyf-sec pyf-sec--main" aria-label="Artículos en el carrito">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Artículos en el carrito</span><span class="pyf-sec__meta">Precio sin IVA al momento de agregarlo</span></div>
        <div class="pyf-tbl-wrap"><table class="pyf-tbl">
            <thead><tr><th>SKU</th><th>Producto</th><th class="is-r">Cant.</th><th class="is-r">Precio</th><th class="is-r">Importe</th></tr></thead>
            <tbody>
                @forelse ($c->items as $i)
                    <tr><td class="pyf-mono">{{ $i->product?->sku ?: '—' }}</td>
                        <td><b>@if ($i->product && ! $i->product->trashed())<a class="pyf-lnk" href="{{ route('admin.products-v2.show', $i->product_id) }}">{{ $i->product->name }}</a>@else{{ $i->product?->name ?? 'Producto eliminado' }}@endif</b></td>
                        <td class="is-r">{{ $i->quantity }}</td><td class="is-r">{{ $m($i->unit_price_snapshot) }}</td><td class="is-r">{{ $m($i->lineTotal()) }}</td></tr>
                @empty
                    <tr><td colspan="5">El carrito ya no tiene artículos.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Total">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Total</span></div>
        @include($P . '_kv', ['rows' => [['Artículos', (string) $pieces], ['Valor potencial (sin IVA)', $value, '#c2410c']]])
    </section>
</div>

{{-- ===== Historial ===== --}}
<div class="pyf-secs" data-sap-tab-panel="historial" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Historial">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Historial</span></div>
        @include($P . '_timeline', ['items' => $history])
    </section>
</div>

@push('scripts')
    <script defer src="{{ asset('js/admin/sap/abandoned-carts.js') }}?v={{ @filemtime(public_path('js/admin/sap/abandoned-carts.js')) }}"></script>
@endpush
