@props([
    'title' => '',
    'back' => null,
    'up' => null,
    'exit' => null,
    'findScope' => 'en esta pantalla',
    'search' => false,
])
{{--
    Barra estándar (estilo SAP ECC), copiada del diseño aprobado
    (ProductosVistaGeneral.dc.html / Modulo.dc.html, bloque data-stb-bar).
    Quedan fuera por decisión: campo de comando y su «« »», Nueva ventana,
    Cambiar ventana y Temas. La lógica está en public/js/admin/sap/sap-stb.js.
--}}
<div class="sap-stb" data-stb-bar role="toolbar" aria-label="Barra estándar"
     data-stb-title="{{ $title }}"
     @if ($back) data-stb-back-href="{{ $back }}" @endif
     @if ($up) data-stb-up-href="{{ $up }}" @endif
     @if ($exit) data-stb-exit-href="{{ $exit }}" @endif>
    <button type="button" class="stb-i stb-ok" data-stb="ok" aria-label="Continuar (Enter)">
        <x-sap.icon name="stb-ok" class="stb-svg18" stroke-width="2.4" />
        <span class="stb-tip" role="tooltip">Continuar (Enter)</span>
    </button>
    <span class="stb-sep" aria-hidden="true"></span>
    <button type="button" class="stb-i stb-save" data-stb="save" disabled aria-label="Guardar (Ctrl+S)" aria-keyshortcuts="Control+S">
        <x-sap.icon name="save" />
        <span class="stb-tip" role="tooltip" data-stb-tip="save">Guardar: esta pantalla no tiene nada que guardar</span>
    </button>
    <span class="stb-sep" aria-hidden="true"></span>
    <a class="stb-i stb-r stb-r--back" data-stb="back" href="{{ $back ?: '#' }}" aria-disabled="{{ $back ? 'false' : 'true' }}" aria-label="Atrás (F3)" aria-keyshortcuts="F3">
        <x-sap.icon name="back" class="stb-svg13" stroke-width="3" />
        <span class="stb-tip" role="tooltip">Atrás (F3): regresa a la pantalla anterior</span>
    </a>
    <a class="stb-i stb-r stb-r--up" data-stb="up" href="{{ $up ?: '#' }}" aria-disabled="{{ $up ? 'false' : 'true' }}" aria-label="Finalizar (Shift+F3)" aria-keyshortcuts="Shift+F3">
        <x-sap.icon name="arrow-up" class="stb-svg13" stroke-width="3" />
        <span class="stb-tip" role="tooltip">Finalizar (Shift+F3): regresa a la vista general del módulo</span>
    </a>
    <a class="stb-i stb-r stb-r--exit" data-stb="exit" href="{{ $exit ?: '#' }}" aria-disabled="{{ $exit ? 'false' : 'true' }}" aria-label="Cancelar (F12)" aria-keyshortcuts="F12">
        <x-sap.icon name="close" class="stb-svg13" stroke-width="3" />
        <span class="stb-tip" role="tooltip">Cancelar (F12): sale al menú principal (Inicio)</span>
    </a>
    <span class="stb-sep" aria-hidden="true"></span>
    <button type="button" class="stb-i stb-g" data-stb="print" aria-label="Imprimir (Ctrl+P)" aria-keyshortcuts="Control+P">
        <x-sap.icon name="print" />
        <span class="stb-tip" role="tooltip">Imprimir (Ctrl+P)</span>
    </button>
    <button type="button" class="stb-i stb-g" data-stb="find" aria-label="Buscar (Ctrl+F)" aria-keyshortcuts="Control+F" aria-expanded="false">
        <x-sap.icon name="binoculars" />
        <span class="stb-tip" role="tooltip">Buscar en el documento (Ctrl+F)</span>
    </button>
    <button type="button" class="stb-i stb-g" data-stb="next" aria-label="Buscar siguiente (Ctrl+G)" aria-keyshortcuts="Control+G">
        <x-sap.icon name="binoculars" />
        <span class="stb-plus" aria-hidden="true">+</span>
        <span class="stb-tip" role="tooltip">Buscar siguiente (Ctrl+G) · Ctrl+Shift+G: anterior</span>
    </button>
    <button type="button" hidden data-stb="prev" aria-label="Buscar anterior (Ctrl+Shift+G)"></button>
    <span class="stb-sep" aria-hidden="true"></span>
    <button type="button" class="stb-i stb-g" data-stb="pfirst" disabled aria-label="Primera (Ctrl+RePág)" aria-keyshortcuts="Control+PageUp">
        <x-sap.icon name="first" />
        <span class="stb-tip" role="tooltip" data-stb-tip="pfirst">Primera página (Ctrl+RePág)</span>
    </button>
    <button type="button" class="stb-i stb-g" data-stb="pprev" disabled aria-label="Anterior (RePág)" aria-keyshortcuts="PageUp">
        <x-sap.icon name="chevron-left" />
        <span class="stb-tip" role="tooltip" data-stb-tip="pprev">Página anterior (RePág)</span>
    </button>
    <button type="button" class="stb-i stb-g" data-stb="pnext" disabled aria-label="Siguiente (AvPág)" aria-keyshortcuts="PageDown">
        <x-sap.icon name="chevron-right" />
        <span class="stb-tip" role="tooltip" data-stb-tip="pnext">Página siguiente (AvPág)</span>
    </button>
    <button type="button" class="stb-i stb-g" data-stb="plast" disabled aria-label="Última (Ctrl+AvPág)" aria-keyshortcuts="Control+PageDown">
        <x-sap.icon name="last" />
        <span class="stb-tip" role="tooltip" data-stb-tip="plast">Última página (Ctrl+AvPág)</span>
    </button>
    <span class="stb-plabel" data-stb-plabel hidden></span>
    <div class="stb-rel">
        <button type="button" class="stb-i stb-g" data-stb="pidx" disabled aria-label="Índice de posiciones" aria-haspopup="listbox" aria-expanded="false">
            <x-sap.icon name="list-ordered" />
            <span class="stb-tip" role="tooltip">Índice de posiciones: salta directo a una</span>
        </button>
        <div class="stb-pop stb-pop--pidx" role="listbox" aria-label="Índice de posiciones" data-stb-pidx hidden>
            <div class="stb-pop__head" data-stb-pidx-head>ÍNDICE DE POSICIONES</div>
            <div data-stb-pidx-list></div>
        </div>
    </div>
    <div class="stb-right">
        @if ($search)
            {{-- Sin el header único no hay buscador arriba: aquí queda uno discreto. --}}
            <button type="button" class="stb-search" data-sap-search title="Buscar módulo o documento (Ctrl+K)">
                <x-sap.icon name="search" /><span>Buscar módulo…</span><kbd>Ctrl K</kbd>
            </button>
        @endif
        <span class="stb-msg" role="status" data-stb-msg hidden><span class="stb-msg__dot" aria-hidden="true"></span><span data-stb-msg-text></span></span>
    </div>

    {{-- Buscar en el documento --}}
    <div class="stb-find" role="search" aria-label="Buscar en el documento" data-stb-find hidden>
        <div class="stb-find__head"><b>Buscar en el documento</b><span>{{ $findScope }}</span></div>
        <div class="stb-find__row">
            <input data-stb-q placeholder="Texto a buscar" aria-label="Texto a buscar" spellcheck="false" autocomplete="off">
            <span class="stb-find__count" aria-live="polite" data-stb-count></span>
            <button type="button" class="stb-i stb-g" data-stb-fprev disabled aria-label="Anterior (Ctrl+Shift+G)">
                <x-sap.icon name="chevron-up" class="stb-svg15" />
                <span class="stb-tip" role="tooltip">Anterior (Ctrl+Shift+G)</span>
            </button>
            <button type="button" class="stb-i stb-g" data-stb-fnext disabled aria-label="Siguiente (Ctrl+G o Enter)">
                <x-sap.icon name="chevron-down" class="stb-svg15" />
                <span class="stb-tip" role="tooltip">Siguiente (Ctrl+G o Enter)</span>
            </button>
            <button type="button" class="stb-i stb-g" data-stb-fclose aria-label="Cerrar (Esc)">
                <x-sap.icon name="close" class="stb-svg15" />
                <span class="stb-tip" role="tooltip">Cerrar (Esc)</span>
            </button>
        </div>
    </div>
</div>
