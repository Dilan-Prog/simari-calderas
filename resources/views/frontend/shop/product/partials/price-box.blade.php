@php
    // $hasDiscount/$discountPct ya vienen calculados por show.blade.php
    // (@include comparte su scope) -- gallery.blade.php también los usa
    // (badge de descuento sobre la imagen), por eso viven ahí y no aquí.
    // Fijo a MXN: base_price/compare_base_price ya vienen convertidos.
    $currency = 'MXN';
    // $resolvedName ya viene calculado por show.blade.php (@include comparte
    // su scope) -- no se recalcula aquí.
    $quoteMessage = "Hola, me interesa cotizar este producto: {$resolvedName} (SKU: {$product->sku}) - " . route('product.show', $product->slug);
    $quoteWhatsappUrl = 'https://wa.me/' . \App\Models\Setting::get('footer.phone_link', '5214494577320') . '?text=' . urlencode($quoteMessage);
    // Etiquetas manuales del producto (interruptores "Destacados y Badges" del
    // formulario de edición), junto al estado/SKU de la barra superior.
    // OCULTAS por ahora "Destacado" y "Recomendado" (quitar el // para volver a mostrarlas).
    $flagBadges = collect([
        // ['key' => 'featured', 'label' => 'Destacado', 'on' => $product->is_featured],
        ['key' => 'new', 'label' => 'Nuevo', 'on' => $product->is_new && ! $product->is_discontinued],
        // ['key' => 'recommended', 'label' => 'Recomendado', 'on' => $product->is_recommended],
    ])->where('on', true)->values();
    // Meses sin intereses: los marcados en Métodos de Pago, y solo si el producto los acepta.
    $msiMonths = $product->accepts_msi
        ? $paymentMethods->flatMap(fn ($m) => $m->msiMonths())->unique()->sort()->values()
        : collect();
@endphp
<div class="product-price-box">
    @php $showStockInEyebrow = $product->availability !== 'on_order' && ! $product->is_discontinued && (int) $product->stock > 0; @endphp
    {{-- Teléfono: "Disponibles: N" sustituye a la etiqueta y el contador sale de la fila de cantidad (ver product-detail.css). --}}
    {{-- Barra superior: estado/SKU + botón Compartir. Teléfono con Web Share API -> hoja nativa; si no existe,
         o en escritorio, menú (hoja inferior en móvil). Ver productShare() en product-detail.js. --}}
    <div class="product-price-box__topbar">
    <div class="product-price-box__eyebrow {{ $showStockInEyebrow ? 'has-stock' : '' }}">
            {{-- Unidades vendidas = cantidades de este producto en cotizaciones ACEPTADAS (App\Support\QuoteSales). --}}
            @php $soldUnits = $product->accepted_quote_units; @endphp
            @if ($soldUnits > 0)
                <span class="product-price-box__sold" title="Unidades de este producto en cotizaciones aceptadas"><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.9L12 17.8 5.8 21l1.2-6.9-5-4.9 6.9-1z"/></svg> {{ \App\Support\QuoteSales::label($soldUnits) }}</span>
            @endif
            @foreach ($flagBadges as $flag)
                <span class="product-price-box__flag product-price-box__flag--{{ $flag['key'] }}">{{ $flag['label'] }}</span><span class="product-price-box__sep" aria-hidden="true">|</span>
            @endforeach
            <span class="product-price-box__eyebrow-label">{{ $product->availability_label }}</span>@if ($showStockInEyebrow)<span class="product-price-box__eyebrow-stock">Disponibles: {{ $product->stock }}</span>@endif
            <span class="product-price-box__sep" aria-hidden="true">|</span><span class="product-price-box__sku">SKU {{ $product->sku }}</span>
        </div>
    
        @include('frontend.shop.partials.share-button', ['url' => route('product.show', $product->slug), 'title' => $resolvedName])
    </div>
    <h1 class="product-price-box__title">{{ $resolvedName }}</h1>
    @if (! empty($rvSummary))
        {{-- Reseñas de productos: promedio y liga a «Opiniones de clientes» (solo con reseñas publicadas). --}}
        <a class="eq-rv-mini" href="#opiniones" aria-label="{{ number_format($rvSummary['avg'], 1) }} de 5 estrellas, {{ $rvSummary['count'] }} opiniones">
            <span class="eq-rvs" aria-hidden="true"><span class="eq-rvs__bg">★★★★★</span><span class="eq-rvs__fg" style="width:{{ $rvSummary['avg'] / 5 * 100 }}%">★★★★★</span></span>
            <b>{{ number_format($rvSummary['avg'], 1) }}</b> <u>{{ $rvSummary['count'] }} {{ $rvSummary['count'] === 1 ? 'opinión' : 'opiniones' }}</u>
        </a>
    @endif

    @if ($product->availability === 'on_order' && $product->lead_time_text)
        <div class="product-price-box__shipping-note">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
            Tiempo de entrega estimado: {{ $product->lead_time_text }}
        </div>
    @endif

    @if ($product->is_discontinued)
        {{-- Ya no se fabrica: sin precio, envío, cantidad, carrito ni formas de pago. --}}
        <div class="product-price-box__discontinued" role="note">
            <strong>Descontinuado</strong>
            <span>Este modelo ya no se fabrica. Te ayudamos a elegir su reemplazo.</span>
        </div>
        <div class="product-price-box__actions">
            <a href="{{ $product->replacementWhatsappUrl() }}" target="_blank" rel="noopener nofollow" class="product-price-box__replace-btn" data-ad-track="quote_start" data-ad-element="producto" data-product-id="{{ $product->id }}">Cotizar reemplazo</a>
        </div>
    @else
    @if ($hasDiscount)
        <div class="product-price-box__discount-row">
            <span class="product-price-box__discount-badge">{{ $discountPct }}% OFF</span>
            <span class="product-price-box__original">${{ number_format($product->compare_base_price, 2) }}</span>
        </div>
    @endif
    <div class="product-price-box__price">${{ number_format($product->base_price, 2) }} {{ $currency }}</div>
    <div class="product-price-box__iva">Precio + IVA</div>
    {{-- En todos los productos (USD y MXN): los precios dependen del tipo de cambio de Configuración > Ecommerce. --}}
    <div class="product-price-box__fx-note" role="note">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="11" x2="12" y2="17"/><circle cx="12" cy="7.5" r="0.6" fill="currentColor"/></svg>
        <span>El precio está sujeto al tipo de cambio del día, ya que es un producto en dólares.</span>
    </div>
    <style>
        .eq-shop-product .product-price-box__iva + .product-price-box__fx-note,
        .product-price-box__fx-note{display:flex;align-items:flex-start;gap:6px;margin:-4px 0 12px;font-size:12.5px;line-height:1.4;color:#6b7280}
        .product-price-box__fx-note svg{flex:0 0 auto;margin-top:2px;color:#ff6213}
    </style>
    @php
        // Misma precedencia que el carrito (Products::shippingInfo()):
        // costo propio del producto > Regla de Envío de su marca > de su
        // categoría > gratis. Antes aquí solo se miraba el costo propio y
        // los productos cubiertos por una regla parecían sin cargo.
        $shipInfo = $product->shippingInfo();
        // A qué se suma el monto para el envío gratis: el carrito completo
        // (costo propio del producto) o solo los productos de la misma
        // marca/categoría de la regla (ver Cart::shippingGroups()).
        $shipScope = match ($shipInfo['source']) {
            'brand'    => $product->brand?->name ? 'en productos de la marca ' . $product->brand->name : 'en productos de esta marca',
            'category' => $product->category?->name ? 'en productos de la línea ' . $product->category->name : 'en productos de esta línea',
            default    => null,
        };
    @endphp
    {{-- qualifies: una pieza ya alcanza el mínimo, igual que en el carrito. --}}
    @php $noFreeShipping = ($shipInfo['cost'] > 0 || $shipInfo['quoted']) && ! $shipInfo['qualifies']; @endphp
    <div class="product-price-box__shipping {{ $noFreeShipping ? 'product-price-box__shipping--paid' : '' }}">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7h11l4 4v6h-2M3 7v10h2M3 7l2-3h7l2 3M7 21a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 21a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>
        {{ $shipInfo['qualifies'] ? 'Este producto tiene envío gratis a toda la República Mexicana.' : 'Envío a toda la República Mexicana' }}
    </div>
    @if ($noFreeShipping)
        <div class="product-price-box__shipping-note product-price-box__shipping-note--warning" role="note">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="7" x2="12" y2="13"/><circle cx="12" cy="16.5" r="0.6" fill="currentColor"/></svg>
            <span class="product-price-box__shipping-text">
                <strong>Este producto no cuenta con envío gratis.</strong>
                @if ($shipInfo['threshold'])
                    Para obtener envío gratis, tu compra {{ $shipScope ? $shipScope . ' ' : '' }}debe sumar al menos ${{ number_format($shipInfo['threshold'], 2) }} MXN.
                @endif
                <span class="product-price-box__shipping-sub">
                    @if ($shipInfo['cost'] > 0)
                        Costo de envío: ${{ number_format($shipInfo['cost'], 2) }} MXN.
                    @else
                        El envío se cotiza aparte según tu dirección y los productos de tu pedido; te contactaremos con el costo antes de enviarlo.
                    @endif
                </span>
            </span>
        </div>
    @endif

    @if ($msiMonths->isNotEmpty())
        <div class="product-price-box__shipping-note">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
            {{ $msiMonths->count() > 1 ? 'Hasta ' : '' }}{{ $msiMonths->max() }} meses sin intereses con tarjetas participantes
        </div>
    @endif

    <div class="product-qty-row">
        <div class="product-qty-stepper">
            <button type="button" @click="dec()" :disabled="qty <= 1" aria-label="Disminuir cantidad">−</button>
            <span class="product-qty-stepper__value" x-text="qty"></span>
            <button type="button" @click="inc()" :disabled="qty >= max" aria-label="Aumentar cantidad">+</button>
        </div>
        @if ($product->availability !== 'on_order')
            <span class="product-qty-available">{{ $product->stock }} disponibles</span>
        @endif
    </div>

    <div class="product-price-box__actions">
        @if ($product->is_purchasable)
            <form method="POST" action="{{ route('cart.buy-now') }}" class="product-price-box__buy-form" data-buy-now>
                @csrf
                <input type="hidden" name="product_id" value="{{ $product->id }}">
                <input type="hidden" name="quantity" value="1" :value="qty">
                <input type="hidden" name="visitor_uuid">
                <button type="submit" class="product-price-box__buy-btn" data-product-id="{{ $product->id }}"
                    data-sku="{{ $product->sku }}" data-name="{{ $resolvedName }}" data-price="{{ $product->base_price }}">Comprar ahora</button>
            </form>
        @endif
        <button type="button" class="product-price-box__add-btn" data-product-id="{{ $product->id }}"
            data-sku="{{ $product->sku }}" data-name="{{ $resolvedName }}" data-price="{{ $product->base_price }}"
            @if(!$product->is_purchasable) disabled @endif>
            {{ $product->is_purchasable ? 'Agregar al carrito' : 'No disponible' }}
        </button>
        {{-- Sin compra posible, cotizar es la única salida: se queda como botón. --}}
        @unless ($product->is_purchasable)
            <a href="{{ $quoteWhatsappUrl }}" target="_blank" rel="noopener nofollow" class="product-price-box__quote-btn" data-ad-track="quote_start" data-ad-element="producto" data-product-id="{{ $product->id }}">Solicitar cotización</a>
        @endunless
    </div>
    @if ($product->is_purchasable)
        <a href="{{ $quoteWhatsappUrl }}" target="_blank" rel="noopener nofollow" class="product-price-box__quote-link" data-ad-track="quote_start" data-ad-element="producto" data-product-id="{{ $product->id }}">Solicitar cotización</a>
    @endif
    @endif

    @if ($product->short_description)
        <div class="product-price-box__highlights">
            <div class="product-price-box__highlights-title">Lo que debes saber de este producto</div>
            <p>{{ $product->resolveVariables($product->short_description) }}</p>
        </div>
    @endif

    @php
        $quickFacts = collect([
            ['label' => 'Marca', 'value' => $product->brand?->name],
            ['label' => 'Modelo', 'value' => $product->model],
            ['label' => 'SKU', 'value' => $product->sku],
            ['label' => 'Categoría', 'value' => $product->category?->name],
            ['label' => 'Disponibilidad', 'value' => $product->availability_label],
            ['label' => 'Unidad de medida', 'value' => $product->stock_unit],
        ])->filter(fn ($fact) => filled($fact['value']));
    @endphp
    @if ($quickFacts->isNotEmpty())
        <dl class="product-price-box__facts">
            @foreach ($quickFacts as $fact)
                <div class="product-price-box__facts-row">
                    <dt>{{ $fact['label'] }}</dt>
                    <dd>{{ $fact['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @php
        // Descuento de contado sobre base_price (sin IVA) -- misma
        // convención de toda la página (precio mostrado siempre sin IVA +
        // nota aparte). 0/sin configurar = "sin descuento", el panel se
        // degrada mostrando precio normal sin badge ni tachado.
        $cashDiscountPercent = (float) \App\Models\Setting::get('ecommerce.cash_discount_percent', 0);
        $hasCashDiscount = $cashDiscountPercent > 0;
        $cashPrice = $hasCashDiscount
            ? round($product->base_price * (1 - $cashDiscountPercent / 100), 2)
            : $product->base_price;

        // Tier 1 (contado) = todo método activo excepto crédito (línea de
        // crédito no es "pago de contado"). Tier 2 (a meses) = los que tienen
        // meses sin intereses marcados, si el producto los acepta, y Mercado
        // Pago en cualquier producto: su página ofrece los plazos con
        // intereses (el cobro con tarjeta en el sitio, sin MSI, es a 1 pago).
        $tier1Methods = $paymentMethods->where('type', '!=', 'credito')->values();
        $acceptsMsi = (bool) $product->accepts_msi;
        $mpInstallments = \App\Services\MercadoPago\MercadoPagoPaymentService::isReady('checkout_pro');
        $tier2Methods = $tier1Methods->filter(fn ($m) => ($acceptsMsi && $m->msiMonths()) || ($mpInstallments && $m->isMercadoPago()))->values();
        $showsInvoicing = $tier1Methods->contains(fn ($m) => $m->allows_invoicing);
    @endphp

    {{-- Compra protegida --}}
    @unless ($product->is_discontinued)
    <div class="product-price-box__trust">
        <svg class="product-price-box__trust-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#ff6213" stroke-width="2">
            <path d="M12 2l8 4v6c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6z"></path>
        </svg>
        <span class="product-price-box__trust-label">Compra 100% protegida</span>
    </div>
    @endunless

    {{-- Bloques dinámicos de la zona "sidebar" (carrusel de fichas chicas),
         justo arriba de "Medios de pago". Sin bloques no se pinta nada. --}}
    @if (isset($blocksSidebar) && $blocksSidebar->isNotEmpty())
        <div class="product-price-box__blocks">
            @foreach ($blocksSidebar as $sidebarBlock)
                @php $sidebarView = 'frontend.shop.home.sections.' . str_replace('_', '-', $sidebarBlock->type); @endphp
                @includeIf($sidebarView, ['section' => $sidebarBlock])
            @endforeach
        </div>
    @endif

    {{-- Medios de pago --}}
    @if ($tier1Methods->isNotEmpty() && ! $product->is_discontinued)
        <div class="product-price-box__payments">
            <div class="product-price-box__payments-header">
                <div>
                    <div class="product-price-box__payments-eyebrow">MEDIOS DE PAGO</div>
                    <div class="product-price-box__payments-title">Tu comodidad, tu pago.</div>
                </div>
                @if ($showsInvoicing)
                    <div class="product-price-box__payments-badge">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#ff6213" stroke-width="2.5"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                        <span>Factura CFDI 4.0</span>
                    </div>
                @endif
            </div>

            <div class="product-price-box__payments-body">
                {{-- Tier 1: contado --}}
                <div class="product-price-box__tier">
                    <div class="product-price-box__tier-header">
                        <div class="product-price-box__tier-title">1 · Pago de contado</div>
                        @if ($hasCashDiscount)
                            <span class="product-price-box__tier-badge">Ahorras {{ rtrim(rtrim(number_format($cashDiscountPercent, 2), '0'), '.') }}%</span>
                        @endif
                    </div>

                    <div class="product-price-box__tier-price-row">
                        <span class="product-price-box__tier-price">${{ number_format($cashPrice, 2) }}</span>
                        @if ($hasCashDiscount)
                            <span class="product-price-box__tier-price-original">${{ number_format($product->base_price, 2) }}</span>
                        @endif
                    </div>
                    <div class="product-price-box__tier-note">
                        {{ $hasCashDiscount ? 'Precio con descuento pagando de contado, más IVA.' : 'Precio de contado, más IVA.' }} Métodos disponibles abajo.
                    </div>

                    <div class="product-price-box__tier-methods">
                        {{-- La tarjeta se cobra con Mercado Pago; sin decirlo, el cliente solo ve el nombre del método. --}}
                        @if ($tier1Methods->contains(fn ($m) => $m->isMercadoPago()))
                            <div class="product-price-box__method product-price-box__method--card">
                                <div class="product-price-box__method-logo product-price-box__method-logo--cards">
                                    <img src="{{ asset('images/payment-logos/visa.jpg') }}" alt="Visa">
                                    <img src="{{ asset('images/payment-logos/mastercard.jpg') }}" alt="Mastercard">
                                    <img src="{{ asset('images/payment-logos/amex.webp') }}" alt="American Express">
                                </div>
                                <span class="product-price-box__method-name">Tarjeta de crédito o débito</span>
                            </div>
                        @endif
                        @foreach ($tier1Methods as $method)
                            <div class="product-price-box__method">
                                @if ($method->logo_url)
                                    <img class="product-price-box__method-logo" src="{{ $method->logo_url }}" alt="{{ $method->name }}">
                                @elseif ($method->isMercadoPago())
                                    <div class="product-price-box__method-logo product-price-box__method-logo--mp">
                                        @include('frontend.shop.partials.mercadopago-logo', ['width' => 40, 'height' => 40])
                                    </div>
                                @else
                                    <div class="product-price-box__method-logo product-price-box__method-logo--placeholder">{{ mb_strtoupper(mb_substr($method->name, 0, 2)) }}</div>
                                @endif
                                <span class="product-price-box__method-name">{{ $method->name }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Tier 2: a meses, con el mismo cuadro que el checkout --}}
                @foreach ($tier2Methods as $method)
                    @php($methodMsi = $acceptsMsi ? $method->msiMonths() : [])
                    <div class="product-price-box__tier">
                        <div class="product-price-box__tier-header">
                            <div class="product-price-box__tier-title">{{ $loop->iteration + 1 }} · Paga a meses con {{ $method->isMercadoPago() ? 'Mercado Pago' : $method->name }}</div>
                            @if ($method->logo_url)
                                <img class="product-price-box__msi-logo" src="{{ $method->logo_url }}" alt="">
                            @elseif ($method->isMercadoPago())
                                @include('frontend.shop.partials.mercadopago-logo', ['class' => 'product-price-box__msi-logo', 'width' => 28, 'height' => 28])
                            @endif
                        </div>
                        @if ($method->isMercadoPago())
                            <div class="product-price-box__tier-note">Paga con tarjeta, saldo en Mercado Pago o efectivo en tiendas.</div>
                        @endif
                        @if ($methodMsi)
                        <span class="product-price-box__msi-badge">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#00bcff" stroke-width="2"><rect x="3" y="5" width="18" height="16" rx="2.5"/><path d="M8 3v4M16 3v4M3 10.5h18" stroke-linecap="round"/></svg>
                            {{ count($methodMsi) > 1 ? 'Hasta ' : '' }}{{ max($methodMsi) }} meses sin intereses
                        </span>
                        @endif
                        @include('frontend.shop.partials.installment-plans', ['total' => $product->final_price])
                        @if ($methodMsi)
                            <div class="product-price-box__tier-note product-price-box__msi-foot">Con tarjetas de crédito participantes. Monto calculado sobre el precio del producto con IVA, sin envío.</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
