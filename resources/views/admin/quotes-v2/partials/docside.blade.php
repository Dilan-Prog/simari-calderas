{{-- Pestaña Documentos: columna derecha (40 %) junto a partidas y posición (60 %). Descargas arriba, PDF abajo. --}}
<aside class="qd-docside" id="qdDocSide" aria-label="Documentos de la cotización" @if ($activeTab !== 'documentos') hidden @endif>
    <section class="qd-card">
        <div class="qd-card__h"><span>Descargas</span></div>
        <div class="qd-card__b">
            @if (! empty($u['pdf']))
                <a class="qd-link" href="{{ $u['pdf'] }}?descargar=1">Descargar PDF de {{ $folio }}</a>
            @endif
            <span class="qd-note">El PDF lleva partidas, condiciones (garantía, forma de pago, entrega), notas para el cliente y términos.</span>
        </div>
    </section>
    <section class="qd-card qd-docside__pdf">
        <div class="qd-card__h"><span>PDF de la cotización</span>
            <button type="button" class="qd-btn qd-btn--sm" data-qd-act="pdf">Ampliar</button></div>
        <div class="qd-card__b">
            @if (! empty($u['pdfPreview']))
                <iframe class="qd-pdfthumb" id="qdPdfThumb" title="PDF de la cotización" data-src="{{ $u['pdfPreview'] }}"></iframe>
            @else
                <span class="qd-muted">La vista previa del PDF guardado aparece al guardar; «Vista previa PDF» muestra el borrador actual.</span>
            @endif
        </div>
    </section>
</aside>
