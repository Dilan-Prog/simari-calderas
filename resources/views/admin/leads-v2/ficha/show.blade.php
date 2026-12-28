@extends('admin.layouts.master')

{{-- Ficha del lead v2 (Ver / Editar / Crear), compartida por la Bandeja de Leads, el Inbox de entrada y el Inbox de
     correo (?inbox=entrada|correo). Porte de VentasCRM-leads-inbox.dc.html (pantallas ficha, editar y crear; mismo
     motor que Pipelines / Clientes v2). Contrato: contratos-leads-embudo-sap.md (agente LIST).
     Lógica (validar, guardar, deshacer, nota, convertir, tarea, vista previa) en public/js/admin/sap/leads-ficha.js. --}}
@php
    use App\Models\Lead;
    use App\Support\LeadsV2\LeadRow;
    use Illuminate\Support\Facades\Route;

    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $isView = $mode === 'ver';
    $editing = ! $isView;
    $id = $lead->id;
    $label = $values['name'] !== '' ? $values['name'] : ($lead->exists ? $lead->display_name : 'Nuevo lead');

    $q = $inbox ? '?inbox=' . $inbox : '';
    $listName = $inbox === Lead::INBOX_CORREO ? 'Inbox de correo' : ($inbox === Lead::INBOX_ENTRADA ? 'Inbox de entrada' : 'Bandeja de Leads');
    $listUrl = $inbox && Route::has('admin.leads-v2.inbox') && \App\Support\SapLeadsUi::inboxEnabled($inbox)
        ? route('admin.leads-v2.inbox', ['box' => $inbox])
        : route('admin.leads-v2.index');
    $showUrl = $id ? LeadRow::showUrl($id) . $q : null;
    $editUrl = $id ? route('admin.leads-v2.edit', $id) . $q : null;
    $createUrl = route('admin.leads-v2.create') . $q;

    $title = $isCreate ? 'Nuevo lead' : ($isEdit ? 'Editar ' . $label : 'Lead ' . $label);
    $breadcrumb = [['label' => 'Ventas y CRM', 'url' => null]];
    if ($inbox) {
        $breadcrumb[] = ['label' => 'Bandeja de Leads', 'url' => route('admin.leads-v2.index')];
    }
    $breadcrumb[] = ['label' => $listName, 'url' => $listUrl];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nuevo', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $label, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $label, 'url' => null];
    }

    $printMenu = [['print', 'Imprimir', 'Ctrl+P']];
    // Botones en gris al final de Crear / Editar (greyTail del diseño): «X: no aplica en Crear|Editar».
    $grey = function (array $ids, string $where) {
        $map = ['create' => ['Crear', 'plus'], 'copy' => ['Copiar', 'copy'], 'delete' => ['Eliminar', 'trash'],
            'export' => ['Exportar', 'export'], 'import' => ['Importar', 'import'], 'print' => ['Imprimir', 'printer']];
        $out = [];
        foreach ($ids as $gid) {
            $out[] = ['id' => 'x-' . $gid, 'label' => $map[$gid][0], 'icon' => $map[$gid][1], 'group' => 4, 'enabled' => false,
                'tooltip' => $map[$gid][0] . ': no aplica en ' . $where];
        }

        return $out;
    };
    if ($isCreate) {
        // Pantalla «crear» del diseño: Atrás · Guardar · Guardar y crear otro · Cancelar · Deshacer · Rehacer · (gris) Copiar,
        // Eliminar, Exportar, Importar, Imprimir.
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de ' . $listName],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'primary' => true, 'tooltip' => 'Guardar lead (revisa todas las pestañas)'],
            ['id' => 'save-new', 'label' => 'Guardar y crear otro', 'icon' => 'plus', 'group' => 2, 'shortcut' => 'Ctrl+Shift+S', 'tooltip' => 'Guarda y deja un formulario limpio para el siguiente'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'x', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: salir sin guardar'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
        ], $grey(['copy', 'delete', 'export', 'import', 'print'], 'Crear'));
    } elseif ($isEdit) {
        // Pantalla «editar» del diseño: Atrás (a la ficha) · Guardar · Cancelar · Deshacer · Rehacer · (gris) Crear, Copiar,
        // Eliminar, Exportar, Imprimir.
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'href' => $showUrl, 'tooltip' => 'Atrás: regresa a la ficha'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'primary' => true, 'permission' => ['leads-inbox', 'edit'], 'tooltip' => 'Guardar cambios (revisa todas las pestañas)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'x', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
        ], $grey(['create', 'copy', 'delete', 'export', 'print'], 'Editar'));
    } else {
        // Ficha en modo ver (barra completa del diseño; Exportar no aplica e Imprimir va en «Más»).
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de ' . $listName],
            ['id' => 'create', 'label' => 'Nuevo lead', 'icon' => 'plus', 'group' => 2, 'href' => $createUrl, 'permission' => ['leads-inbox', 'create'], 'shortcut' => 'Ctrl+N', 'tooltip' => 'Registrar lead manual'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $showUrl, 'tooltip' => 'Modo ver'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $editUrl, 'permission' => ['leads-inbox', 'edit'], 'shortcut' => 'Ctrl+E', 'tooltip' => 'Editar · Ctrl+E'],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'group' => 2, 'permission' => ['leads-inbox', 'create'], 'shortcut' => 'Ctrl+D', 'tooltip' => 'Copiar / duplicar'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => ['leads-inbox', 'edit'], 'enabled' => false, 'tooltip' => 'Guardar: cambia a Editar'],
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'x', 'group' => 2, 'shortcut' => 'Ctrl+Shift+Z', 'enabled' => false, 'permission' => ['leads-inbox', 'edit'], 'tooltip' => 'Descartar cambios: regresa al último guardado'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false, 'tooltip' => 'Deshacer la última edición'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false, 'tooltip' => 'Rehacer'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'danger' => true, 'permission' => ['leads-inbox', 'edit'], 'shortcut' => 'Supr', 'tooltip' => 'Eliminar (pide confirmación)'],
            ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 5, 'href' => $listUrl, 'shortcut' => 'Ctrl+F', 'tooltip' => 'Buscar en ' . mb_strtolower($listName)],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
            ['id' => 'more', 'label' => 'Más', 'icon' => 'more', 'group' => 5, 'menu' => $printMenu, 'tooltip' => 'Más acciones: Imprimir'],
            ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'external', 'group' => 6, 'shortcut' => 'Ctrl+Shift+P', 'tooltip' => 'Vista previa en el sitio'],
            ['id' => 'flow', 'label' => 'Flujo de documentos', 'icon' => 'flow', 'group' => 6, 'enabled' => false, 'shortcut' => 'Ctrl+Shift+F', 'tooltip' => 'Flujo de documentos: no aplica en ' . $listName . ' (es para cotizaciones, requisiciones…)'],
        ];
    }


    $statusMsg = $isCreate ? 'Nuevo lead: llena los campos obligatorios (*) y guarda'
        : ($isEdit ? 'Editando: ' . $label : 'Ficha en modo ver: ' . $label);
    if ($copyOf) {
        $statusMsg = 'Copia de «' . $copyOf->display_name . '»: captura teléfono o correo y guarda';
    }

    $statusOpts = Lead::STATUSES;
    $ownerOpts = ['' => 'Sin asignar'] + $owners;
    $closed = (bool) $values['closed'];

    $config = [
        'mode' => $mode,
        'id' => $id,
        'inbox' => $inbox,
        'values' => $values,
        'owners' => $owners,
        'statuses' => Lead::STATUSES,
        'statusTones' => LeadRow::STATUS_TONES,
        'tones' => LeadRow::TONES,
        'sources' => $sources,
        'tabNames' => array_map(fn ($t) => $t[0], $tabs),
        'listName' => $listName,
        'storeUrl' => route('admin.leads-v2.store') . $q,
        'updateUrl' => $id ? route('admin.leads-v2.update', $id) . $q : null,
        'noteUrl' => $id ? route('admin.leads-v2.note', $id) : null,
        'convertUrl' => $id ? route('admin.leads-v2.convert', $id) : null,
        'taskUrl' => $id && $canTask ? route('admin.leads-inbox.task.store', $id) : null,
        'me' => auth()->id(),
        'showUrl' => $showUrl,
        'editUrl' => $editUrl,
        'listUrl' => $listUrl,
        'createUrl' => $createUrl,
        'copyUrl' => $id ? route('admin.leads-v2.create', array_filter(['copiar' => $id, 'inbox' => $inbox])) : null,
        'preview' => [
            'last' => $row ? ($row['last'] ?: '') : 'ahora',
        ],
        'openPreview' => request('vista') === 'previa',
        'hasDeal' => (bool) $deal,
        'canEdit' => $canEdit,
        'canCreate' => $canCreate,
    ];
@endphp

@section('title', $title . ' · ' . $listName)

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/leads-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/leads-ficha.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" :module="'Ventas y CRM › ' . $listName"
            :back="$isEdit ? $showUrl : $listUrl" :up="$listUrl" :status="$statusMsg" status-tone="info"
            :classic-url="route('admin.leads-inbox.index', $id ? ['lead' => $id] : [])" find-scope="campos del lead">
    <x-slot:header>
        @include('admin.leads-v2.ficha._header')
    </x-slot:header>

    <div class="lvf" id="lvfRoot" data-mode="{{ $mode }}">
        <div class="lvf-main">
            @if ($isEdit)
                <div class="lvf-band" role="status" id="lvfEditBand">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4"></path></svg>
                    <b>Editando: {{ $label }}</b>
                    <span id="lvfEditSub">Sin cambios todavía · los campos están habilitados en todas las pestañas</span>
                </div>
            @endif
            <div class="lvf-ok" role="status" id="lvfOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="lvf-ok__t" id="lvfOkText"></span>
                <button type="button" class="sbtn lvf-ok__ver" id="lvfOkVer" hidden>Ver ficha →</button>
                <button type="button" class="sbtn lvf-ok__otro" id="lvfOkOtro" hidden>Crear otro lead</button>
            </div>
            <div class="lvf-err" role="alert" id="lvfErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="lvf-err__t" id="lvfErrText"></span>
                <button type="button" class="sbtn lvf-err__go" id="lvfErrGo">Ir al error →</button>
                <button type="button" class="sbtn lvf-err__next" id="lvfErrNext" hidden>Siguiente error</button>
            </div>

            <form id="lvfForm" class="lvf-form-root {{ $isView ? 'is-view' : 'is-edit' }}" novalidate onsubmit="return false" autocomplete="off">
                {{-- Conversación: «Bitácora» (principal) y «Nota interna» (lateral) --}}
                <div class="lvf-panel" data-sap-tab-panel="conversacion" @if ($activeTab !== 'conversacion') hidden @endif>
                    <div class="lvf-secs">
                        <section class="lvf-sec is-main">
                            <div class="lvf-sec__head"><span class="lvf-sec__t">Bitácora</span><span class="lvf-sec__meta">WhatsApp, correo, llamadas y notas</span></div>
                            @if ($timeline)
                                <ol class="lvf-tl" id="lvfTimeline">
                                    @foreach ($timeline as $h)
                                        <li class="lvf-tl__item">
                                            <span class="lvf-tl__rail"><span class="lvf-tl__dot"></span>@if (! $loop->last)<span class="lvf-tl__line"></span>@endif</span>
                                            <span class="lvf-tl__body">
                                                <span class="lvf-tl__what">{{ $h['what'] }}</span>
                                                <span class="lvf-tl__who">{{ $h['when'] }} · {{ $h['who'] }}</span>
                                            </span>
                                        </li>
                                    @endforeach
                                </ol>
                            @else
                                <div class="lvf-sec__empty" id="lvfTimelineEmpty">{{ $isCreate ? 'La bitácora empieza cuando guardas el lead.' : 'Sin mensajes ni notas todavía.' }}</div>
                            @endif
                        </section>
                        <section class="lvf-sec is-side">
                            <div class="lvf-sec__head"><span class="lvf-sec__t">Nota interna</span></div>
                            <div class="lvf-form">
                                @if ($isView && $canCreate && $id)
                                    {{-- En modo ver la nota se agrega directo (POST /nota), sin pasar a Editar. --}}
                                    <label class="lvf-f is-full" data-field="quicknote">
                                        <span class="lvf-f__l"><span class="lvf-f__lt">Nota para el equipo (el cliente no la ve)</span></span>
                                        <span class="lvf-f__wrap"><textarea id="fld-quicknote" class="fld lvf-in lvf-area" rows="4"></textarea></span>
                                        <span class="lvf-f__msg" id="msg-quicknote" hidden></span>
                                    </label>
                                    <div class="lvf-f is-full"><button type="button" class="sbtn" id="lvfAddNote">Agregar nota</button></div>
                                @else
                                    @include('admin.leads-v2.ficha._field', ['k' => 'note', 'l' => 'Nota para el equipo (el cliente no la ve)', 'type' => 'area', 'full' => true, 'value' => ''])
                                @endif
                                @include('admin.leads-v2.ficha._field', ['k' => 'closed', 'l' => 'Conversación', 'type' => 'switch', 'full' => true, 'onT' => 'Cerrada · sale de la bandeja', 'offT' => 'Abierta', 'value' => $closed])
                            </div>
                            <p class="lvf-sec__note">Cerrar no cambia la etapa ni el responsable; vuelve sola si el cliente escribe.</p>
                        </section>
                    </div>
                </div>

                {{-- Contacto: «Editar contacto» y «Coincidencias» --}}
                <div class="lvf-panel" data-sap-tab-panel="contacto" @if ($activeTab !== 'contacto') hidden @endif>
                    <div class="lvf-secs">
                        <section class="lvf-sec is-main">
                            <div class="lvf-sec__head"><span class="lvf-sec__t">Editar contacto</span></div>
                            <div class="lvf-form">
                                @include('admin.leads-v2.ficha._field', ['k' => 'name', 'l' => 'Nombre', 'req' => true, 'value' => $values['name']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'position', 'l' => 'Cargo', 'hint' => 'Ej. Compras, Gerente de mantenimiento', 'value' => $values['position']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'company', 'l' => 'Empresa', 'value' => $values['company']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'phone', 'l' => 'Teléfono', 'hint' => 'Sin lada se asume México (+52)', 'value' => $values['phone'], 'mono' => true, 'inputmode' => 'tel'])
                                @include('admin.leads-v2.ficha._field', ['k' => 'wa', 'l' => 'WhatsApp', 'hint' => 'Vacío = el mismo que el teléfono', 'value' => $values['wa'], 'mono' => true, 'inputmode' => 'tel'])
                                @include('admin.leads-v2.ficha._field', ['k' => 'email', 'l' => 'Correo', 'value' => $values['email'], 'inputmode' => 'email'])
                                @include('admin.leads-v2.ficha._field', ['k' => 'web', 'l' => 'Sitio web', 'full' => true, 'value' => $values['web']])
                            </div>
                        </section>
                        <section class="lvf-sec is-side">
                            <div class="lvf-sec__head"><span class="lvf-sec__t">Coincidencias</span></div>
                            @php $matchCount = collect($matches)->sum(fn ($g) => count($g)); @endphp
                            @if ($matchCount)
                                <ul class="lvf-list">
                                    @foreach ($matches as $group => $items)
                                        @foreach ($items as $m)
                                            <li class="lvf-list__row">
                                                <span class="lvf-list__main">
                                                    <span class="lvf-list__t">@if (! empty($m['url']))<a href="{{ $m['url'] }}" class="lvf-sec__link" style="margin-left:0">{{ $m['title'] }}</a>@else{{ $m['title'] }}@endif</span>
                                                    <span class="lvf-list__sub">{{ $group }}@if (! empty($m['subtitle'])) · {{ $m['subtitle'] }}@endif</span>
                                                </span>
                                                {{-- Chip del diseño: «Cliente» (verde) o «Lead» (gris) --}}
                                                @php $mc = ($m['type'] ?? '') === 'cliente' ? ['Cliente', 'ok'] : (($m['type'] ?? '') === 'lead' ? ['Lead', 'neu'] : null); @endphp
                                                @if ($mc)
                                                    @php $mt = LeadRow::TONES[$mc[1]]; @endphp
                                                    <span class="lvf-list__chip" style="color: {{ $mt[0] }}; background: {{ $mt[1] }};">{{ $mc[0] }}</span>
                                                @endif
                                                @if (! empty($m['linked']))
                                                    <span class="lvf-list__right" style="margin-left: auto; font-size: 12px; font-weight: 700; color: #15803d;">Ligado</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    @endforeach
                                </ul>
                            @else
                                <div class="lvf-sec__empty">{{ $isCreate ? 'Se buscan al guardar el lead.' : 'Sin coincidencias.' }}</div>
                            @endif
                            <p class="lvf-sec__note">Busca en clientes, leads y proveedores por teléfono y correo.</p>
                        </section>
                    </div>
                </div>

                {{-- Lead: «Lead» (Estado, Responsable, Origen) y «De dónde viene» (canal, que se puede corregir, y anuncio, solo lectura) --}}
                <div class="lvf-panel" data-sap-tab-panel="lead" @if ($activeTab !== 'lead') hidden @endif>
                    <div class="lvf-secs">
                        <section class="lvf-sec is-main">
                            <div class="lvf-sec__head"><span class="lvf-sec__t">Lead</span></div>
                            <div class="lvf-form">
                                @include('admin.leads-v2.ficha._field', ['k' => 'status', 'l' => 'Estado', 'type' => 'select', 'value' => $values['status'], 'options' => $statusOpts])
                                @include('admin.leads-v2.ficha._field', ['k' => 'owner', 'l' => 'Responsable', 'type' => 'select', 'value' => $values['owner'], 'options' => $ownerOpts])
                                @include('admin.leads-v2.ficha._field', ['k' => 'src', 'l' => 'Origen', 'type' => 'select', 'value' => $values['src'], 'options' => $sources, 'ro' => ! $isCreate && $values['src'] === 'correo'])
                            </div>
                        </section>
                        <div class="lvf-sec lvf-sec--stack is-side">
                        @include('admin.audiences-v2.partials.contact-card', ['type' => 'lead', 'id' => $id, 'p' => 'lvf'])
                        <section class="lvf-sec">
                            <div class="lvf-sec__head"><span class="lvf-sec__t">De dónde viene</span></div>
                            <div class="lvf-form">
                                @include('admin.leads-v2.ficha._field', ['k' => 'channel', 'l' => 'Llegó por', 'type' => 'select', 'value' => $values['channel'], 'options' => ['' => 'Sin dato'] + \App\Support\TrafficChannel::all(), 'ro' => ! \App\Models\AdVisit::supportsChannel(), 'hint' => $attribution['channelManual'] ? 'corregido a mano' : null])
                                @include('admin.leads-v2.ficha._field', ['k' => 'channelFirst', 'l' => 'Primera visita por', 'type' => 'ro', 'ro' => true, 'value' => $attribution['channelFirst']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'channelFrom', 'l' => 'Sitio y página de entrada', 'type' => 'ro', 'ro' => true, 'full' => true, 'value' => $attribution['channelFrom']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'utmSrc', 'l' => 'Fuente / medio', 'type' => 'ro', 'ro' => true, 'value' => $attribution['utmSrc']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'camp', 'l' => 'Campaña', 'type' => 'ro', 'ro' => true, 'full' => true, 'value' => $attribution['camp']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'term', 'l' => 'Palabra clave', 'type' => 'ro', 'ro' => true, 'full' => true, 'value' => $attribution['term']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'gclid', 'l' => 'GCLID capturado', 'type' => 'ro', 'ro' => true, 'full' => true, 'mono' => true, 'value' => $attribution['gclid']])
                                @include('admin.leads-v2.ficha._field', ['k' => 'clickIds', 'l' => 'Clic de otras redes', 'type' => 'ro', 'ro' => true, 'full' => true, 'mono' => true, 'value' => $attribution['clickIds']])
                            </div>
                            <p class="lvf-sec__note">«Sin dato»: no se sabe cómo llegó; puedes elegirlo tú con Editar y el sistema ya no lo cambia. La campaña y el GCLID se usan para enviar conversiones a Google Ads.</p>
                        </section>
                        </div>
                    </div>
                </div>
            </form>

            {{-- Negocio: «Negocio» (kv) y «Cotizaciones» (tabla) --}}
            <div class="lvf-panel" data-sap-tab-panel="negocio" @if ($activeTab !== 'negocio') hidden @endif>
                <div class="lvf-secs">
                    <section class="lvf-sec is-main">
                        <div class="lvf-sec__head"><span class="lvf-sec__t">Negocio</span>
                            @if ($deal && Route::has('admin.deals.show'))<a class="lvf-sec__link" href="{{ route('admin.deals.show', $deal->id) }}">Abrir negocio →</a>@endif
                        </div>
                        @if ($deal)
                            <div class="lvf-kv">
                                <div class="lvf-kv__row"><span class="lvf-kv__k">Folio</span><span class="lvf-kv__v is-mono">{{ $deal->folio ?: '—' }}</span></div>
                                <div class="lvf-kv__row"><span class="lvf-kv__k">Negocio</span><span class="lvf-kv__v">{{ $deal->name ?: '—' }}</span></div>
                                <div class="lvf-kv__row"><span class="lvf-kv__k">Etapa</span><span class="lvf-kv__v">{{ $deal->stage->name ?? '—' }}</span></div>
                                <div class="lvf-kv__row"><span class="lvf-kv__k">Monto</span><span class="lvf-kv__v is-mono" style="color:#15803d">{{ $deal->amount !== null ? '$' . number_format((float) $deal->amount, 2) : '—' }}</span></div>
                            </div>
                        @else
                            <div class="lvf-sec__empty">Sin negocio · usa «Convertir a negocio»
                                @if ($isView && $canEdit && $id)
                                    <button type="button" class="sbtn" id="lvfConvert" style="margin-left:8px">Convertir a negocio</button>
                                @endif
                            </div>
                        @endif
                    </section>
                    <section class="lvf-sec lvf-sec--tables is-side">
                        <x-sap.mini-table :table="$quotes" />
                        @if (! count($quotes['rows']))
                            <p class="lvf-mt-note">{{ $isCreate ? 'Guarda el lead para ver sus cotizaciones.' : 'Este contacto no tiene cotizaciones.' }}</p>
                        @endif
                    </section>
                </div>
            </div>

            {{-- Notas guardadas --}}
            <div class="lvf-panel" data-sap-tab-panel="notas" @if ($activeTab !== 'notas') hidden @endif>
                <div class="lvf-secs">
                    <section class="lvf-sec is-main">
                        <div class="lvf-sec__head"><span class="lvf-sec__t">Notas guardadas</span>@if ($notes)<span class="lvf-sec__meta">{{ count($notes) }} en total</span>@endif</div>
                        <ul class="lvf-list" id="lvfNotes" @if (! $notes) hidden @endif>
                            @foreach ($notes as $n)
                                <li class="lvf-list__row"><span class="lvf-list__main"><span class="lvf-list__t">{{ $n['t'] }}</span><span class="lvf-list__sub">{{ $n['sub'] }}</span></span></li>
                            @endforeach
                        </ul>
                        <div class="lvf-sec__empty" id="lvfNotesEmpty" @if ($notes) hidden @endif>Aún no hay notas.</div>
                    </section>
                </div>
            </div>

            {{-- Tareas --}}
            <div class="lvf-panel" data-sap-tab-panel="tareas" @if ($activeTab !== 'tareas') hidden @endif>
                <div class="lvf-secs">
                    <section class="lvf-sec is-main">
                        <div class="lvf-sec__head"><span class="lvf-sec__t">Tareas</span>
                            @if ($canTask && $id)<button type="button" class="lvf-sec__link" id="lvfAddTask" style="background:none;border:0;cursor:pointer">+ Crear tarea</button>@endif
                        </div>
                        @if ($tasks)
                            <ul class="lvf-list">
                                @foreach ($tasks as $t)
                                    @php $tt = LeadRow::TONES[$t['chip'][1]] ?? LeadRow::TONES['neu']; @endphp
                                    <li class="lvf-list__row">
                                        <span class="lvf-list__main">
                                            <span class="lvf-list__t">@if ($t['url'])<a href="{{ $t['url'] }}" class="lvf-sec__link" style="margin-left:0">{{ $t['t'] }}</a>@else{{ $t['t'] }}@endif</span>
                                            <span class="lvf-list__sub">{{ $t['sub'] }}</span>
                                        </span>
                                        <span class="lvf-list__chip" style="color: {{ $tt[0] }}; background: {{ $tt[1] }};">{{ $t['chip'][0] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <div class="lvf-sec__empty">{{ $isCreate ? 'Guarda el lead para agregarle tareas.' : 'Sin tareas.' }}</div>
                        @endif
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-sap.page>

@unless ($isCreate)
    @include('admin.leads-v2.partials.delete-dialog', ['inbox' => $inbox])
@endunless

<script>window.SAP_TABLE_EXPORT_URL = @json(Route::has('admin.sap.table-export') ? route('admin.sap.table-export') : null) || undefined;</script>
<script>window.LEADS_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/leads-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/leads-ficha.js')) }}"></script>
@endpush
