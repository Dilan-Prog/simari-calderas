{{--
    Cotizaciones v2 · Partidas (rejilla ALV + detalle de posición + totales).
    Lo monta quotes-items.js: window.QuotesItems.mount(este <section>, opts) desde quotes-doc.js.
    Recibe $doc (QuoteV2Presenter::document). No pinta nada fuera de <section data-qv2-items>.
--}}
@php
    $qiProductUrl = \Illuminate\Support\Facades\Route::has('admin.products-v2.show')
        ? route('admin.products-v2.show', ['id' => '__ID__'])
        : '';
    $qiQuote = $doc['quote'] ?? [];
    $qiEditable = (bool) ($qiQuote['editable'] ?? true) && ($doc['mode'] ?? '') !== 'ver';
@endphp
<link rel="stylesheet" href="{{ asset('css/admin/sap/quotes-items.css') . '?v=' . filemtime(public_path('css/admin/sap/quotes-items.css')) }}">
<section class="qi" data-qv2-items aria-label="Partidas"
         data-product-url="{{ $qiProductUrl }}"
         data-editable="{{ $qiEditable ? '1' : '0' }}">

    {{-- Zona 2 · Rejilla de partidas --}}
    <div class="qi-zone" data-qi-zone="grid">
        <div class="qi-zhead">
            <b class="qi-ztitle">Partidas</b>
            <span class="qi-zinfo" data-qi-info>{{ count($qiQuote['items'] ?? []) }} posiciones · {{ $qiQuote['currency'] ?? 'MXN' }}</span>
            <span class="qi-chips" data-qi-chips></span>
            <span class="qi-zhelp" data-qi-help>Material: lupa, F4 o doble clic busca el producto · Fecha: F4 calendario, Ctrl+V pega de Excel · F2 edita · Esc cancela</span>
        </div>
        <div class="qi-grid" data-qi-grid role="grid" tabindex="0"
             aria-label="Rejilla de partidas. Flechas para moverte, F2 para editar; en Material, F4 o doble clic abre la búsqueda de productos; en Fecha de entrega, F4 abre el calendario y Ctrl+C / Ctrl+V copian y pegan fechas.">
            <noscript><div class="qi-empty">Las partidas necesitan JavaScript.</div></noscript>
        </div>
        <div class="qi-gbar" role="toolbar" aria-label="Acciones de la rejilla" data-qi-bar></div>
    </div>

    {{-- Zona 3 · Detalle de posición --}}
    <div class="qi-zone qi-detail" data-qi-zone="detail" aria-label="Detalle de posición" data-qi-detail></div>
</section>
<script src="{{ asset('js/admin/sap/quotes-items.js') . '?v=' . filemtime(public_path('js/admin/sap/quotes-items.js')) }}"></script>
