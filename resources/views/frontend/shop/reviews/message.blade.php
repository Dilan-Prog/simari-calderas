@extends('frontend.shop.layouts.master')

{{-- Reseñas de productos · página amable del enlace /r/{token}: no existe, venció o ya se usó. --}}
@php $shopVite = ['resources/css/frontend/shop/reviews-page.css']; @endphp

@section('title', $title . ' — Equiterm Industries')
@section('robots', 'noindex,nofollow')

@section('content')
<div class="eq-rv-page">
    <div class="eq-rv-wrap eq-rv-msg">
        <div class="eq-rv-msg__icon" aria-hidden="true">★</div>
        <h1 class="eq-rv-h1">{{ $title }}</h1>
        <p class="eq-rv-sub">{{ $text }}</p>
        @if ($products && $products->isNotEmpty())
            <ul class="eq-rv-msg__list">
                @foreach ($products as $p)
                    <li>{{ $p['name'] }} — @if ($p['review']?->isPublished())<a href="{{ $p['slug'] ? route('product.show', $p['slug']) . '#opiniones' : '#' }}">ver tu opinión publicada</a>@else revisada @endif</li>
                @endforeach
            </ul>
        @endif
        <p><a class="eq-rv-link" href="{{ route('catalog.index') }}">Seguir viendo productos</a></p>
    </div>
</div>
@endsection
