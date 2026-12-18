{{--
    Pedidos v2 · Posiciones (rejilla ALV + detalle de posición + totales).
    Lo monta orders-items.js: window.OrdersItems.mount(este <section>, opts) desde orders-doc.js.
    Columnas: Material, Descripción, Cant. pedida, Entregada, Pendiente, UM, Almacén, Fecha de entrega, Precio, Importe, Situación.
--}}
@php
    $oiProductUrl = $u['product'] ?? (\Illuminate\Support\Facades\Route::has('admin.products-v2.show')
        ? route('admin.products-v2.show', ['id' => '__ID__'])
        : '');
    $oiEditable = ! $ro;
@endphp
<section class="qi oi" data-ov2-items aria-label="Posiciones del pedido"
         data-product-url="{{ $oiProductUrl }}"
         data-editable="{{ $oiEditable ? '1' : '0' }}">

    {{-- Zona 2 · Rejilla de posiciones --}}
    <div class="qi-zone" data-qi-zone="grid">
        <div class="qi-zhead">
            <b class="qi-ztitle">Posiciones</b>
            <span class="qi-zinfo" data-qi-info>{{ count($o['items'] ?? []) }} posiciones · {{ $o['currency'] ?? 'MXN' }}</span>
            <span class="qi-chips" data-qi-chips></span>
            <span class="qi-zhelp" data-qi-help>Material: lupa, F4 o doble clic busca el producto · Almacén: F4 · Fecha: F4 calendario · F2 edita · Esc cancela</span>
        </div>
        <div class="qi-grid" data-qi-grid role="grid" tabindex="0"
             aria-label="Rejilla de posiciones del pedido. Flechas para moverte, F2 para editar; en Material y Almacén, F4 abre la búsqueda; en Fecha de entrega, F4 abre el calendario.">
            <noscript><div class="qi-empty">Las posiciones necesitan JavaScript.</div></noscript>
        </div>
        <div class="qi-gbar" role="toolbar" aria-label="Acciones de la rejilla" data-qi-bar></div>
    </div>

    {{-- Zona 3 · Detalle de posición (datos, cantidades, entregas, condiciones, historial) --}}
    <div class="qi-zone qi-detail" data-qi-zone="detail" aria-label="Detalle de posición" data-qi-detail></div>
</section>
