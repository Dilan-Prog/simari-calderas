@props(['product', 'name'])

{{-- Botones de compra de una tarjeta. «Solicitar cotización» vive solo en la ficha.
     Los data-* del botón son para la medición (buy-now.js). --}}
@if ($product->is_purchasable)
    <form method="POST" action="{{ route('cart.buy-now') }}" class="product-card__buy-form" data-buy-now>
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        <input type="hidden" name="quantity" value="1">
        <input type="hidden" name="visitor_uuid">
        <button type="submit" class="product-card__buy-btn" data-product-id="{{ $product->id }}"
            data-sku="{{ $product->sku }}" data-name="{{ $name }}" data-price="{{ $product->base_price }}">Comprar ahora</button>
    </form>
    <button type="button" class="product-card__add-btn" data-product-id="{{ $product->id }}"
        data-sku="{{ $product->sku }}" data-name="{{ $name }}" data-price="{{ $product->base_price }}" aria-label="Agregar al carrito">Agregar<span class="product-card__btn-rest"> al carrito</span></button>
@else
    <button type="button" class="product-card__add-btn" disabled>No disponible</button>
@endif
