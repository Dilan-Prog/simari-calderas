@extends('frontend.shop.layouts.master')

@php
    $shopVite = ['resources/css/frontend/shop/collection.css', 'resources/js/frontend/shop/collection.js'];
    $metaTitle = $post->seo_title ?: ($post->title . ' — Equiterm Industries');
    $metaDescription = $post->seo_description
        ?: \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', (string) $post->excerpt)) ?: \App\Support\BlogHtml::text($post->content), 157);
    $canonicalUrl = route('blog.show', $post->slug);
    $cover = $post->coverUrl();
    $coverAbs = $cover ? (preg_match('~^https?://~i', $cover) ? $cover : url($cover)) : null;
    $authorName = trim(($post->author?->first_name ?? '') . ' ' . ($post->author?->last_name ?? ''));
    $minutes = $post->readingMinutes();
    $crumbs = [['Inicio', route('home')], ['Blog', route('blog.index')], [$post->title, $canonicalUrl]];
    $modified = $post->updated_at && $post->updated_at > $post->published_at ? $post->updated_at : $post->published_at;
    $articleSchema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => \Illuminate\Support\Str::limit($post->title, 107),
        'description' => $metaDescription,
        'image' => $coverAbs ? [$coverAbs] : null,
        'datePublished' => $post->published_at->toIso8601String(),
        'dateModified' => $modified->toIso8601String(),
        'author' => $authorName !== '' ? ['@type' => 'Person', 'name' => $authorName] : ['@type' => 'Organization', 'name' => 'Equiterm Industries'],
        'publisher' => ['@type' => 'Organization', 'name' => 'Equiterm Industries', 'logo' => ['@type' => 'ImageObject', 'url' => asset('images/logo/equiterm-logo-blanco-color-3x.png')]],
        'articleSection' => $post->category?->name,
        'keywords' => $post->tags->pluck('name')->implode(', '),
        'inLanguage' => 'es-MX',
        'mainEntityOfPage' => $canonicalUrl,
    ]);
@endphp

@section('title', $metaTitle)
@section('description', $metaDescription)
@section('canonical', $canonicalUrl)
@section('og_title', $metaTitle)
@section('og_description', $metaDescription)
@section('og_url', $canonicalUrl)
@if ($coverAbs)
    @section('og_image', $coverAbs)
    @section('og_image_alt', $post->cover_image_alt ?: $post->title)
@endif

@section('schema')
    @include('frontend.shop.blog._head')
    <script type="application/ld+json">
        {!! json_encode($articleSchema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_PRETTY_PRINT) !!}
    </script>
@endsection

@section('content')
<div class="eq-shop-collection blog">
    @include('frontend.shop.blog._crumbs')
    <article class="blog-post">
        <header>
            <p class="blog-meta">@if ($post->category)<a href="{{ route('blog.index', ['categoria' => $post->category->slug]) }}">{{ $post->category->name }}</a>@endif<time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}</time>@if ($minutes)<span>{{ $minutes }} min de lectura</span>@endif</p>
            <h1>{{ $post->title }}</h1>
            @if ($post->excerpt)<p class="blog-lead">{{ $post->excerpt }}</p>@endif
            @if ($authorName !== '')<p class="blog-by">Por {{ $authorName }}</p>@endif
        </header>
        @if ($cover)<img class="blog-cover" src="{{ $cover }}" alt="{{ $post->cover_image_alt }}" fetchpriority="high">@endif
        {{-- Saneado al guardar (App\Support\BlogHtml). --}}
        <div class="blog-body">{!! $post->content !!}</div>
        @if ($post->tags->isNotEmpty())
            <ul class="blog-tags" aria-label="Etiquetas">@foreach ($post->tags as $blogTag)<li>{{ $blogTag->name }}</li>@endforeach</ul>
        @endif
    </article>

    @if ($related->isNotEmpty())
        <section class="blog-w blog-sec" aria-labelledby="blog-rel">
            <h2 id="blog-rel">Productos relacionados</h2>
            <div class="collection-grid">
                @foreach ($related as $gridProduct)
                    <x-frontend.shop.product-card :product="$gridProduct" />
                @endforeach
            </div>
        </section>
    @endif

    @if ($more->isNotEmpty())
        <section class="blog-w blog-sec" aria-labelledby="blog-more">
            <h2 id="blog-more">Más artículos</h2>
            <div class="blog-grid">
                @foreach ($more as $other)
                    @include('frontend.shop.blog._card', ['item' => $other, 'level' => 'h3'])
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
