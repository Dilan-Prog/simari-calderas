{{-- «Mis compras» de /cuenta (diseño 5-cuenta, Reseñas de productos): productos ya entregados de los pedidos del cliente.
     Sin reseña → «Calificar» (mismo formulario que el enlace del pedido); con reseña → su estado. $purchases viene de
     AccountController (App\Support\ProductReviews::purchasesFor). --}}
<section class="eqo eq-mc" x-show="section === 'compras'" x-cloak>
    <h1 class="portal-title">Mis compras</h1>
    <p class="eq-mc__intro">Califica los productos que ya te entregamos. Tu opinión aparece en la tienda como «Compra verificada».</p>

    @if ($purchases->isEmpty())
        <div class="eqo-empty">
            <p>Cuando te entreguemos un pedido, aquí podrás calificar sus productos.</p>
            <a href="{{ route('catalog.index') }}" class="eqo-btn">Ver productos</a>
        </div>
    @else
        <div class="eq-mc__list">
            @foreach ($purchases as $p)
                @php $rv = $p['review']; @endphp
                <div class="eq-mc__row">
                    <div class="eq-mc__img">@if ($p['image'])<img src="{{ $p['image'] }}" alt="" loading="lazy">@else<span>Foto</span>@endif</div>
                    <div class="eq-mc__info">
                        <div class="eq-mc__name">{{ $p['name'] }}</div>
                        <div class="eq-mc__meta">Pedido #{{ $p['order_number'] }}@if ($p['delivered_at']) · entregado el {{ \App\Support\SapDate::d($p['delivered_at']) }}@endif</div>
                    </div>
                    <div class="eq-mc__act">
                        @if (! $rv)
                            <a class="eq-mc__btn" href="{{ route('shop.reviews.rate', [$p['order_type'], $p['order_id'], $p['product_id']]) }}">Calificar</a>
                        @else
                            <span class="eq-mc__stars" aria-label="{{ $rv->rating }} de 5 estrellas">{{ str_repeat('★', $rv->rating) }}<span>{{ str_repeat('★', 5 - $rv->rating) }}</span></span>
                            @if ($rv->isPublished())
                                <span class="eq-mc__pill eq-mc__pill--ok">Tu opinión está publicada</span>
                                @if ($p['slug'])<a class="eq-mc__lnk" href="{{ route('product.show', $p['slug']) }}#opiniones">Ver</a>@endif
                            @elseif ($rv->isEditableByCustomer())
                                <span class="eq-mc__pill eq-mc__pill--warn">En revisión</span>
                                <a class="eq-mc__lnk" href="{{ route('shop.reviews.rate', [$p['order_type'], $p['order_id'], $p['product_id']]) }}">Cambiar</a>
                            @else
                                <span class="eq-mc__pill">Revisada</span>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</section>
