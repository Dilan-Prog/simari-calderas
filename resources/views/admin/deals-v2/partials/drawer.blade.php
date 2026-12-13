{{--
    Negocios v2 — panel lateral «Resumen del negocio» (Negocios-vista.dc.html, aside de 480 px).
    deals-list.js lo llena: encabezado, indicadores, avance en el pipeline (clic = mover), pestañas
    Detalle / Cotizaciones / Tareas / Actividad y pie con Abrir ficha · Crear cotización · Agendar tarea ·
    papelera y «Resultado» (Marcar ganado / Marcar perdido).
--}}
<button type="button" class="dv2-scrim" data-drawer-scrim hidden aria-label="Cerrar el resumen del negocio"></button>
<aside class="dv2-drw" data-drawer hidden aria-label="Resumen del negocio">
    <div class="dv2-drw__head">
        <div class="dv2-drw__row">
            <span class="dv2-drw__folio" data-d-folio></span>
            <span class="dv2-chip" data-d-status></span>
            <span class="dv2-flagchip" data-d-flag hidden></span>
            <button type="button" class="dv2-drw__x" data-d-close aria-label="Cerrar resumen">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg>
            </button>
        </div>
        <h2 class="dv2-drw__name" data-d-name></h2>
        <span class="dv2-drw__co" data-d-co></span>
        <div class="dv2-drw__kpis" data-d-kpis></div>
        <div class="dv2-drw__steps" data-d-steps-wrap hidden>
            <div class="dv2-drw__stepsl"><span>Avance en el pipeline · clic en una etapa para moverlo</span></div>
            <ol class="dv2-drw__ol" data-d-steps></ol>
        </div>
    </div>
    <div class="dv2-drw__tabs" role="tablist" aria-label="Secciones del resumen" data-d-tabs>
        <button type="button" class="dv2-dtab" role="tab" data-d-tab="detalle" aria-selected="true">Detalle</button>
        <button type="button" class="dv2-dtab" role="tab" data-d-tab="cot" aria-selected="false">Cotizaciones <span class="dv2-cnt" data-d-cnt="cot" hidden></span></button>
        <button type="button" class="dv2-dtab" role="tab" data-d-tab="tar" aria-selected="false">Tareas <span class="dv2-cnt" data-d-cnt="tar" hidden></span></button>
        <button type="button" class="dv2-dtab" role="tab" data-d-tab="act" aria-selected="false">Actividad</button>
    </div>
    <div class="dv2-drw__panel scroll" role="tabpanel" data-d-panel></div>
    <div class="dv2-drw__foot" role="group" aria-label="Acciones del negocio" data-d-foot>
        <div class="dv2-drw__frow">
            <a class="dv2-sbtn dv2-sbtn--sm dv2-sbtn--pri" data-d-ficha href="#" title="Abrir la ficha completa del negocio">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path></svg>Abrir ficha</a>
            <span class="dv2-drw__fsep" aria-hidden="true"></span>
            <a class="dv2-sbtn dv2-sbtn--sm" data-d-quote href="#">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8"></path></svg>Crear cotización</a>
            <button type="button" class="dv2-sbtn dv2-sbtn--sm" data-d-task>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4M16 2v4M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM3 10h18"></path></svg>Agendar tarea</button>
            <button type="button" class="dv2-sbtn dv2-sbtn--sm dv2-sbtn--trash" data-d-del title="Enviar a la papelera" aria-label="Enviar a la papelera">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path></svg></button>
        </div>
        <div class="dv2-drw__frow">
            <span class="dv2-drw__res">Resultado</span>
            <button type="button" class="dv2-sbtn dv2-sbtn--sm dv2-out dv2-out--ok" data-d-win>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM9 12l2 2 4-4"></path></svg>Marcar ganado</button>
            <button type="button" class="dv2-sbtn dv2-sbtn--sm dv2-out dv2-out--bad" data-d-lose>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>Marcar perdido</button>
        </div>
        <span class="dv2-drw__closed" data-d-closed hidden>El negocio ya está cerrado; el resultado no se puede cambiar desde aquí.</span>
    </div>
</aside>
