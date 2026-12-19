{{--
    Panel lateral «Exportar productos» (vista SAP). Lo incluye el listado con
    @includeIf; se abre con la acción `export` (Ctrl+Shift+E). Las columnas
    permitidas (Costo solo con «Ver costos») las da el servidor.
    Marcado y textos: ProductosExportar.dc.html (panel de 1040 px a la derecha,
    entre la barra de acciones y la barra de estado).
--}}
@php
    $sapExpUser = auth()->user();
    $sapExportConfig = [
        // En Ventas › Listado de Productos las rutas piden el permiso sales-products (no el de catálogo).
        'routes' => !empty($salesContext) ? [
            'columns' => route('admin.sales-products.export.columns'),
            'export' => route('admin.sales-products.export'),
            'templates' => route('admin.sales-products.export.templates'),
            'templateItem' => route('admin.sales-products.export.templates.update', ['id' => '__ID__']),
            'history' => null,
        ] : [
            'columns' => route('admin.products-v2.export.columns'),
            'export' => route('admin.products-v2.export'),
            'templates' => \Illuminate\Support\Facades\Route::has('admin.products-v2.export.templates') ? route('admin.products-v2.export.templates') : null,
            'templateItem' => \Illuminate\Support\Facades\Route::has('admin.products-v2.export.templates.update') ? route('admin.products-v2.export.templates.update', ['id' => '__ID__']) : null,
            'history' => \Illuminate\Support\Facades\Route::has('admin.products-v2.export.history') ? route('admin.products-v2.export.history') : null,
        ],
        // Columna del listado → columna de exportación («Usar columnas visibles de la tabla»).
        'gridMap' => [
            'sku' => 'sku', 'name' => 'nombre', 'material_type_id' => 'tipo_material', 'category_id' => 'categoria_principal',
            'brand_id' => 'marca', 'stock_unit' => 'unidad_stock', 'stock' => 'stock', 'price' => 'precio',
            'currency' => 'moneda', 'cost' => 'costo', 'is_active' => 'activo', 'availability' => 'disponibilidad',
        ],
        // El historial solo trae las exportaciones propias: «Quién» es el usuario actual.
        'userName' => $sapExpUser ? trim(($sapExpUser->first_name ?? $sapExpUser->name ?? '') . ' ' . mb_substr((string) ($sapExpUser->last_name ?? ''), 0, 1) . (($sapExpUser->last_name ?? '') !== '' ? '.' : '')) : '',
    ];
    $xsvg = fn (string $d, int $size = 16, $sw = 2, string $extra = '') => '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $sw . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . $extra . '><path d="' . $d . '"></path></svg>';
    $XI = [
        'x' => 'M18 6 6 18M6 6l12 12',
        'settings' => 'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6',
        'history' => 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5M12 7v5l4 2',
        'bookmark' => 'M19 21l-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z',
        'sheet' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h8M8 17h8M10 9H8',
        'csv' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2',
        'print' => 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        'eye' => 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
        'download' => 'M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5',
    ];
@endphp
@once
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-io.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-io.css')) }}">
@endpush
@endonce
<div class="io-exp" id="sapExportPanel" hidden>
    <script type="application/json" id="sapExportConfig">@json($sapExportConfig)</script>
    <section role="dialog" aria-modal="true" aria-labelledby="sapExpTitle" class="io-exp__panel">
        <div class="io-exp__head">
            <div class="io-exp__headrow">
                <div class="io-exp__titles">
                    <span class="io-kicker">EXPORTAR COMO</span>
                    <h2 id="sapExpTitle">Exportar productos</h2>
                    <span data-exp-headsub>Ecommerce › Productos</span>
                </div>
                <button type="button" class="io-xmini" data-exp-close aria-label="Cerrar exportación">{!! $xsvg($XI['x'], 18) !!}</button>
            </div>
            <div role="tablist" aria-label="Exportación" class="io-tabs">
                <button type="button" role="tab" class="io-tab" aria-selected="true" data-exp-tab="config">{!! $xsvg($XI['settings'], 15) !!} Configurar exportación</button>
                @if ($sapExportConfig['routes']['history'])
                    <button type="button" role="tab" class="io-tab" aria-selected="false" data-exp-tab="hist">{!! $xsvg($XI['history'], 15) !!} Historial de exportaciones <span class="io-tab__n" data-exp-histcount hidden></span></button>
                @endif
            </div>
        </div>

        {{-- Configurar exportación --}}
        <div class="io-exp__cfg" data-exp-pane="config">
            <div class="io-exp__left">
                @if ($sapExportConfig['routes']['templates'])
                <section aria-labelledby="sapExpTpl" data-exp-tplsec>
                    <h3 id="sapExpTpl" class="io-kicker">PLANTILLA DE EXPORTACIÓN</h3>
                    <div class="io-tplchips" data-exp-tpls></div>
                    <div class="io-tplchanged" data-exp-tpl-changed hidden>
                        <span></span>
                        <span>Con cambios respecto a «<span data-exp-tpl-selname></span>»</span>
                        <button type="button" class="io-xlink" data-exp-tpl-update>Actualizar plantilla</button>
                    </div>
                    <button type="button" class="io-xlink" data-exp-tpl-delete hidden style="align-self:flex-start;color:#b91c1c">Eliminar plantilla «<span data-exp-tpl-delname></span>»</button>
                    <div class="io-tplform" data-exp-tpl-form hidden>
                        <label for="sapExpTplName" class="io-lbl">Nombre de la plantilla</label>
                        <div class="io-tplform__row">
                            <input id="sapExpTplName" class="io-fld" data-exp-tpl-name maxlength="80" placeholder="Ej. Catálogo para distribuidores">
                            <button type="button" class="io-btn" data-exp-tpl-save disabled>Guardar</button>
                        </div>
                        <label class="io-tplform__share"><input type="checkbox" data-exp-tpl-shared> Compartirla con todos los usuarios de Productos</label>
                        <span class="io-tplform__help">Guarda alcance, formato, columnas y opciones. <button type="button" class="io-xlink" data-exp-tpl-cancel style="font-size:11.5px">Cancelar</button></span>
                    </div>
                    <button type="button" class="io-xlink io-xlink--12-5" data-exp-tpl-new>{!! $xsvg($XI['bookmark'], 14) !!} Guardar esta configuración como plantilla</button>
                </section>
                @endif

                <fieldset>
                    <legend class="io-kicker">QUÉ EXPORTAR</legend>
                    <label class="io-xopt" data-exp-scope="all">
                        <input type="radio" name="sapExpScope" value="all">
                        <span class="io-xopt__body">
                            <span class="io-xopt__top"><span class="io-xopt__n">Todos</span><span class="io-xopt__c" data-exp-count-all>0</span></span>
                            <span class="io-xopt__sub">Todo el catálogo, sin tomar en cuenta los filtros.</span>
                        </span>
                    </label>
                    <label class="io-xopt" data-exp-scope="filtered">
                        <input type="radio" name="sapExpScope" value="filtered">
                        <span class="io-xopt__body">
                            <span class="io-xopt__top"><span class="io-xopt__n">Solo los filtrados</span><span class="io-xopt__c" data-exp-count-filtered>0</span></span>
                            <span class="io-xopt__sub" data-exp-filtered-sub>Lo que muestra ahora el listado, con estos filtros:</span>
                            <span class="io-fchips" data-exp-chips></span>
                        </span>
                    </label>
                    <label class="io-xopt" data-exp-scope="selected">
                        <input type="radio" name="sapExpScope" value="selected">
                        <span class="io-xopt__body">
                            <span class="io-xopt__top"><span class="io-xopt__n">Solo seleccionados</span><span class="io-xopt__c" data-exp-count-selected>0</span></span>
                            <span class="io-xopt__sub" data-exp-selected-sub>Marca filas en el listado para exportarlas.</span>
                        </span>
                    </label>
                </fieldset>

                <fieldset>
                    <legend class="io-kicker">FORMATO</legend>
                    <div class="io-fmts" data-exp-format>
                        <label class="io-fmt" data-v="xlsx"><input type="radio" name="sapExpFmt" value="xlsx" aria-label="Excel .xlsx">{!! $xsvg($XI['sheet'], 20) !!}<b>Excel</b><span>.xlsx</span></label>
                        <label class="io-fmt" data-v="csv"><input type="radio" name="sapExpFmt" value="csv" aria-label="CSV .csv · UTF-8">{!! $xsvg($XI['csv'], 20) !!}<b>CSV</b><span>.csv · UTF-8</span></label>
                        <label class="io-fmt" data-v="pdf"><input type="radio" name="sapExpFmt" value="pdf" aria-label="PDF Tabla imprimible">{!! $xsvg($XI['print'], 20) !!}<b>PDF</b><span>Tabla imprimible</span></label>
                    </div>
                    <label class="io-resub" data-exp-resub-card>
                        <input type="checkbox" data-exp-resubible>
                        <span class="io-resub__txt">
                            <b>Archivo re-subible para actualizar</b>
                            <span data-exp-resub-help>Plantilla compatible con Importar › Actualizar productos: hoja «Productos», listas de categorías y encabezados en español.</span>
                        </span>
                    </label>
                </fieldset>

                <fieldset class="io-gap12">
                    <legend class="io-kicker">OPCIONES</legend>
                    <div class="io-optfld">
                        <label for="sapExpFname">Nombre del archivo</label>
                        <div class="io-fname"><input id="sapExpFname" data-exp-filename maxlength="120"><span data-exp-ext>.xlsx</span></div>
                    </div>
                    <label class="io-optchk">
                        <input type="checkbox" data-exp-headings checked>
                        <span class="io-optchk__txt"><b>Incluir encabezados</b><span>Primera fila con el nombre de cada columna.</span></span>
                    </label>
                    <label class="io-optchk">
                        <input type="checkbox" data-exp-split>
                        <span class="io-optchk__txt"><b>Separar categorías adicionales</b><span data-exp-split-help>Todas en una celda, separadas con « | » (formato que lee Importar).</span></span>
                    </label>
                    <div class="io-optfld">
                        <label for="sapExpLang">Idioma de los encabezados</label>
                        <select id="sapExpLang" class="io-fld" data-exp-lang>
                            <option value="es">Español (Nombre, Precio, Stock…)</option>
                            <option value="en">Inglés (Name, Price, Stock…)</option>
                        </select>
                    </div>
                </fieldset>
            </div>

            <div class="io-exp__right">
                <div class="io-colshead">
                    <h3 class="io-kicker">COLUMNAS</h3>
                    <span class="io-xopt__c" data-exp-colcount>0</span>
                    <div class="io-colshead__r">
                        <button type="button" class="io-btn" data-exp-visible>{!! $xsvg($XI['eye'], 14) !!} Usar columnas visibles de la tabla</button>
                        <button type="button" class="io-btn" data-exp-all>Todas</button>
                        <button type="button" class="io-btn" data-exp-none>Ninguna</button>
                    </div>
                </div>
                <div data-exp-warn style="display:flex;flex-direction:column;gap:10px"></div>
                <div class="io-colgrid">
                    <div class="io-colbox">
                        <div class="io-colbox__search">
                            <label>{!! $xsvg($XI['search'], 15) !!}<input aria-label="Buscar columna" data-exp-search placeholder="Buscar columna…"></label>
                        </div>
                        <div class="io-colbox__list" data-exp-groups></div>
                    </div>
                    <div class="io-colbox">
                        <div class="io-ordhead"><b>Orden en el archivo</b><span>Arrastra o usa las flechas</span></div>
                        <ol aria-label="Columnas del archivo en orden" class="io-ord" data-exp-order></ol>
                    </div>
                </div>
            </div>
        </div>

        {{-- Historial de exportaciones --}}
        <div class="io-exp__hist" data-exp-pane="hist" hidden>
            <div class="io-histinfo">{!! $xsvg($XI['clock'], 15) !!} Los archivos se guardan 7 días. Después hay que exportar de nuevo (la configuración se conserva).</div>
            <div class="io-histbox">
                <table class="io-table io-hist">
                    <thead><tr>
                        <th scope="col" class="io-th">ARCHIVO</th>
                        <th scope="col" class="io-th">FECHA</th>
                        <th scope="col" class="io-th">QUIÉN</th>
                        <th scope="col" class="io-th" style="text-align:right">FILAS</th>
                        <th scope="col" class="io-th">DISPONIBLE HASTA</th>
                        <th scope="col" class="io-th"><span class="io-sr">Acción</span></th>
                    </tr></thead>
                    <tbody data-exp-hist></tbody>
                </table>
            </div>
            <span class="io-histfoot">Ves tus exportaciones de Productos. Los archivos «Confidencial» solo los descargan roles con permiso «Ver costos».</span>
        </div>

        <div class="io-exp__foot">
            <div data-exp-running hidden style="display:contents">
                <div role="progressbar" aria-label="Progreso de la exportación" class="io-exp__run">
                    <div><span data-exp-runtext>Generando…</span><span>en proceso</span></div>
                    <div class="io-exp__bar"><i></i></div>
                </div>
                <button type="button" class="io-btn" data-exp-cancelrun>Cancelar exportación</button>
            </div>
            <div data-exp-foot-config style="display:contents">
                <span class="io-exp__sum" data-exp-summary></span>
                <button type="button" class="io-btn" data-exp-close>Cancelar</button>
                <button type="button" class="io-pbtn" data-exp-run>{!! $xsvg($XI['download']) !!} Exportar</button>
            </div>
            <div data-exp-foot-hist hidden style="display:contents">
                <span class="io-exp__sum" data-exp-histsum></span>
                <button type="button" class="io-btn" data-exp-tab="config">Nueva exportación</button>
                <button type="button" class="io-btn" data-exp-close>Cerrar</button>
            </div>
        </div>
    </section>
</div>
