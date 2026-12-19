{{--
    Panel «Exportar movimientos» — Inventario v2. Mismo markup y estilos (deals-io.css) que el panel de Negocios v2.
    Lo abre inventory-v2-list.js (Ctrl+Shift+E): alcance Todos / Filtrados / Seleccionados, formato Excel o CSV y los
    grupos Movimiento · Producto · Referencia. Ctrl+Enter exporta, Esc cierra.
--}}
<div class="dv2-ex" data-inv-export hidden
     data-columns-url="{{ route('admin.inventory-v2.export.columns') }}"
     data-export-url="{{ route('admin.inventory-v2.export') }}">
    <section class="dv2-ex__panel" role="dialog" aria-modal="true" aria-labelledby="inv-ex-t">
        <div class="dv2-ex__head">
            <div class="dv2-ex__headrow">
                <div class="dv2-ex__titles">
                    <span class="dv2-ex__eyebrow">EXPORTAR COMO</span>
                    <h2 id="inv-ex-t" class="dv2-ex__title">Exportar movimientos de inventario</h2>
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
