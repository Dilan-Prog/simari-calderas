{{--
    Panel «Exportar negocios» — vista SAP de Negocios (v2). Markup del diseño (VentasCRM-deals.dc.html,
    pantalla «exportar», panel lateral de 820 px). Lo abre public/js/admin/sap/deals-export.js:
      DealsV2.openExport({scope: 'todos'|'filtrados'|'seleccionados', ids: [...], filters: {...}})
    Cambios aprobados: formato CSV (el del diseño) + Excel; columnas extra apagadas por omisión;
    sin pestaña «Historial» (diferida). Ctrl+Enter exporta, Esc cierra.
    El partial carga su propio CSS/JS una sola vez (@pushOnce).
--}}
<div class="dv2-ex" data-dv2-export hidden
     data-columns-url="{{ route('admin.deals-v2.export.columns') }}"
     data-export-url="{{ route('admin.deals-v2.export') }}">
    <section class="dv2-ex__panel" role="dialog" aria-modal="true" aria-labelledby="dv2-ex-t">
        <div class="dv2-ex__head">
            <div class="dv2-ex__headrow">
                <div class="dv2-ex__titles">
                    <span class="dv2-ex__eyebrow">EXPORTAR COMO</span>
                    <h2 id="dv2-ex-t" class="dv2-ex__title">Exportar negocios</h2>
                    <span class="dv2-ex__sub" data-ex-headsub>—</span>
                </div>
                <button type="button" class="dv2-ex__x" data-ex-close aria-label="Cerrar exportación"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg></button>
            </div>
            <div class="dv2-ex__tabs" role="tablist" aria-label="Exportación">
                <button type="button" class="dv2-ex__tab" role="tab" aria-selected="true">Configurar</button>
            </div>
        </div>
        <div class="dv2-ex__body">
            <div class="dv2-ex__grid">
                <div class="dv2-ex__col">
                    <fieldset class="dv2-ex__fs" role="radiogroup" aria-label="Qué exportar">
                        <legend class="dv2-ex__legend">QUÉ EXPORTAR</legend>
                        <div data-ex-scopes style="display: flex; flex-direction: column; gap: 8px;"></div>
                    </fieldset>
                    <fieldset class="dv2-ex__fs">
                        <legend class="dv2-ex__legend">FORMATO</legend>
                        <div class="dv2-ex__fmts" role="radiogroup" aria-label="Formato" data-ex-formats></div>
                    </fieldset>
                    <label class="dv2-ex__name">
                        <span class="dv2-ex__lbl">NOMBRE DEL ARCHIVO</span>
                        <span class="dv2-ex__namebox"><input type="text" data-ex-name aria-label="Nombre del archivo" autocomplete="off" spellcheck="false"><span class="dv2-ex__ext" data-ex-ext>.csv</span></span>
                    </label>
                </div>
                <div class="dv2-ex__col dv2-ex__col--cols">
                    <div class="dv2-ex__colshead"><span class="dv2-ex__lbl">COLUMNAS</span><span class="dv2-ex__colcount" data-ex-colcount></span><span class="dv2-ex__allnone"><button type="button" class="dv2-ex__sbtn" data-ex-all>Todas</button><button type="button" class="dv2-ex__sbtn" data-ex-none>Ninguna</button></span></div>
                    <span class="dv2-ex__find"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"></path></svg><input type="search" data-ex-q aria-label="Buscar columna" placeholder="Buscar columna…" autocomplete="off"></span>
                    <div class="dv2-ex__groups" data-ex-groups></div>
                </div>
            </div>
        </div>
        <div class="dv2-ex__foot" data-ex-running hidden>
            <span class="dv2-ex__run"><span class="dv2-ex__runtop"><b data-ex-runtext>Generando…</b><span data-ex-pct>60 %</span></span><span class="dv2-ex__bar" role="progressbar" aria-label="Progreso de la exportación"><span data-ex-bar></span></span></span>
            <button type="button" class="dv2-ex__btn" data-ex-cancelrun>Cancelar exportación</button>
        </div>
        <div class="dv2-ex__foot" data-ex-idle>
            <span class="dv2-ex__sum"><b data-ex-summain>—</b><span data-ex-sumsub></span><span class="dv2-ex__err" data-ex-err hidden></span></span>
            <button type="button" class="dv2-ex__btn" data-ex-close>Cancelar</button>
            <button type="button" class="dv2-ex__go" data-ex-go title="Generar el archivo (Ctrl+Enter)"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5"></path></svg>Exportar</button>
        </div>
    </section>
</div>

@pushOnce('styles', 'dv2-io-css')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/deals-io.css') }}?v={{ @filemtime(public_path('css/admin/sap/deals-io.css')) }}">
@endPushOnce
@pushOnce('scripts', 'dv2-export-js')
    <script src="{{ asset('js/admin/sap/deals-export.js') }}?v={{ @filemtime(public_path('js/admin/sap/deals-export.js')) }}"></script>
@endPushOnce
