@extends('admin.layouts.master')

{{-- Ficha de Respuestas rápidas v2 (Ver / Editar / Crear). Porte de VentasCRM-leads-inbox--respuestas-rapidas.dc.html
     (pantallas ficha, editar y crear; mismo motor que Clientes y Pipelines v2). Contrato: contratos-leads-embudo-sap.md
     (agente RR). Lógica (validaciones, guardar, deshacer, vista previa) en public/js/admin/sap/leads-replies-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\LeadsV2\QuickReplyListController as L;

    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $isView = $mode === 'ver';
    $editing = ! $isView;
    $rid = $reply->id;
    $name = (string) $reply->name;
    $label = $name !== '' ? $name : 'Nueva respuesta rápida';

    $listUrl = route('admin.leads-v2.quick-replies.index');
    $parentUrl = L::parentUrl();
    $showUrl = $rid ? L::showUrl($rid) : null;
    $editUrl = $rid ? L::showUrl($rid) . '/editar' : null;
    $createUrl = route('admin.leads-v2.quick-replies.create');

    $title = $isCreate ? 'Nueva respuesta rápida' : ($isEdit ? 'Editar ' . $label : 'Respuesta rápida ' . $label);
    $breadcrumb = [
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Bandeja de Leads', 'url' => $parentUrl],
        ['label' => 'Respuestas rápidas', 'url' => $listUrl],
    ];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nueva', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $label, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $label, 'url' => null];
    }

    $printMenu = [['print', 'Imprimir', 'Ctrl+P']];
    $W = ['leads-inbox', 'edit'];
    // Botones en gris de las vistas por acción (greyTail del diseño): «X: no aplica en Crear / Editar».
    $GREY = ['crear' => ['Crear', 'plus'], 'copiar' => ['Copiar', 'copy'], 'eliminar' => ['Eliminar', 'trash'], 'exportar' => ['Exportar', 'export'], 'importar' => ['Importar', 'import'], 'imprimir' => ['Imprimir', 'printer']];
    $greyTail = fn (array $ids, string $where) => array_map(fn ($id) => ['id' => 'x-' . $id, 'label' => $GREY[$id][0], 'icon' => $GREY[$id][1], 'group' => 9, 'enabled' => false, 'tooltip' => $GREY[$id][0] . ': no aplica en ' . $where], $ids);
    if ($isCreate) {
        // Pantalla «crear» del diseño: Atrás · Guardar · Guardar y crear otra · Cancelar · Deshacer · Rehacer | gris: Copiar, Eliminar, Exportar, Importar, Imprimir.
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de Respuestas rápidas'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'tooltip' => 'Guardar respuesta rápida (revisa todas las pestañas)'],
            ['id' => 'save-new', 'label' => 'Guardar y crear otra', 'icon' => 'plus', 'group' => 2, 'shortcut' => 'Ctrl+Shift+S', 'tooltip' => 'Guarda y deja un formulario limpio para la siguiente'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: salir sin guardar'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
        ], $greyTail(['copiar', 'eliminar', 'exportar', 'importar', 'imprimir'], 'Crear'));
    } elseif ($isEdit) {
        // Pantalla «editar» del diseño: Atrás (a la ficha) · Guardar · Cancelar · Deshacer · Rehacer | gris: Crear, Copiar, Eliminar, Exportar, Imprimir.
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'href' => $showUrl, 'tooltip' => 'Atrás: regresa a la ficha'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => $W, 'tooltip' => 'Guardar cambios (revisa todas las pestañas)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
        ], $greyTail(['crear', 'copiar', 'eliminar', 'exportar', 'imprimir'], 'Editar'));
    } else {
        // Pantalla «ficha» (modo ver) del diseño: Atrás · Crear · Ver|Editar · Copiar · Guardar · Descartar · Deshacer · Rehacer ·
        // Eliminar · Buscar · Actualizar · Más (Imprimir) · Vista previa · Flujo de documentos.
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de Respuestas rápidas'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'group' => 2, 'href' => $createUrl, 'permission' => $W, 'shortcut' => 'Ctrl+N', 'tooltip' => 'Nueva respuesta rápida'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $showUrl, 'shortcut' => 'Ctrl+Shift+V', 'tooltip' => 'Ver (solo lectura)'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $editUrl, 'permission' => $W, 'shortcut' => 'Ctrl+E', 'tooltip' => 'Editar'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 2, 'permission' => $W, 'shortcut' => 'Ctrl+D', 'tooltip' => 'Copiar / duplicar: abre Crear con el mismo mensaje y canales («… (copia)», orden al final)'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => $W, 'enabled' => false, 'tooltip' => 'Guardar: cambia a Editar'],
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Ctrl+Shift+Z', 'enabled' => false, 'permission' => $W, 'tooltip' => 'Descartar cambios: regresa al último guardado'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'danger' => true, 'permission' => $W, 'shortcut' => 'Supr', 'tooltip' => 'Eliminar (pide confirmación)'],
            ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 5, 'href' => $listUrl, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar en respuestas rápidas: regresa al índice'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
            ['id' => 'more', 'label' => 'Más', 'icon' => 'more', 'group' => 6, 'menu' => $printMenu, 'tooltip' => 'Más acciones: Imprimir'],
            ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'preview', 'group' => 6, 'shortcut' => 'Ctrl+Shift+P', 'tooltip' => 'Vista previa: compositor de la bandeja'],
            ['id' => 'flow', 'label' => 'Flujo de documentos', 'icon' => 'flow', 'group' => 7, 'shortcut' => 'Ctrl+Shift+F', 'enabled' => false, 'tooltip' => 'Flujo de documentos: no aplica en Respuestas rápidas (es para cotizaciones, requisiciones…)'],
        ];
    }

    $statusMsg = $isCreate ? 'Nueva respuesta rápida: llena los campos obligatorios (*) y guarda'
        : ($isEdit ? 'Editando: ' . $label : 'Ficha en modo ver: ' . $label);

    $config = [
        'mode' => $mode,
        'id' => $rid,
        'values' => [
            'name' => $name,
            'body' => (string) $reply->body,
            'chWaApi' => in_array('wa_api', $channels, true),
            'chWaQr' => in_array('wa_qr', $channels, true),
            'chEmail' => in_array('email', $channels, true),
            'order' => $reply->sort_order !== null ? (string) $reply->sort_order : '',
            'active' => (bool) $reply->is_active,
        ],
        'vars' => $exampleVars,
        'tones' => L::TONES,
        'tabNames' => array_map(fn ($t) => $t[0], $tabs),
        'storeUrl' => route('admin.leads-v2.quick-replies.store'),
        'updateUrl' => $rid ? route('admin.leads-v2.quick-replies.update', $rid) : null,
        'showUrl' => $showUrl,
        'editUrl' => $editUrl,
        'listUrl' => $listUrl,
        'createUrl' => $createUrl,
        'parentUrl' => $parentUrl,
        'openPreview' => request('vista') === 'previa',
        'canEdit' => $canEdit,
    ];
@endphp

@section('title', $title . ' · Respuestas rápidas')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/leads-replies.css') }}?v={{ @filemtime(public_path('css/admin/sap/leads-replies.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ventas y CRM › Bandeja de Leads › Respuestas rápidas"
            :back="$isEdit ? $showUrl : $listUrl" :up="$listUrl" :status="$statusMsg" status-tone="info"
            :classic-url="route('admin.leads-inbox.quick-replies.index')" find-scope="campos de la respuesta rápida">
    <x-slot:header>
        @include('admin.leads-v2.quick-replies.ficha._header')
    </x-slot:header>

    <div class="rrf" id="rrfRoot" data-mode="{{ $mode }}">
        <div class="rrf-main">
            @if ($isEdit)
                <div class="rrf-band" role="status" id="rrfEditBand">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4"></path></svg>
                    <b>Editando: {{ $label }}</b>
                    <span id="rrfEditSub">Sin cambios todavía · los campos están habilitados en todas las pestañas</span>
                </div>
            @endif
            <div class="rrf-ok" role="status" id="rrfOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="rrf-ok__t" id="rrfOkText"></span>
                <button type="button" class="sbtn rrf-ok__ver" id="rrfOkVer" hidden>Ver ficha →</button>
                <button type="button" class="sbtn rrf-ok__otro" id="rrfOkOtro" hidden>Crear otra respuesta rápida</button>
            </div>
            <div class="rrf-err" role="alert" id="rrfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="rrf-err__t" id="rrfErrText"></span>
                <button type="button" class="sbtn rrf-err__go" id="rrfErrGo">Ir al error →</button>
                <button type="button" class="sbtn rrf-err__next" id="rrfErrNext" hidden>Siguiente error</button>
            </div>
            @if ($note)
                <p class="rrf-tabnote">{{ $note }}</p>
            @endif

            <form id="rrfForm" class="rrf-form-root {{ $isView ? 'is-view' : 'is-edit' }}" novalidate onsubmit="return false" autocomplete="off">
                {{-- Respuesta: «Botón y mensaje» (principal) y «Dónde aparece» (lateral) --}}
                <div class="rrf-panel" data-sap-tab-panel="respuesta" @if ($activeTab !== 'respuesta') hidden @endif>
                    <div class="rrf-secs">
                        <section class="rrf-sec is-main">
                            <div class="rrf-sec__head"><span class="rrf-sec__t">Botón y mensaje</span></div>
                            <div class="rrf-form">
                                @include('admin.leads-v2.quick-replies.ficha._field', ['k' => 'name', 'l' => 'Texto del botón', 'req' => true, 'full' => true, 'hint' => 'Hasta 60 caracteres. Se ve en el compositor.', 'value' => $name, 'maxlength' => 60])
                                @include('admin.leads-v2.quick-replies.ficha._field', ['k' => 'body', 'l' => 'Mensaje', 'type' => 'area', 'req' => true, 'full' => true, 'hint' => 'Variables: {nombre}, {primer_nombre}, {empresa}, {negocio}', 'value' => (string) $reply->body, 'rows' => 4])
                            </div>
                        </section>
                        <section class="rrf-sec is-side">
                            <div class="rrf-sec__head"><span class="rrf-sec__t">Dónde aparece</span></div>
                            <div class="rrf-form">
                                @include('admin.leads-v2.quick-replies.ficha._field', ['k' => 'chWaApi', 'l' => 'WhatsApp API (Meta)', 'type' => 'switch', 'full' => true, 'value' => in_array('wa_api', $channels, true)])
                                @include('admin.leads-v2.quick-replies.ficha._field', ['k' => 'chWaQr', 'l' => 'WhatsApp QR', 'type' => 'switch', 'full' => true, 'value' => in_array('wa_qr', $channels, true)])
                                @include('admin.leads-v2.quick-replies.ficha._field', ['k' => 'chEmail', 'l' => 'Correo', 'type' => 'switch', 'full' => true, 'value' => in_array('email', $channels, true)])
                                @include('admin.leads-v2.quick-replies.ficha._field', ['k' => 'active', 'l' => 'Estado', 'type' => 'switch', 'full' => true, 'onT' => 'Activa', 'offT' => 'Inactiva', 'value' => (bool) $reply->is_active])
                                @include('admin.leads-v2.quick-replies.ficha._field', ['k' => 'order', 'l' => 'Orden', 'mono' => true, 'inputmode' => 'numeric', 'hint' => 'Vacío = al final (máximo + 10)', 'value' => $reply->sort_order !== null ? (string) $reply->sort_order : ''])
                            </div>
                            <div class="rrf-sec__note" title="En el compositor de WhatsApp se muestran según la cuenta del chat; en el de correo, las del canal Correo.">En el compositor de WhatsApp se muestran según la cuenta del chat; en el de correo, las del canal Correo.</div>
                        </section>
                    </div>
                </div>
            </form>

            {{-- Variables: «Variables disponibles» y «Así se vería» (un lead real como ejemplo) --}}
            <div class="rrf-panel" data-sap-tab-panel="variables" @if ($activeTab !== 'variables') hidden @endif>
                <div class="rrf-secs">
                    <section class="rrf-sec is-main">
                        <div class="rrf-sec__head"><span class="rrf-sec__t">Variables disponibles</span></div>
                        <div class="rrf-kv">
                            @foreach (L::VARS as [$var, $desc])
                                <div class="rrf-kv__row"><span class="rrf-kv__k">{{ $var }}</span><span class="rrf-kv__v">{{ $desc }}</span></div>
                            @endforeach
                        </div>
                    </section>
                    <section class="rrf-sec is-side">
                        <div class="rrf-sec__head"><span class="rrf-sec__t">Así se vería</span></div>
                        @if ($example)
                            <ol class="rrf-list">
                                <li class="rrf-list__row">
                                    <span class="rrf-list__main"><span class="rrf-list__t">{{ $example['title'] }}</span><span class="rrf-list__sub">{{ $example['sub'] !== '' ? $example['sub'] : '—' }}</span></span>
                                    <span class="rrf-list__chip">{{ $example['chip'] }}</span>
                                </li>
                            </ol>
                        @else
                            <div class="rrf-sec__empty">— Todavía no hay leads para el ejemplo: se usan «buen día», «tu empresa» y «tu proyecto».</div>
                        @endif
                    </section>
                </div>
            </div>

            {{-- Historial (propuesta): solo las fechas reales de alta y última edición --}}
            <div class="rrf-panel" data-sap-tab-panel="historial" @if ($activeTab !== 'historial') hidden @endif>
                <div class="rrf-secs">
                    <section class="rrf-sec is-main">
                        <div class="rrf-sec__head"><span class="rrf-sec__t">Cambios</span><span class="rrf-sec__meta">Propuesta: hoy no se registra quién la crea, edita o borra</span></div>
                        @if ($history)
                            <ol class="rrf-tl">
                                @foreach ($history as $h)
                                    <li class="rrf-tl__item">
                                        <span class="rrf-tl__rail"><span class="rrf-tl__dot"></span><span class="rrf-tl__line"></span></span>
                                        <span class="rrf-tl__body">
                                            <span class="rrf-tl__what">{{ $h['what'] }}</span>
                                            <span class="rrf-tl__who">{{ $h['who'] }} · {{ $h['when'] }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <div class="rrf-sec__empty">Sin cambios registrados todavía.</div>
                        @endif
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-sap.page>

@unless ($isCreate)
    @include('admin.leads-v2.quick-replies.partials.delete-dialog')
@endunless

<script>window.LEADS_REPLIES_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/leads-replies-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/leads-replies-ficha.js')) }}"></script>
@endpush
