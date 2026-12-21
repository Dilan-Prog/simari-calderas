@extends('frontend.shop.layouts.master')

{{-- Reseñas de productos · formulario del cliente (diseño 4-enlace). Lo usan el enlace del pedido /r/{token} y
     «Mis compras» → Calificar (ProductReviewController). $products: productos del pedido con su reseña (si ya existe) y
     si todavía se puede cambiar (solo mientras esté pendiente). Funciona sin JS (estrellas = radios); reviews.js agrega la
     etiqueta de las estrellas y la vista previa de fotos. Campo «website» oculto = honeypot. --}}
@php
    $shopVite = ['resources/css/frontend/shop/reviews-page.css', 'resources/js/frontend/shop/reviews.js'];
    $labels = \App\Support\ProductReviews::STAR_LABELS;
    $max = \App\Support\ProductReviews::MAX_PHOTOS;
    $flash = session('review_status');
    $editable = $products->where('editable', true);
@endphp

@section('title', 'Califica tu compra — Equiterm Industries')
@section('description', 'Califica los productos de tu compra en Equiterm Industries.')
@section('robots', 'noindex,nofollow')

@section('content')
<div class="eq-rv-page">
    <div class="eq-rv-wrap">
        @if ($back)
            <a class="eq-rv-back" href="{{ $back }}">← Volver a mis compras</a>
        @endif
        <h1 class="eq-rv-h1">{{ $heading }}</h1>
        <p class="eq-rv-sub">{{ $sub }}</p>

        @if ($flash === 'thanks')
            <div class="eq-rv-flash" role="status">¡Gracias! Recibimos tu opinión. La publicamos en cuanto la revisemos; mientras tanto puedes cambiarla aquí.</div>
        @elseif ($flash === 'locked')
            <div class="eq-rv-flash eq-rv-flash--warn" role="status">Tu opinión ya fue revisada, así que ya no se puede cambiar.</div>
        @endif
        @if ($errors->any())
            <div class="eq-rv-flash eq-rv-flash--bad" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="eq-rv-form" data-rv-form data-max-photos="{{ $max }}" novalidate>
            @csrf
            <div class="eq-rv-hp" aria-hidden="true">
                <label>No llenes este campo <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            @foreach ($products as $p)
                @php
                    $pid = $p['product_id'];
                    $rv = $p['review'];
                    $cur = (int) old("reviews.$pid.rating", $rv?->rating);
                @endphp
                <section class="eq-rv-card" aria-labelledby="rv-p{{ $pid }}">
                    <div class="eq-rv-prod">
                        <div class="eq-rv-prod__img">
                            @if ($p['image'])<img src="{{ $p['image'] }}" alt="" loading="lazy">@else<span>Foto</span>@endif
                        </div>
                        <div>
                            <h2 class="eq-rv-prod__name" id="rv-p{{ $pid }}">{{ $p['name'] }}</h2>
                            <div class="eq-rv-prod__meta">SKU {{ $p['sku'] }}@if ($p['delivered_at']) · entregado el {{ \App\Support\SapDate::d($p['delivered_at']) }}@endif</div>
                        </div>
                    </div>

                    @if (! $p['editable'])
                        <div class="eq-rv-locked">
                            <span class="eq-rv-stars-ro" aria-label="{{ $rv->rating }} de 5 estrellas">{{ str_repeat('★', $rv->rating) }}<span>{{ str_repeat('★', 5 - $rv->rating) }}</span></span>
                            @if ($rv->isPublished())
                                <b>Tu opinión está publicada.</b> Gracias por ayudar a otros clientes.
                            @else
                                <b>Ya revisamos tu opinión.</b> No se puede cambiar.
                            @endif
                        </div>
                    @else
                        <fieldset class="eq-rv-rate" data-rv-stars>
                            <legend class="eq-rv-lbl">¿Cómo calificas este producto?</legend>
                            <div class="eq-rv-stars">
                                @for ($s = 1; $s <= 5; $s++)
                                    <input type="radio" id="rv{{ $pid }}-s{{ $s }}" name="reviews[{{ $pid }}][rating]" value="{{ $s }}" @checked($cur === $s)>
                                    <label for="rv{{ $pid }}-s{{ $s }}" title="{{ $labels[$s] }}"><span class="eq-rv-sr">{{ $s }} {{ $s === 1 ? 'estrella' : 'estrellas' }} · {{ $labels[$s] }}</span>★</label>
                                @endfor
                                <span class="eq-rv-stars__txt" data-rv-star-txt data-empty="Toca las estrellas">{{ $cur ? $labels[$cur] : 'Toca las estrellas' }}</span>
                            </div>
                            @error("reviews.$pid.rating")<span class="eq-rv-err">{{ $message }}</span>@enderror
                        </fieldset>

                        <label class="eq-rv-lbl" for="rv{{ $pid }}-title">Título (opcional)</label>
                        <input class="eq-rv-in" type="text" id="rv{{ $pid }}-title" name="reviews[{{ $pid }}][title]" maxlength="120" value="{{ old("reviews.$pid.title", $rv?->title) }}" placeholder="Resume tu experiencia">
                        @error("reviews.$pid.title")<span class="eq-rv-err">{{ $message }}</span>@enderror

                        <label class="eq-rv-lbl" for="rv{{ $pid }}-body">{{ $loop->first ? 'Cuéntanos tu experiencia' : 'Comentario (opcional)' }}</label>
                        <textarea class="eq-rv-in eq-rv-area" id="rv{{ $pid }}-body" name="reviews[{{ $pid }}][body]" maxlength="2000" rows="4" placeholder="¿Qué te pareció?">{{ old("reviews.$pid.body", $rv?->body) }}</textarea>
                        @error("reviews.$pid.body")<span class="eq-rv-err">{{ $message }}</span>@enderror

                        <div class="eq-rv-photos" data-rv-photos data-have="{{ $rv ? $rv->photos->count() : 0 }}">
                            @if ($rv && $rv->photos->isNotEmpty())
                                <div class="eq-rv-thumbs">
                                    @foreach ($rv->photos as $ph)
                                        <label class="eq-rv-thumb" title="Marca para quitar esta foto">
                                            <img src="{{ $ph->url() }}" alt="Tu foto {{ $loop->iteration }}" loading="lazy">
                                            <span><input type="checkbox" name="reviews[{{ $pid }}][remove_photos][]" value="{{ $ph->id }}"> Quitar</span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                            <label class="eq-rv-addphoto">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg>
                                Agregar fotos (hasta {{ $max }})
                                <input type="file" name="reviews[{{ $pid }}][photos][]" accept="image/jpeg,image/png,image/webp" multiple data-rv-file>
                            </label>
                            <div class="eq-rv-thumbs" data-rv-preview></div>
                            <span class="eq-rv-hint">JPG, PNG o WEBP de hasta {{ \App\Support\ProductReviews::MAX_PHOTO_KB / 1024 }} MB. Las fotos también se revisan antes de publicarse.</span>
                            @foreach ($errors->getMessages() as $k => $msgs)
                                @if (str_starts_with($k, "reviews.$pid.photos") || str_starts_with($k, "reviews.$pid.remove"))<span class="eq-rv-err">{{ $msgs[0] }}</span>@break @endif
                            @endforeach
                        </div>
                    @endif
                </section>
            @endforeach

            @if ($editable->isNotEmpty())
                <section class="eq-rv-card">
                    <label class="eq-rv-lbl" for="rv-name">Nombre que se mostrará</label>
                    <input class="eq-rv-in eq-rv-name" type="text" id="rv-name" name="display_name" maxlength="60" required value="{{ old('display_name', $displayName) }}">
                    @error('display_name')<span class="eq-rv-err">{{ $message }}</span>@enderror
                    <label class="eq-rv-consent">
                        <input type="checkbox" name="consent" value="1" @checked(old('consent', true))>
                        <span>Acepto que Equiterm publique mi opinión con mi nombre corto. Nunca se muestran mi correo ni mi teléfono
                            (@if (\Illuminate\Support\Facades\Route::has('privacy-notice'))<a href="{{ route('privacy-notice') }}" target="_blank" rel="noopener">Aviso de privacidad</a>@else Aviso de privacidad @endif).</span>
                    </label>
                    @error('consent')<span class="eq-rv-err">{{ $message }}</span>@enderror
                </section>

                <button type="submit" class="eq-rv-submit">Enviar mi opinión</button>
            @endif
            <p class="eq-rv-foot">{{ $footer }}</p>
        </form>
    </div>
</div>
@endsection
