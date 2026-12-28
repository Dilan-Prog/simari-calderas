{{-- Tarjeta «Audiencias» de la ficha del cliente (p = clf) y del lead (p = lvf). Se llena y se guarda sola: js/admin/sap/audiences-contact.js.
     Props: type (cliente|lead), id, p. --}}
@if ($id && \App\Support\SapAudiencesUi::enabled())
    <section class="{{ $p }}-sec" data-aud-card data-url="{{ route('admin.audiences-v2.contact.index', [$type, $id]) }}">
        <div class="{{ $p }}-sec__head"><span class="{{ $p }}-sec__t">Audiencias</span>
            <button type="button" class="aud-card__add" data-aud-add hidden>+ Agregar a audiencia…</button></div>
        <div class="aud-card__body" data-aud-list aria-live="polite"><span class="aud-card__none">Cargando…</span></div>
        <p class="{{ $p }}-sec__note aud-card__note">Se guarda al momento. Las de «regla» se llenan solas y no se pueden quitar aquí.</p>
    </section>
    @once
        @push('styles')
            <link rel="stylesheet" href="{{ asset('css/admin/sap/audiences-contact.css') }}?v={{ @filemtime(public_path('css/admin/sap/audiences-contact.css')) }}">
        @endpush
        @push('scripts')
            <script defer src="{{ asset('js/admin/sap/audiences-contact.js') }}?v={{ @filemtime(public_path('js/admin/sap/audiences-contact.js')) }}"></script>
        @endpush
    @endonce
@endif
