{{--
    Panel lateral «Exportar productos» (vista SAP). Lo incluye el listado con
    @includeIf; se abre con la acción `export` (Ctrl+Shift+E). Las columnas
    permitidas (Costo solo con «Ver costos») las da el servidor.
--}}
@php
    $sapExportConfig = [
        'routes' => [
            'columns' => route('admin.products-v2.export.columns'),
            'export' => route('admin.products-v2.export'),
            'templates' => \Illuminate\Support\Facades\Route::has('admin.products-v2.export.templates') ? route('admin.products-v2.export.templates') : null,
            'templateItem' => \Illuminate\Support\Facades\Route::has('admin.products-v2.export.templates.update') ? route('admin.products-v2.export.templates.update', ['id' => '__ID__']) : null,
            'history' => \Illuminate\Support\Facades\Route::has('admin.products-v2.export.history') ? route('admin.products-v2.export.history') : null,
        ],
        // Columna del listado → columna de exportación («Usar columnas visibles»).
        'gridMap' => [
            'sku' => 'sku', 'name' => 'nombre', 'material_type_id' => 'tipo_material', 'category_id' => 'categoria_principal',
            'brand_id' => 'marca', 'stock_unit' => 'unidad_stock', 'stock' => 'stock', 'price' => 'precio',
            'currency' => 'moneda', 'cost' => 'costo', 'is_active' => 'activo', 'availability' => 'disponibilidad',
        ],
    ];
@endphp
@once
@push('styles')
<style>
    .sap-exp { position:fixed; top:0; right:0; bottom:0; width:440px; max-width:100vw; background:#fff; border-left:1px solid #e5e7eb; box-shadow:-8px 0 24px rgba(0,0,0,.08); z-index:var(--sap-z-dialog, 2000); display:flex; flex-direction:column; font-size:13px; }
    .sap-exp[hidden] { display:none; }
    .sap-exp__head { display:flex; align-items:center; padding:12px 16px; border-bottom:1px solid #e5e7eb; }
    .sap-exp__head h2 { font-size:15px; font-weight:600; margin:0; flex:1; }
    .sap-exp__x { border:0; background:none; font-size:20px; line-height:1; cursor:pointer; }
    .sap-exp__body { flex:1; overflow:auto; padding:12px 16px; }
    .sap-exp__sec { margin-bottom:16px; }
    .sap-exp__sec > h3 { font-size:11px; text-transform:uppercase; letter-spacing:.04em; color:#6b7280; margin:0 0 6px; }
    .sap-exp__opt { display:flex; gap:8px; align-items:flex-start; padding:4px 0; }
    .sap-exp__opt small { color:#6b7280; display:block; }
    .sap-exp__chips span { display:inline-block; background:#fff7ed; color:#c2410c; border-radius:9px; padding:1px 7px; font-size:11px; margin:2px 3px 0 0; }
    .sap-exp__seg { display:flex; border:1px solid #d1d5db; border-radius:4px; overflow:hidden; }
    .sap-exp__seg button { flex:1; border:0; background:#fff; padding:5px 8px; font-size:12.5px; border-right:1px solid #d1d5db; }
    .sap-exp__seg button:last-child { border-right:0; }
    .sap-exp__seg button.is-on { background:#f97316; color:#fff; }
    .sap-exp__seg button[disabled] { opacity:.45; }
    .sap-exp__input { width:100%; border:1px solid #d1d5db; border-radius:4px; padding:4px 8px; font-size:13px; }
    .sap-exp__tools { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:6px; }
    .sap-exp__tools button, .sap-exp__mini { border:1px solid #e5e7eb; background:#fff; border-radius:4px; padding:2px 8px; font-size:12px; }
    .sap-exp__group { border:1px solid #f3f4f6; border-radius:4px; margin-bottom:6px; }
    .sap-exp__group-head { display:flex; align-items:center; gap:6px; padding:4px 8px; background:#f9fafb; font-weight:600; font-size:12px; }
    .sap-exp__group-head span { flex:1; }
    .sap-exp__col { display:flex; gap:6px; align-items:center; padding:3px 8px; }
    .sap-exp__col[aria-disabled="true"] { opacity:.55; }
    .sap-exp__tag { font-size:10px; padding:0 5px; border-radius:7px; background:#f3f4f6; color:#4b5563; }
    .sap-exp__tag--sens { background:#fee2e2; color:#991b1b; }
    .sap-exp__tag--new { background:#e0e7ff; color:#3730a3; }
    .sap-exp__tag--key { background:#dcfce7; color:#166534; }
    .sap-exp__order li { display:flex; gap:6px; align-items:center; padding:3px 6px; border:1px solid #f3f4f6; border-radius:4px; margin-bottom:3px; background:#fff; cursor:grab; }
    .sap-exp__order li span { flex:1; }
    .sap-exp__order { list-style:none; padding:0; margin:0; }
    .sap-exp__warn { background:#fffbeb; color:#92400e; border-radius:4px; padding:6px 8px; font-size:12px; margin-top:6px; }
    .sap-exp__foot { border-top:1px solid #e5e7eb; padding:10px 16px; display:flex; gap:8px; align-items:center; }
    .sap-exp__foot small { flex:1; color:#6b7280; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .sap-exp__btn { border:1px solid #d1d5db; background:#fff; border-radius:4px; padding:5px 14px; }
    .sap-exp__btn--primary { background:#f97316; border-color:#f97316; color:#fff; }
    .sap-exp__btn[disabled] { opacity:.5; cursor:not-allowed; }
    .sap-exp__tabs { display:flex; border-bottom:1px solid #e5e7eb; padding:0 16px; gap:4px; }
    .sap-exp__tabs button { border:0; background:none; padding:7px 10px; font-size:12.5px; color:#374151; border-bottom:2px solid transparent; margin-bottom:-1px; }
    .sap-exp__tabs button[aria-selected="true"] { color:#c2410c; border-bottom-color:#f97316; font-weight:600; }
    .sap-exp__tabs b { font-weight:600; background:#f3f4f6; border-radius:8px; padding:0 6px; margin-left:4px; font-size:11px; }
    .sap-exp__tpls { display:flex; flex-wrap:wrap; gap:4px; margin-bottom:6px; }
    .sap-exp__tpl { border:1px solid #e5e7eb; background:#fff; border-radius:12px; padding:2px 10px; font-size:12px; }
    .sap-exp__tpl.is-on { background:#fff4ec; color:#c2410c; border-color:#fdba74; }
    .sap-exp__tpl small { color:#6b7280; margin-left:4px; }
    .sap-exp__tplrow { display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
    .sap-exp__hist { list-style:none; margin:0; padding:0; }
    .sap-exp__hist li { border:1px solid #f3f4f6; border-radius:4px; padding:6px 8px; margin-bottom:6px; display:flex; gap:8px; align-items:center; }
    .sap-exp__hist li div { flex:1; min-width:0; }
    .sap-exp__hist b { display:block; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .sap-exp__hist small { color:#6b7280; }
    .sap-exp__note { font-size:11.5px; color:#6b7280; margin-top:8px; }
</style>
@endpush
@endonce
<aside class="sap-exp" id="sapExportPanel" hidden aria-labelledby="sapExpTitle" role="dialog">
    <script type="application/json" id="sapExportConfig">@json($sapExportConfig)</script>
    <div class="sap-exp__head"><h2 id="sapExpTitle">Exportar productos</h2><button type="button" class="sap-exp__x" data-exp-close aria-label="Cerrar">&times;</button></div>
    @if ($sapExportConfig['routes']['history'])
    <div class="sap-exp__tabs" role="tablist">
        <button type="button" role="tab" aria-selected="true" data-exp-tab="config">Configurar exportación</button>
        <button type="button" role="tab" aria-selected="false" data-exp-tab="hist">Historial de exportaciones<b data-exp-histcount hidden></b></button>
    </div>
    @endif
    <div class="sap-exp__body" data-exp-pane="hist" hidden>
        <ul class="sap-exp__hist" data-exp-hist></ul>
        <p class="sap-exp__note" data-exp-histnote>Los archivos se guardan 7 días. Después hay que exportar de nuevo (la configuración se conserva).</p>
    </div>
    <div class="sap-exp__body" data-exp-pane="config">
        @if ($sapExportConfig['routes']['templates'])
        <div class="sap-exp__sec" data-exp-tplsec>
            <h3>Plantilla de exportación</h3>
            <div class="sap-exp__tpls" data-exp-tpls></div>
            <div class="sap-exp__tplrow">
                <button type="button" class="sap-exp__mini" data-exp-tpl-update hidden>Actualizar plantilla</button>
                <button type="button" class="sap-exp__mini" data-exp-tpl-delete hidden>Eliminar plantilla</button>
                <button type="button" class="sap-exp__mini" data-exp-tpl-new>Guardar esta configuración como plantilla</button>
            </div>
            <div class="sap-exp__tplrow" data-exp-tpl-form hidden style="margin-top:6px">
                <input class="sap-exp__input" data-exp-tpl-name maxlength="80" placeholder="Nombre de la plantilla" style="flex:1;width:auto">
                <label style="font-size:12px"><input type="checkbox" data-exp-tpl-shared> Compartir con todos</label>
                <button type="button" class="sap-exp__mini" data-exp-tpl-save>Guardar</button>
                <button type="button" class="sap-exp__mini" data-exp-tpl-cancel>Cancelar</button>
            </div>
        </div>
        @endif
        <div class="sap-exp__sec">
            <h3>Qué exportar</h3>
            <label class="sap-exp__opt"><input type="radio" name="sapExpScope" value="all"> <span>Todos <small data-exp-count-all></small></span></label>
            <label class="sap-exp__opt"><input type="radio" name="sapExpScope" value="filtered"> <span>Solo los filtrados <small data-exp-count-filtered></small><span class="sap-exp__chips" data-exp-chips></span></span></label>
            <label class="sap-exp__opt"><input type="radio" name="sapExpScope" value="selected"> <span>Solo seleccionados <small data-exp-count-selected></small></span></label>
        </div>
        <div class="sap-exp__sec">
            <h3>Formato</h3>
            <div class="sap-exp__seg" data-exp-format>
                <button type="button" data-v="xlsx">Excel .xlsx</button><button type="button" data-v="csv">CSV UTF-8</button><button type="button" data-v="pdf">PDF</button>
            </div>
            <label class="sap-exp__opt" style="margin-top:8px"><input type="checkbox" data-exp-resubible>
                <span>Archivo re-subible para actualizar<small>Incluye Nombre y SKU (llave), encabezados en español y solo columnas que «Importar › Actualizar» lee. No aplica a PDF.</small></span></label>
        </div>
        <div class="sap-exp__sec">
            <h3>Opciones</h3>
            <label style="display:block;margin-bottom:6px">Nombre del archivo <input class="sap-exp__input" data-exp-filename maxlength="120"></label>
            <label class="sap-exp__opt"><input type="checkbox" data-exp-headings checked> Incluir encabezados</label>
            <label class="sap-exp__opt"><input type="checkbox" data-exp-split> <span>Separar categorías adicionales<small>Apagado: una celda «A | B». Encendido: Adicional 1, 2, 3…</small></span></label>
            <div style="display:flex;align-items:center;gap:8px;margin-top:4px">Idioma de encabezados
                <div class="sap-exp__seg" data-exp-lang style="width:120px"><button type="button" data-v="es">ES</button><button type="button" data-v="en">EN</button></div>
            </div>
        </div>
        <div class="sap-exp__sec">
            <h3>Columnas <span data-exp-colcount></span></h3>
            <div class="sap-exp__tools">
                <button type="button" data-exp-visible>Usar columnas visibles</button><button type="button" data-exp-all>Todas</button><button type="button" data-exp-none>Ninguna</button>
            </div>
            <input class="sap-exp__input" data-exp-search placeholder="Buscar columna…" style="margin-bottom:6px">
            <div data-exp-groups></div>
            <div data-exp-warn></div>
        </div>
        <div class="sap-exp__sec">
            <h3>Orden en el archivo</h3>
            <ul class="sap-exp__order" data-exp-order></ul>
        </div>
    </div>
    <div class="sap-exp__foot" data-exp-foot>
        <small data-exp-summary></small>
        <button type="button" class="sap-exp__btn" data-exp-close>Cancelar</button>
        <button type="button" class="sap-exp__btn sap-exp__btn--primary" data-exp-run>Exportar</button>
    </div>
</aside>
