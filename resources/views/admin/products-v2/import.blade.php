@extends('admin.layouts.master')
@section('title')
    Importar productos
@endsection
@section('content')
@php
    $listUrl = \Illuminate\Support\Facades\Route::has('admin.products-v2.index') ? route('admin.products-v2.index') : route('admin.products.index');
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 0, 'href' => $listUrl],
        ['id' => 'import-cancel', 'label' => 'Cancelar importación', 'icon' => 'discard', 'shortcut' => 'Esc', 'group' => 1],
    ];
    $breadcrumb = [
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => $listUrl],
        ['label' => 'Importar', 'url' => null],
    ];
    $config = [
        'fields' => collect($fields)->map(fn ($f, $k) => ['id' => $k, 'label' => $f['label']])->values(),
        'required' => $required,
        'canCreate' => $canCreate,
        'canEdit' => $canEdit,
        'listUrl' => $listUrl,
        'routes' => [
            'upload' => route('admin.products-v2.import.upload'),
            'validate' => route('admin.products-v2.import.validate', ['uuid' => '__UUID__']),
            'errors' => route('admin.products-v2.import.errors', ['uuid' => '__UUID__']),
            'run' => route('admin.products-v2.import.run', ['uuid' => '__UUID__']),
            'discard' => route('admin.products-v2.import.discard', ['uuid' => '__UUID__']),
        ],
    ];
    $defaultMode = $canCreate && $canEdit ? 'upsert' : ($canCreate ? 'create' : 'update');
@endphp
@push('styles')
<style>
    .sap-imp { padding: 16px 20px 72px; max-width: 1280px; }
    .sap-imp__badge { display:inline-block; margin-left:8px; padding:2px 8px; border-radius:10px; background:#fff7ed; color:#c2410c; font-size:11px; font-weight:600; }
    .sap-imp__stepper { display:flex; gap:0; margin:4px 0 16px; border:1px solid #e5e7eb; border-radius:6px; overflow:hidden; background:#fff; }
    .sap-imp__step { flex:1; padding:10px 12px; font-size:13px; color:#6b7280; border-right:1px solid #e5e7eb; display:flex; gap:8px; align-items:center; }
    .sap-imp__step:last-child { border-right:0; }
    .sap-imp__step b { display:inline-flex; width:22px; height:22px; border-radius:50%; align-items:center; justify-content:center; background:#f3f4f6; font-size:12px; }
    .sap-imp__step.is-active { color:#111827; font-weight:600; box-shadow: inset 0 -3px 0 #f97316; }
    .sap-imp__step.is-active b { background:#f97316; color:#fff; }
    .sap-imp__step.is-done b { background:#16a34a; color:#fff; }
    .sap-imp__panel { background:#fff; border:1px solid #e5e7eb; border-radius:6px; padding:16px; margin-bottom:12px; }
    .sap-imp__panel h3 { font-size:14px; font-weight:600; margin:0 0 10px; }
    .sap-imp__modes { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; }
    .sap-imp__mode { border:1px solid #e5e7eb; border-radius:6px; padding:10px 12px; cursor:pointer; font-size:13px; }
    .sap-imp__mode input { margin-right:6px; }
    .sap-imp__mode.is-checked { border-color:#f97316; background:#fff7ed; }
    .sap-imp__mode small { display:block; color:#6b7280; margin-top:4px; }
    .sap-imp__mode[aria-disabled="true"] { opacity:.5; cursor:not-allowed; }
    .sap-imp__drop { border:2px dashed #d1d5db; border-radius:8px; padding:28px; text-align:center; color:#6b7280; font-size:13px; cursor:pointer; }
    .sap-imp__drop.is-over { border-color:#f97316; background:#fff7ed; }
    .sap-imp__file { display:flex; gap:16px; align-items:center; font-size:13px; padding:10px 12px; border:1px solid #e5e7eb; border-radius:6px; margin-top:10px; }
    .sap-imp__err { color:#b91c1c; font-size:13px; margin-top:8px; }
    .sap-imp__rules { font-size:12px; color:#4b5563; margin:0; padding-left:18px; }
    .sap-imp table { width:100%; border-collapse:collapse; font-size:12.5px; }
    .sap-imp th { text-align:left; font-size:11px; text-transform:uppercase; color:#6b7280; padding:6px 8px; border-bottom:1px solid #e5e7eb; background:#f9fafb; position:sticky; top:0; }
    .sap-imp td { padding:5px 8px; border-bottom:1px solid #f3f4f6; vertical-align:top; }
    .sap-imp__tag { display:inline-block; padding:1px 7px; border-radius:9px; font-size:11px; font-weight:600; white-space:nowrap; }
    .sap-imp__tag--ok { background:#dcfce7; color:#166534; }
    .sap-imp__tag--warn { background:#fef3c7; color:#92400e; }
    .sap-imp__tag--err { background:#fee2e2; color:#991b1b; }
    .sap-imp__tag--info { background:#e0e7ff; color:#3730a3; }
    .sap-imp__tag--mute { background:#f3f4f6; color:#4b5563; }
    .sap-imp__cell-err { background:#fef2f2; }
    .sap-imp__cell-warn { background:#fffbeb; }
    .sap-imp__msg { display:block; font-size:11px; color:#b91c1c; }
    .sap-imp__msg--warn { color:#92400e; }
    .sap-imp__cell-input { width:100%; font-size:12px; padding:2px 4px; border:1px solid #f97316; border-radius:3px; }
    .sap-imp__tabs { display:flex; gap:6px; margin-bottom:8px; }
    .sap-imp__tabs button { border:1px solid #e5e7eb; background:#fff; border-radius:14px; padding:3px 10px; font-size:12px; }
    .sap-imp__tabs button.is-active { border-color:#f97316; color:#c2410c; background:#fff7ed; }
    .sap-imp__tiles { display:grid; grid-template-columns:repeat(5,1fr); gap:10px; }
    .sap-imp__tile { border:1px solid #e5e7eb; border-radius:6px; padding:10px 12px; }
    .sap-imp__tile b { display:block; font-size:22px; }
    .sap-imp__tile span { font-size:12px; color:#6b7280; }
    .sap-imp__bar { height:8px; background:#f3f4f6; border-radius:4px; overflow:hidden; margin:8px 0; }
    .sap-imp__bar i { display:block; height:100%; background:#f97316; width:0; transition:width .2s; }
    .sap-imp__results { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; }
    .sap-imp__results ul { list-style:none; padding:0; margin:0; max-height:280px; overflow:auto; font-size:12.5px; }
    .sap-imp__footer { position:fixed; left:0; right:0; bottom:28px; background:#fff; border-top:1px solid #e5e7eb; padding:8px 20px; display:flex; align-items:center; gap:10px; z-index:10; }
    .sap-imp__footer .sap-imp__spacer { flex:1; }
    .sap-imp__btn { border:1px solid #d1d5db; background:#fff; border-radius:4px; padding:5px 14px; font-size:13px; }
    .sap-imp__btn--primary { background:#f97316; border-color:#f97316; color:#fff; }
    .sap-imp__btn[disabled] { opacity:.5; cursor:not-allowed; }
    .sap-imp__undo { display:flex; gap:12px; align-items:center; margin-top:12px; padding:8px 12px; background:#fff7ed; border:1px solid #fed7aa; border-radius:6px; font-size:13px; }
    .sap-imp__undo span { flex:1; }
    .sap-imp__undo-done { margin-top:12px; font-size:13px; }
    .sap-imp__undo-done ul { margin:6px 0 0 18px; font-size:12.5px; }
    .sap-imp__scroll { max-height:460px; overflow:auto; border:1px solid #e5e7eb; border-radius:4px; }
    @media (max-width: 900px) { .sap-imp__modes, .sap-imp__tiles, .sap-imp__results { grid-template-columns:1fr; } }
</style>
@endpush
<x-sap.page title="Importar productos" :breadcrumb="$breadcrumb" :actions="$actions" module="Ecommerce › Productos" :back="$listUrl">
    <div class="sap-imp" id="sapImport" data-default-mode="{{ $defaultMode }}">
        <script type="application/json" id="sapImportConfig">@json($config)</script>

        <ol class="sap-imp__stepper" aria-label="Pasos">
            <li class="sap-imp__step is-active" data-step-tab="1"><b>1</b> Archivo</li>
            <li class="sap-imp__step" data-step-tab="2"><b>2</b> Mapear columnas</li>
            <li class="sap-imp__step" data-step-tab="3"><b>3</b> Validar</li>
            <li class="sap-imp__step" data-step-tab="4"><b>4</b> Confirmar e importar</li>
        </ol>

        {{-- Paso 1 --}}
        <section data-step="1">
            <div class="sap-imp__panel">
                <h3>¿Qué quieres hacer?</h3>
                <div class="sap-imp__modes">
                    <label class="sap-imp__mode" @unless($canCreate) aria-disabled="true" @endunless>
                        <input type="radio" name="sapImpMode" value="create" @unless($canCreate) disabled @endunless> Crear nuevos
                        <small>Si el SKU ya existe, la fila se rechaza.</small>
                    </label>
                    <label class="sap-imp__mode" @unless($canEdit) aria-disabled="true" @endunless>
                        <input type="radio" name="sapImpMode" value="update" @unless($canEdit) disabled @endunless> Actualizar existentes por SKU
                        <small>Celda vacía = no cambiar ese dato.</small>
                    </label>
                    <label class="sap-imp__mode" @unless($canCreate && $canEdit) aria-disabled="true" @endunless>
                        <input type="radio" name="sapImpMode" value="upsert" @unless($canCreate && $canEdit) disabled @endunless> Crear y actualizar <span class="sap-imp__tag sap-imp__tag--info">Recomendado</span>
                        <small>SKU nuevo se crea; SKU existente se actualiza.</small>
                    </label>
                </div>
            </div>
            <div class="sap-imp__panel">
                <h3>Archivo</h3>
                <div class="sap-imp__drop" data-drop tabindex="0" role="button">
                    Arrastra aquí tu archivo o <u>haz clic para elegirlo</u><br>
                    <small>.xlsx, .xls o .csv · hasta 5 MB · hoja «Productos»</small>
                    <input type="file" accept=".xlsx,.xls,.csv" hidden data-file-input>
                </div>
                <div class="sap-imp__err" data-file-error hidden></div>
                <div class="sap-imp__file" data-file-card hidden></div>
                <p style="font-size:12px;margin:10px 0 0;">
                    Plantillas:
                    <a href="{{ route('admin.products.import.template') }}">Plantilla para crear (.xlsx)</a> ·
                    <a href="{{ route('admin.products.import.template.update') }}">Plantilla para actualizar (.xlsx)</a> ·
                    <a href="{{ route('admin.products.import.template', ['format' => 'pdf']) }}">Instrucciones (PDF)</a>
                </p>
            </div>
            <div class="sap-imp__panel">
                <h3>Reglas</h3>
                <ul class="sap-imp__rules">
                    <li>El SKU es la llave: una fila por SKU.</li>
                    <li>Para crear se piden Nombre, SKU, Categoría principal, Marca y Precio.</li>
                    <li>Categoría y marca deben existir; el tipo de material va por código (FERT, ERSA…) o nombre. Vacío al crear = FERT.</li>
                    <li>Las imágenes por URL se descargan al final; si una falla, el producto se importa sin ella.</li>
                    <li>Nada se guarda hasta el paso 4.</li>
                </ul>
            </div>
        </section>

        {{-- Paso 2 --}}
        <section data-step="2" hidden>
            <div class="sap-imp__panel">
                <h3 style="display:flex;align-items:center;gap:10px;">Mapear columnas
                    <button type="button" class="sap-imp__btn" data-automap style="margin-left:auto;">Repetir detección automática</button>
                </h3>
                <div class="sap-imp__err" data-map-error hidden></div>
                <div class="sap-imp__scroll">
                    <table>
                        <thead><tr><th>Columna del archivo</th><th>Ejemplo</th><th>Campo del sistema</th><th>Estatus</th></tr></thead>
                        <tbody data-map-body></tbody>
                    </table>
                </div>
            </div>
        </section>

        {{-- Paso 3 --}}
        <section data-step="3" hidden>
            <div class="sap-imp__panel">
                <h3 style="display:flex;align-items:center;gap:10px;">Validar
                    <span data-val-summary style="font-weight:400;font-size:13px;"></span>
                    <span style="margin-left:auto;display:flex;gap:6px;">
                        <button type="button" class="sap-imp__btn" data-inline-fix>Corregir en línea</button>
                        <a class="sap-imp__btn" data-errors-download href="#">Descargar errores</a>
                    </span>
                </h3>
                <div class="sap-imp__tabs" data-val-tabs>
                    <button type="button" data-filter="all" class="is-active">Todas</button>
                    <button type="button" data-filter="ready">Listas</button>
                    <button type="button" data-filter="warning">Con advertencia</button>
                    <button type="button" data-filter="error">Con error</button>
                </div>
                <div class="sap-imp__scroll">
                    <table>
                        <thead><tr><th>Fila</th><th>Estatus</th><th>Acción</th><th>SKU</th><th>Nombre</th><th>Categoría</th><th>Marca</th><th>Tipo de material</th><th>Precio</th><th>Stock</th><th>Detalle</th></tr></thead>
                        <tbody data-val-body></tbody>
                    </table>
                </div>
            </div>
        </section>

        {{-- Paso 4 --}}
        <section data-step="4" hidden>
            <div class="sap-imp__panel" data-confirm>
                <h3>Confirmar e importar</h3>
                <div class="sap-imp__tiles" data-tiles></div>
                <h3 style="margin-top:14px;">Qué va a pasar</h3>
                <ul class="sap-imp__rules" data-what></ul>
                <label style="display:block;margin-top:12px;font-size:13px;"><input type="checkbox" data-simulate> Simular primero (no guarda nada)</label>
                <div data-sim-result style="font-size:13px;margin-top:6px;"></div>
            </div>
            <div class="sap-imp__panel" data-progress hidden>
                <h3>Importando…</h3>
                <div data-progress-msg style="font-size:13px;"></div>
                <div class="sap-imp__bar"><i data-progress-bar></i></div>
                <button type="button" class="sap-imp__btn" data-stop>Detener</button>
            </div>
            <div class="sap-imp__panel" data-results hidden>
                <h3>Resultado</h3>
                <div class="sap-imp__results">
                    <div><b data-res-created-n></b> creados<ul data-res-created></ul></div>
                    <div><b data-res-updated-n></b> actualizados<ul data-res-updated></ul></div>
                    <div><b data-res-skipped-n></b> omitidos<ul data-res-skipped></ul></div>
                </div>
                <div data-res-extra style="font-size:12px;margin-top:10px;color:#92400e;"></div>
                <div class="sap-imp__undo" data-undo hidden>
                    <span>Puedes deshacerla durante <b data-undo-left>15:00</b>: se eliminan los productos creados (si nadie los usa ni los modificó) y los actualizados regresan a sus valores anteriores.</span>
                    <button type="button" class="sap-imp__btn" data-undo-run>Deshacer importación</button>
                </div>
                <div class="sap-imp__undo-done" data-undo-result hidden></div>
                <p style="margin-top:12px;"><a class="sap-imp__btn sap-imp__btn--primary" href="{{ $listUrl }}">Ir a Productos</a></p>
            </div>
        </section>

        <div class="sap-imp__footer">
            <span data-step-label>Paso 1 de 4</span>
            <span class="sap-imp__spacer"></span>
            <button type="button" class="sap-imp__btn" data-prev disabled>Anterior</button>
            <button type="button" class="sap-imp__btn sap-imp__btn--primary" data-next disabled>Siguiente</button>
        </div>
    </div>
</x-sap.page>
@endsection
@push('scripts')
    <script src="{{ asset('js/admin/sap/products-import.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-import.js')) }}"></script>
@endpush
