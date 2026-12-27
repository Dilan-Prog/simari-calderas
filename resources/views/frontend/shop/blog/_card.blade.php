{{-- Tarjeta de un artículo. Variables: item (BlogPost), level (h2|h3). --}}
@php $itemSummary = $item->excerpt ?: \Illuminate\Support\Str::limit(\App\Support\BlogHtml::text($item->content), 160); @endphp
<article class="blog-card">
    @if ($item->coverUrl())
        <a class="blog-card__img" href="{{ route('blog.show', $item->slug) }}" tabindex="-1" aria-hidden="true"><img src="{{ $item->coverUrl() }}" alt="" loading="lazy"></a>
    @endif
    <div class="blog-card__body">
        <p class="blog-meta">@if ($item->category)<span>{{ $item->category->name }}</span>@endif<time datetime="{{ $item->published_at->toDateString() }}">{{ $item->published_at->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}</time></p>
        <{{ $level }} class="blog-card__t"><a href="{{ route('blog.show', $item->slug) }}">{{ $item->title }}</a></{{ $level }}>
        @if ($itemSummary)<p class="blog-card__x">{{ $itemSummary }}</p>@endif
    </div>
</article>
