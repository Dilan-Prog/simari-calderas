@extends('admin.layouts.master')
@section('title')
    Importar productos
@endsection
@section('content')
@php
    $listUrl = \Illuminate\Support\Facades\Route::has('admin.products-v2.index') ? route('admin.products-v2.index') : route('admin.products.index');
    // Barra de acciones del diseño: Atrás · Cancelar importación | Crear · Guardar · Eliminar | Buscar · Actualizar | Exportar · Imprimir.
    // Las que no aplican en el asistente van deshabilitadas, como en el diseño.
    $off = 'No disponible durante la importación';
    $actions = [
        ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 0, 'iconOnly' => true, 'tooltip' => 'Atrás: regresa al paso anterior'],
        ['id' => 'import-cancel', 'label' => 'Cancelar importación', 'icon' => 'discard', 'shortcut' => 'Esc', 'group' => 0, 'danger' => true, 'tooltip' => 'Cancelar importación y descartar el archivo'],
        ['id' => 'import-off-create', 'label' => 'Crear', 'icon' => 'create', 'group' => 1, 'enabled' => false, 'tooltip' => $off],
        ['id' => 'import-off-save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 1, 'enabled' => false, 'tooltip' => $off],
        ['id' => 'import-off-delete', 'label' => 'Eliminar', 'icon' => 'delete', 'group' => 1, 'enabled' => false, 'tooltip' => $off],
        ['id' => 'import-off-search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 2, 'enabled' => false, 'tooltip' => $off],
        ['id' => 'import-off-refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 2, 'enabled' => false, 'iconOnly' => true, 'tooltip' => $off],
        ['id' => 'import-off-export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 3, 'enabled' => false, 'tooltip' => $off],
        ['id' => 'import-off-print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 3, 'enabled' => false, 'tooltip' => $off],
    ];
    $breadcrumb = [
        ['label' => 'Ecommerce', 'url' => null],
        ['label' => 'Productos', 'url' => $listUrl],
        ['label' => 'Importar', 'url' => null],
    ];
    $productCount = 0;
    try { $productCount = \App\Models\Products::count(); } catch (\Throwable $e) { $productCount = 0; }
    $user = auth()->user();
    $config = [
        'fields' => collect($fields)->map(fn ($f, $k) => ['id' => $k, 'label' => $f['label']])->values(),
        'required' => $required,
        'canCreate' => $canCreate,
        'canEdit' => $canEdit,
        'listUrl' => $listUrl,
        'userName' => $user ? trim(($user->first_name ?? $user->name ?? '') . ' ' . mb_substr((string) ($user->last_name ?? ''), 0, 1) . (($user->last_name ?? '') !== '' ? '.' : '')) : '',
        'templates' => [
            'create' => ['t' => 'Plantilla para crear (.xlsx)', 'd' => 'Columnas en orden: SKU interno, SKU de proveedor, Descripción, Modelo… · 3 filas de ejemplo, instrucciones y listas desplegables', 'url' => route('admin.products.import.template')],
            'update' => ['t' => 'Plantilla de actualización (.xlsx)', 'd' => 'Trae tus ' . number_format($productCount) . ' productos con sus valores actuales', 'url' => route('admin.products.import.template.update')],
            'pdf' => ['t' => 'Instrucciones (PDF)', 'd' => 'Qué lleva cada columna, con ejemplos', 'url' => route('admin.products.import.template', ['format' => 'pdf'])],
        ],
        'downloadFilter' => $downloadFilter ?? null,
        'routes' => [
            'upload' => route('admin.products-v2.import.upload'),
            'validate' => route('admin.products-v2.import.validate', ['uuid' => '__UUID__']),
            'errors' => route('admin.products-v2.import.errors', ['uuid' => '__UUID__']),
            'run' => route('admin.products-v2.import.run', ['uuid' => '__UUID__']),
            'discard' => route('admin.products-v2.import.discard', ['uuid' => '__UUID__']),
        ],
    ];
    $defaultMode = $canCreate && $canEdit ? 'upsert' : ($canCreate ? 'create' : 'update');
    // Íconos del diseño (trazos de 24×24).
    $I = [
        'plus' => 'M5 12h14M12 5v14',
        'pencil' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'merge' => 'M8 3v6a4 4 0 0 0 4 4h4M16 9l4 4-4 4M8 21v-4',
        'upload' => 'M12 15V3M7 8l5-5 5 5M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4',
        'file' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4',
        'bad' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        'sheet' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h8M8 17h8M10 9H8',
        'wand' => 'M15 4V2M15 16v-2M8 9h2M20 9h2M17.8 11.8 19 13M15 9h.01M17.8 6.2 19 5M3 21l9-9M12.2 6.2 11 5',
        'download' => 'M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5',
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        'flask' => 'M9 3h6M10 3v6L4.5 18.5A2 2 0 0 0 6.2 21.5h11.6a2 2 0 0 0 1.7-3L14 9V3',
        'ok' => 'M20 6 9 17l-5-5',
        'undo' => 'M9 14 4 9l5-5M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5 5.5 5.5 0 0 1-5.5 5.5H11',
        'back' => 'm12 19-7-7 7-7M19 12H5',
        'arrow' => 'M5 12h14M13 6l6 6-6 6',
    ];
    $svg = fn (string $d, int $size = 16, $sw = 2, string $extra = '') => '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $sw . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . $extra . '><path d="' . $d . '"></path></svg>';
    $modes = [
        'create' => ['t' => 'Crear nuevos', 'icon' => $I['plus'], 'd' => 'Cada fila es un producto nuevo. Si el SKU ya existe, la fila se rechaza.', 'ok' => $canCreate],
        'update' => ['t' => 'Actualizar existentes por SKU', 'icon' => $I['pencil'], 'd' => 'Busca cada SKU y cambia solo las celdas llenas. Nunca crea productos.', 'ok' => $canEdit],
        'upsert' => ['t' => 'Crear y actualizar', 'icon' => $I['merge'], 'd' => 'SKU que ya existe se actualiza; SKU nuevo se crea. Ideal para cargar el catálogo completo.', 'ok' => $canCreate && $canEdit],
    ];
@endphp
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/products-io.css') }}?v={{ @filemtime(public_path('css/admin/sap/products-io.css')) }}">
@endpush
<x-sap.page :f4-selects="true" :sap-dates="true" title="Importar productos" :breadcrumb="$breadcrumb" :actions="$actions" module="Ecommerce › Productos › Importar" :back="$listUrl">
    <div class="io-main" id="sapImport" data-default-mode="{{ $defaultMode }}">
        <script type="application/json" id="sapImportConfig">@json($config)</script>

        <nav aria-label="Migas" class="io-migas">Ecommerce › Productos › Importar</nav>
        <div class="io-h1row">
            <h1 class="io-h1">Importar productos</h1>
            <span class="io-modebadge" data-mode-badge>{!! $svg($modes[$defaultMode]['icon'], 13) !!}<span>{{ $modes[$defaultMode]['t'] }}</span></span>
        </div>
        <p class="io-lead">Carga tu catálogo desde Excel o CSV en cuatro pasos. Nada se guarda hasta que confirmas en el paso 4.</p>

        <nav aria-label="Pasos de la importación" class="io-card io-steps">
            <ol>
                @foreach (['Archivo', 'Mapear columnas', 'Validar', 'Confirmar e importar'] as $i => $t)
                    <li>
                        <button type="button" class="io-step" data-step-tab="{{ $i + 1 }}" disabled aria-label="Paso {{ $i + 1 }}: {{ $t }}">
                            <span class="io-step__n"><span data-step-num>{{ $i + 1 }}</span>{!! $svg($I['ok'], 16, 3, ' data-step-check hidden') !!}</span>
                            <span class="io-step__txt"><span class="io-step__k">PASO {{ $i + 1 }}</span><span class="io-step__t">{{ $t }}</span></span>
                        </button>
                        @if ($i < 3)<span class="io-step__line" aria-hidden="true" data-step-line="{{ $i + 1 }}"></span>@endif
                    </li>
                @endforeach
            </ol>
        </nav>

        {{-- Paso 1 · Archivo --}}
        <div class="io-row" data-step="1">
            <div class="io-col-main">
                <section aria-labelledby="s1-mode" class="io-card">
                    <div class="io-sechead"><h2 id="s1-mode" class="io-h2">¿Qué quieres hacer?</h2></div>
                    <div role="radiogroup" aria-labelledby="s1-mode" class="io-modes">
                        @foreach ($modes as $k => $m)
                            <label class="io-mode" @unless($m['ok']) aria-disabled="true" title="Tu rol no tiene permiso para este modo" @endunless>
                                <input type="radio" name="sapImpMode" value="{{ $k }}" @unless($m['ok']) disabled @endunless>
                                <span class="io-mode__body">
                                    <span class="io-mode__t">{!! $svg($m['icon']) !!}{{ $m['t'] }}</span>
                                    <span class="io-mode__d">{{ $m['d'] }}</span>
                                    @if ($k === 'upsert')<span class="io-rec">Recomendado</span>@endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </section>
                <section aria-labelledby="s1-file" class="io-card">
                    <div class="io-sechead io-sechead--split"><h2 id="s1-file" class="io-h2">Sube tu archivo</h2><span class="io-muted" style="font-size:12px">.xlsx, .xls o .csv · máximo 5 MB</span></div>
                    <div class="io-filebox">
                        <div class="io-drop" data-drop>
                            <span class="io-drop__ic">{!! $svg($I['upload'], 24) !!}</span>
                            <span class="io-drop__t" data-drop-text>Arrastra tu archivo aquí</span>
                            <span class="io-drop__s">La hoja con los datos debe llamarse «Productos».</span>
                            <div class="io-drop__btns">
                                <label class="io-btn io-filepick">{!! $svg($I['file']) !!} Elegir archivo
                                    <input type="file" accept=".xlsx,.xls,.csv" data-file-input aria-label="Elegir archivo .xlsx, .xls o .csv">
                                </label>
                            </div>
                        </div>
                        <div role="alert" class="io-alert" data-file-error hidden>{!! $svg($I['bad']) !!}<span data-file-error-text></span></div>
                        <div class="io-filecard" data-file-card hidden>
                            <span class="io-filecard__ic">{!! $svg($I['sheet'], 22) !!}</span>
                            <div class="io-filecard__txt"><span class="io-filecard__n" data-file-name></span><span class="io-filecard__m" data-file-meta></span></div>
                            <span class="io-chip io-chip--ok"><i></i>Leído</span>
                            <button type="button" class="io-btn" data-file-remove>Quitar</button>
                        </div>
                    </div>
                </section>
            </div>
            <aside class="io-aside">
                <section aria-labelledby="s1-tpl" class="io-card io-pad">
                    <h2 id="s1-tpl" class="io-h2">Plantilla de Excel</h2>
                    <p class="io-p">Úsala para no fallar en los nombres de columna: trae hoja de instrucciones y listas desplegables para categoría, unidad, moneda y disponibilidad.</p>
                    <div data-tpls style="display:flex;flex-direction:column;gap:10px"></div>
                </section>
                <section aria-labelledby="s1-rules" class="io-card io-pad">
                    <h2 id="s1-rules" class="io-h2">Reglas de «<span data-mode-name>{{ $modes[$defaultMode]['t'] }}</span>»</h2>
                    <ul class="io-rules" data-rules></ul>
                </section>
            </aside>
        </div>

        {{-- Paso 2 · Mapear columnas --}}
        <div class="io-row" data-step="2" hidden>
            <section aria-labelledby="s2-t" class="io-card" style="flex:999 1 720px;min-width:0;overflow:hidden">
                <div class="io-maphead">
                    <div><h2 id="s2-t" class="io-h2">Columna del archivo → campo del sistema</h2><span class="io-muted" data-map-summary></span></div>
                    <button type="button" class="io-btn" data-automap style="padding:0 12px">{!! $svg($I['wand']) !!}Repetir detección automática</button>
                </div>
                <div class="io-scroll-x">
                    <table class="io-table io-map">
                        <thead><tr>
                            <th scope="col" class="io-th">COLUMNA DEL ARCHIVO</th>
                            <th scope="col" class="io-th" style="width:28px;padding:0"><span class="io-sr">Se asigna a</span></th>
                            <th scope="col" class="io-th">CAMPO DEL SISTEMA</th>
                            <th scope="col" class="io-th">DETECCIÓN</th>
                            <th scope="col" class="io-th"><span class="io-sr">Acciones</span></th>
                        </tr></thead>
                        <tbody data-map-body></tbody>
                    </table>
                </div>
            </section>
            <aside class="io-aside io-aside--320">
                <section aria-labelledby="s2-req" class="io-card io-pad">
                    <h2 id="s2-req" class="io-h2">Campos obligatorios</h2>
                    <span class="io-muted">Para «<span data-mode-name>{{ $modes[$defaultMode]['t'] }}</span>».</span>
                    <div data-req-list style="display:flex;flex-direction:column;gap:10px"></div>
                </section>
                <section aria-labelledby="s2-how" class="io-card io-pad" style="gap:8px">
                    <h2 id="s2-how" class="io-h2">Cómo se detectó</h2>
                    <p class="io-p">Comparamos cada encabezado con los nombres de la plantilla, sin acentos ni mayúsculas. «Parecida · revisa» significa que el nombre no es idéntico: confirma que el campo es el correcto.</p>
                    <p class="io-p" data-unmapped></p>
                </section>
            </aside>
        </div>

        {{-- Paso 3 · Validar --}}
        <section aria-labelledby="s3-t" class="io-card" data-step="3" hidden style="overflow:hidden">
            <div class="io-valhead">
                <h2 id="s3-t" class="io-h2">Vista previa y validación</h2>
                <span class="io-muted" data-val-summary></span>
            </div>
            <div class="io-valbar">
                <div role="radiogroup" aria-label="Filtrar por estatus" class="io-seg" data-val-tabs>
                    <button type="button" role="radio" data-filter="all" aria-checked="true" style="--ic:#4b5563"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#4b5563" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"></path></svg> Todas <span class="io-seg__n" data-count="total">0</span></button>
                    <button type="button" role="radio" data-filter="ready" aria-checked="false"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg> Listas <span class="io-seg__n" data-count="ready">0</span></button>
                    <button type="button" role="radio" data-filter="warning" aria-checked="false"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"></path></svg> Advertencias <span class="io-seg__n" data-count="warning">0</span></button>
                    <button type="button" role="radio" data-filter="error" aria-checked="false"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $I['bad'] }}"></path></svg> Errores <span class="io-seg__n" data-count="error">0</span></button>
                </div>
                <div class="io-valbar__r">
                    <button type="button" class="io-btn" data-inline-fix aria-pressed="false" style="padding:0 12px">{!! $svg($I['pencil']) !!}<span>Corregir en línea</span></button>
                    <a class="io-btn" data-errors-download href="#" style="padding:0 12px">{!! $svg($I['download']) !!}Descargar errores</a>
                </div>
            </div>
            <div class="io-alert io-alert--info io-valnote" data-fix-note hidden>{!! $svg($I['info']) !!}Corrige directo en las celdas con contorno rojo. Cada cambio se valida al momento; tu archivo original no se modifica.</div>
            <div class="io-scroll-x io-val">
                <table class="io-table">
                    <thead><tr>
                        <th scope="col" class="io-th">FILA</th>
                        <th scope="col" class="io-th">ESTATUS</th>
                        <th scope="col" class="io-th">ACCIÓN</th>
                        <th scope="col" class="io-th">SKU</th>
                        <th scope="col" class="io-th">NOMBRE</th>
                        <th scope="col" class="io-th">CATEGORÍA</th>
                        <th scope="col" class="io-th">MARCA</th>
                        <th scope="col" class="io-th">TIPO DE MATERIAL</th>
                        <th scope="col" class="io-th" style="text-align:right">PRECIO (MXN)</th>
                        <th scope="col" class="io-th" style="text-align:right">STOCK</th>
                    </tr></thead>
                    <tbody data-val-body></tbody>
                </table>
            </div>
            <div class="io-tfoot" data-val-foot></div>
        </section>

        {{-- Paso 4 · Confirmar e importar --}}
        <div data-step="4" hidden style="display:flex;flex-direction:column;gap:16px">
            <div class="io-tiles" data-tiles></div>
            <div class="io-row io-row--stretch" data-prerun>
                <section aria-labelledby="s4-what" class="io-card io-box io-box--what">
                    <h2 id="s4-what" class="io-h2">Qué va a pasar</h2>
                    <ul class="io-will" data-what></ul>
                    <label class="io-sim" data-sim-card>
                        <input type="checkbox" class="io-check" data-simulate>
                        <span class="io-sim__txt"><b>Simular primero (no guarda nada)</b><span data-sim-help></span></span>
                    </label>
                </section>
                <section aria-labelledby="s4-run" class="io-card io-box io-box--run">
                    <h2 id="s4-run" class="io-h2" data-run-title>Listo para importar</h2>
                    <div data-run-idle style="display:flex;flex-direction:column;gap:12px">
                        <p class="io-p" style="font-size:13px" data-idle-text></p>
                        <button type="button" class="io-pbtn io-runbtn" data-run><span data-run-icon></span><span data-run-label>Importar</span></button>
                    </div>
                    <div data-run-busy hidden style="display:flex;flex-direction:column;gap:10px">
                        <div class="io-prog__top"><span class="io-prog__phase" data-progress-msg>Guardando filas (lotes de 200)…</span><span class="io-prog__pct" data-progress-pct>0%</span></div>
                        <div role="progressbar" aria-label="Progreso de la importación" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" class="io-prog__bar" data-progress><i data-progress-bar></i></div>
                        <span class="io-prog__rows" data-progress-rows></span>
                        <button type="button" class="io-btn io-btn--danger" data-stop style="align-self:flex-start">Detener</button>
                    </div>
                </section>
            </div>
            <section aria-labelledby="s4-sim" class="io-card io-banner" data-sim-done hidden>
                <span class="io-banner__ic io-banner__ic--info">{!! $svg($I['flask'], 20) !!}</span>
                <div class="io-banner__txt"><h2 id="s4-sim">Simulación terminada: no se guardó nada</h2><span data-sim-text></span></div>
                <button type="button" class="io-btn" data-sim-again>Volver a simular</button>
                <button type="button" class="io-pbtn" data-run-real>Importar de verdad</button>
            </section>
            <div data-results hidden style="display:flex;flex-direction:column;gap:16px">
                <section aria-labelledby="s4-ok" class="io-card io-banner">
                    <span class="io-banner__ic io-banner__ic--ok">{!! $svg($I['ok'], 20, 3) !!}</span>
                    <div class="io-banner__txt"><h2 id="s4-ok">Importación completada</h2><span data-done-text></span><span class="io-res__extra" data-res-extra hidden></span></div>
                    <div class="io-undo" data-undo hidden>
                        <div class="io-undo__clock"><span>Puedes deshacerla durante</span><b><span data-undo-left>15:00</span> min</b><div class="io-undo__bar"><i data-undo-bar style="width:100%"></i></div></div>
                        <button type="button" class="io-btn io-btn--danger" data-undo-run>{!! $svg($I['undo']) !!}<span>Deshacer importación</span></button>
                    </div>
                </section>
                <div class="io-res" data-res-cols></div>
            </div>
            <section aria-labelledby="s4-undo" class="io-card io-banner" data-undone hidden>
                <span class="io-banner__ic io-banner__ic--neu">{!! $svg($I['undo'], 20) !!}</span>
                <div class="io-banner__txt"><h2 id="s4-undo">Importación deshecha</h2><span data-undone-text></span><ul class="io-undone-list" data-undone-list hidden></ul></div>
                <button type="button" class="io-pbtn" data-new-import>Nueva importación</button>
            </section>
        </div>

        {{-- Pie del asistente --}}
        <div class="io-card io-wfoot">
            <div class="io-wfoot__txt"><b data-step-label>Paso 1 de 4 · Archivo</b><span data-hint></span></div>
            <button type="button" class="io-btn" data-prev hidden>{!! $svg($I['back']) !!}Anterior</button>
            <button type="button" class="io-pbtn" data-next disabled><span data-next-label>Siguiente: Mapear columnas</span>{!! $svg($I['arrow']) !!}</button>
            <a class="io-btn" href="{{ $listUrl }}" data-go-list hidden>Ir a Productos</a>
            <button type="button" class="io-pbtn" data-new-import data-foot-new hidden>Nueva importación</button>
        </div>
    </div>
</x-sap.page>
@endsection
@push('scripts')
    <script src="{{ asset('js/admin/sap/products-import.js') }}?v={{ @filemtime(public_path('js/admin/sap/products-import.js')) }}"></script>
@endpush
