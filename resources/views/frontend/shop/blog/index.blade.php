@extends('frontend.shop.layouts.master')

@php
    $shopVite = ['resources/css/frontend/shop/collection.css', 'resources/js/frontend/shop/collection.js'];
    $blogPage = $posts->currentPage();
    $metaTitle = ($category ? $category->name . ' — Blog' : 'Blog') . ($blogPage > 1 ? ' — Página ' . $blogPage : '') . ' — Equiterm Industries';
    $metaDescription = $category
        ? ($category->description ? \Illuminate\Support\Str::limit($category->description, 157) : 'Artículos de ' . $category->name . ' en el blog de Equiterm Industries.')
        : 'Guías y consejos de Equiterm Industries para elegir, instalar y mantener tu equipo.';
    $canonicalUrl = $blogPage > 1 ? $posts->url($blogPage) : route('blog.index', $category ? ['categoria' => $category->slug] : []);
    $crumbs = [['Inicio', route('home')], ['Blog', route('blog.index')]];
    if ($category) {
        $crumbs[] = [$category->name, route('blog.index', ['categoria' => $category->slug])];
    }
@endphp

@section('title', $metaTitle)
@section('description', $metaDescription)
@section('canonical', $canonicalUrl)
@section('og_title', $metaTitle)
@section('og_description', $metaDescription)
@section('og_url', $canonicalUrl)

@section('schema')
    @include('frontend.shop.blog._head')
@endsection

@section('content')
<div class="eq-shop-collection blog">
    @include('frontend.shop.blog._crumbs')
    <header class="blog-w blog-head">
        <h1>{{ $category ? $category->name : 'Blog' }}</h1>
        @if (! $category || $category->description)<p>{{ $category ? $category->description : $metaDescription }}</p>@endif
    </header>
    @if ($categories->isNotEmpty())
        <nav class="blog-w blog-cats" aria-label="Categorías del blog">
            <a href="{{ route('blog.index') }}" @if (! $category) aria-current="page" @endif>Todos</a>
            @foreach ($categories as $blogCat)
                <a href="{{ route('blog.index', ['categoria' => $blogCat->slug]) }}" @if ($category?->id === $blogCat->id) aria-current="page" @endif>{{ $blogCat->name }} <small>{{ $blogCat->posts_count }}</small></a>
            @endforeach
        </nav>
    @endif
    <div class="blog-w blog-grid">
        @foreach ($posts as $post)
            @include('frontend.shop.blog._card', ['item' => $post, 'level' => 'h2'])
        @endforeach
    </div>
    <div class="blog-w collection-pagination">{{ $posts->links('frontend.shop.partials.pagination') }}</div>
</div>
@endsection
