{{-- Estilos del blog y migas en JSON-LD. Variable: crumbs [[nombre, url]]. --}}
    <link rel="stylesheet" href="{{ asset('css/frontend/blog.css') }}?v={{ @filemtime(public_path('css/frontend/blog.css')) }}">
    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]], $crumbs, array_keys($crumbs)),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_PRETTY_PRINT) !!}
    </script>
