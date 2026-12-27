<nav class="collection-breadcrumb" aria-label="Ruta de navegación">
    @foreach ($crumbs as [$crumbName, $crumbUrl])
        @if ($loop->last)
            <span aria-current="page">{{ $crumbName }}</span>
        @else
            <a href="{{ $crumbUrl }}">{{ $crumbName }}</a> &nbsp;›&nbsp;
        @endif
    @endforeach
</nav>
