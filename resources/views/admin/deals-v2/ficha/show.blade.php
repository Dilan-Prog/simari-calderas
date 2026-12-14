@extends('admin.layouts.master')

{{-- Negocios v2 · Ficha (Ver / Crear / Editar). Porte literal de VentasCRM-deals.dc.html, pantallas crear y editar
     (y la ficha en modo ver del mismo motor). Contrato: side-session-notes/contratos-negocios-pipelines-sap.md. --}}
@php
    use Illuminate\Support\Facades\Route as R;

    $isCreate = $mode === 'crear';
    $isView = $mode === 'ver';
    $isEdit = $mode === 'editar';
    $did = $deal->id;
    $label = $deal->folio . ' · ' . $deal->name;

    $indexUrl = R::has('admin.deals-v2.index') ? route('admin.deals-v2.index') : route('admin.deals.index');
    $showUrl = $did ? route('admin.deals-v2.show', $did) : null;
    $editUrl = $did ? route('admin.deals-v2.edit', $did) : null;
    $createUrl = route('admin.deals-v2.create', array_filter(['pipeline_id' => $deal->pipeline_id]));
    $quoteUrl = $did ? route('admin.quotes.create', ['deal_id' => $did]) : null;
    $copyUrl = $did ? route('admin.deals-v2.create', ['copiar' => $did]) : null;
    $previewUrl = $did && R::has('admin.deals-v2.index') ? route('admin.deals-v2.index', array_filter(['pipeline_id' => $deal->pipeline_id, 'deal' => $did])) : null;
    $copyOf = $copyOf ?? null;

    $title = $isCreate ? 'Nuevo negocio' : $deal->name;
    $breadcrumb = [
        ['label' => 'Ventas y CRM', 'url' => null],
        ['label' => 'Negocios', 'url' => $indexUrl],
    ];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nuevo', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $label, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $label, 'url' => null];
    }

    $grey = function (array $ids, string $where, int $group) {
        $map = ['create' => ['Crear', 'plus'], 'edit' => ['Editar', 'pencil'], 'copy' => ['Copiar', 'copy'], 'delete' => ['Eliminar', 'trash'],
            'export' => ['Exportar', 'export'], 'import' => ['Importar', 'import'], 'print' => ['Imprimir', 'printer']];
        $out = [];
        foreach ($ids as $id) {
            $out[] = ['id' => 'x-' . $id, 'label' => $map[$id][0], 'icon' => $map[$id][1], 'group' => $group, 'enabled' => false,
                'tooltip' => $map[$id][0] . ': no aplica en ' . $where, 'danger' => $id === 'delete'];
        }

        return $out;
    };

    if ($isCreate) {
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa al listado de Negocios'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Guardar negocio (revisa todas las pestañas) (Ctrl+S)'],
            ['id' => 'save-new', 'label' => 'Guardar y crear otro', 'icon' => 'plus', 'shortcut' => 'Ctrl+Shift+S', 'group' => 2, 'tooltip' => 'Guarda y deja un formulario limpio para el siguiente (Ctrl+Shift+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false, 'tooltip' => 'Deshacer la última edición (Ctrl+Z)'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false, 'tooltip' => 'Rehacer (Ctrl+Y)'],
        ], $grey(['copy', 'delete', 'export', 'import', 'print'], 'Crear', 4));
    } elseif ($isEdit) {
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $showUrl, 'tooltip' => 'Atrás: regresa a la ficha'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Guardar cambios (revisa todas las pestañas) (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha (Esc)'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false, 'tooltip' => 'Deshacer la última edición (Ctrl+Z)'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false, 'tooltip' => 'Rehacer (Ctrl+Y)'],
        ], $grey(['create', 'copy', 'delete', 'export', 'print'], 'Editar', 4));
    } else {
        $closed = in_array($deal->status, ['won', 'lost'], true);
        $closedTip = 'El negocio ya está cerrado; cambia el Estado desde Editar';
        // Orden de la barra de la ficha en modo ver del diseño (VentasCRM-deals): Atrás | Crear · Ver|Editar · Copiar ·
        // Guardar · Descartar | Deshacer · Rehacer | (acciones del negocio) | Eliminar | Buscar · Actualizar · Más |
        // Vista previa · Flujo de documentos. En la ficha, Exportar e Imprimir van dentro de «Más».
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa al listado de Negocios'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'shortcut' => 'Ctrl+N', 'group' => 2, 'href' => $createUrl, 'tooltip' => 'Nuevo negocio (Ctrl+N)', 'permission' => ['deals', 'create']],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'pencil', 'shortcut' => 'Ctrl+E', 'group' => 2, 'href' => $editUrl, 'tooltip' => 'Editar · Ctrl+E', 'permission' => ['deals', 'edit']],
            ['id' => 'copy', 'label' => 'Copiar', 'icon' => 'copy', 'iconOnly' => true, 'shortcut' => 'Ctrl+D', 'group' => 2, 'href' => $copyUrl, 'tooltip' => 'Copiar / duplicar (Ctrl+D)', 'permission' => ['deals', 'create']],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'iconOnly' => true, 'shortcut' => 'Ctrl+S', 'group' => 2, 'enabled' => false, 'tooltip' => 'Guardar: cambia a Editar', 'permission' => ['deals', 'edit']],
            ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'discard', 'iconOnly' => true, 'shortcut' => 'Ctrl+Shift+Z', 'group' => 2, 'enabled' => false, 'tooltip' => 'Descartar cambios: regresa al último guardado', 'permission' => ['deals', 'edit']],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false, 'tooltip' => 'Deshacer la última edición (Ctrl+Z)'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false, 'tooltip' => 'Rehacer (Ctrl+Y)'],
            ['id' => 'quote', 'label' => 'Crear cotización', 'icon' => 'file', 'group' => 4, 'href' => $quoteUrl, 'enabled' => ! $closed,
                'tooltip' => $closed ? 'Crear cotización: el negocio está cerrado' : 'Nueva cotización con este negocio ligado; al guardarla, su total pasa a ser el monto del negocio'],
            ['id' => 'task', 'label' => 'Agendar tarea', 'icon' => 'okc', 'group' => 4, 'tooltip' => 'Agendar una tarea ligada a este negocio', 'permission' => ['deals', 'edit']],
            ['id' => 'won', 'label' => 'Ganado', 'icon' => 'check', 'group' => 4, 'enabled' => ! $closed, 'tooltip' => $closed ? $closedTip : 'Marcar como ganado', 'permission' => ['deals', 'edit']],
            ['id' => 'lost', 'label' => 'Perdido', 'icon' => 'x', 'group' => 4, 'enabled' => ! $closed, 'tooltip' => $closed ? $closedTip : 'Marcar como perdido (pide el motivo)', 'permission' => ['deals', 'edit']],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 5, 'danger' => true, 'tooltip' => 'Eliminar (pide confirmación)', 'permission' => ['deals', 'delete']],
            ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'iconOnly' => true, 'group' => 6, 'href' => $indexUrl, 'tooltip' => 'Buscar en negocios: regresa al listado'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 6, 'tooltip' => 'Actualizar datos (F5)'],
            ['id' => 'more', 'label' => 'Más', 'icon' => 'more', 'group' => 6, 'tooltip' => 'Más acciones: Exportar, Imprimir', 'menu' => [
                ['export-xlsx', 'Exportar a Excel (.xlsx)', ''],
                ['export-csv', 'Exportar a CSV', ''],
                ['print', 'Imprimir', 'Ctrl+P'],
            ]],
            ['id' => 'preview', 'label' => 'Vista previa', 'icon' => 'view', 'iconOnly' => true, 'shortcut' => 'Ctrl+Shift+P', 'group' => 7, 'href' => $previewUrl, 'tooltip' => 'Vista previa: la tarjeta del negocio en el Kanban (Ctrl+Shift+P)'],
            ['id' => 'flow', 'label' => 'Flujo de documentos', 'icon' => 'flow', 'shortcut' => 'Ctrl+Shift+F', 'group' => 7, 'enabled' => false, 'iconOnly' => true,
                'tooltip' => 'Flujo de documentos: no aplica en Negocios (es para cotizaciones, requisiciones…)'],
        ];
    }

    $counts = ['cotizaciones' => count($quoteRows), 'contactos' => count($contactRows), 'tareas' => $openTasks];
    $tabDefs = [];
    foreach ($tabs as $key => $tlabel) {
        $n = $counts[$key] ?? 0;
        $tabDefs[] = ['key' => $key, 'label' => $tlabel, 'badge' => (! $isCreate && $n) ? ['type' => 'count', 'value' => $n] : null];
    }

    $classic = $isCreate ? route('admin.deals.create') : ($isEdit ? route('admin.deals.edit', $did) : route('admin.deals.show', $did));
    $stageRows = $deal->pipeline_id ? \App\Models\PipelineStage::where('pipeline_id', $deal->pipeline_id)->orderBy('order')->get()
        ->map(fn ($s) => ['id' => $s->id, 'label' => \App\Http\Controllers\Backend\DealsV2\ValueHelpController::stageLabel($s), 'name' => $s->name,
            'prob' => (int) $s->probability, 'kind' => \App\Http\Controllers\Backend\DealsV2\ValueHelpController::stageKind($s)])->values() : collect();

    $config = [
        'mode' => $mode,
        'dealId' => $did,
        'folio' => $deal->folio,
        'name' => $deal->name,
        'amount' => (float) $deal->amount,
        'status' => $deal->status ?: 'open',
        'saveUrl' => $isCreate ? route('admin.deals-v2.store') : ($did ? route('admin.deals-v2.update', $did) : null),
        'showUrl' => $showUrl,
        'editUrl' => $editUrl,
        'indexUrl' => $indexUrl,
        'createUrl' => $createUrl,
        'quoteUrl' => $quoteUrl,
        'f4Url' => url('/admin/negocios-v2/f4/__ENTITY__'),
        'taskToggleUrl' => url('/admin/negocios-v2/tareas/__ID__/completar'),
        'updatedAt' => $deal->updated_at?->toIso8601String(),
        'stages' => $stageRows,
        'customerLabel' => $customerLabel,
        'counts' => $counts,
        'tabs' => $tabs,
        'canEdit' => $canEdit,
        'copyOf' => $copyOf ? $copyOf->folio . ' · ' . $copyOf->name : null,
    ];
    $f = fn ($k, $d = null) => old($k, $deal->{$k} ?? $d);
@endphp

@section('title', $title . ' · Negocios')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-minitable.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-minitable.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/deals-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/deals-ficha.css')) }}">
    @if (! $isCreate && file_exists(public_path('css/admin/sap/deals-list.css')))
        <link rel="stylesheet" href="{{ asset('css/admin/sap/deals-list.css') }}?v={{ @filemtime(public_path('css/admin/sap/deals-list.css')) }}">
    @endif
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ventas y CRM › Negocios"
            :back="$isEdit ? $showUrl : $indexUrl" :up="$indexUrl" :classic-url="$classic" find-scope="campos del negocio">
    <x-slot:header>
        @include('admin.deals-v2.ficha._header')
    </x-slot:header>

    <div class="dv2f" id="dv2fRoot" data-mode="{{ $mode }}">
        @if ($isEdit)
            <div class="dv2f-band" role="status" id="dv2fEditBand">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4"></path></svg>
                <b>Editando: {{ $label }}</b>
                <span id="dv2fEditSub">Sin cambios todavía · los campos están habilitados en todas las pestañas</span>
            </div>
        @endif
        <div class="dv2f-ok" role="status" id="dv2fOk" hidden>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
            <span class="dv2f-ok__t" id="dv2fOkText"></span>
            <a class="dv2f-ok__pri" id="dv2fOkVer" href="#" hidden>Ver ficha →</a>
            <a class="dv2f-ok__sec" id="dv2fOkOther" href="{{ $createUrl }}" hidden>Crear otro negocio</a>
        </div>
        <div class="dv2f-err" role="alert" id="dv2fErr" hidden>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
            <span class="dv2f-err__t" id="dv2fErrText"></span>
            <button type="button" class="dv2f-err__pri" id="dv2fErrGo">Ir al error →</button>
            <button type="button" class="dv2f-err__sec" id="dv2fErrNext" hidden>Siguiente error</button>
            <button type="button" class="dv2f-err__sec" id="dv2fErrReload" hidden>Recargar la ficha</button>
        </div>

        <form id="dv2fForm" class="dv2f-form" novalidate onsubmit="return false" autocomplete="off">
            @csrf
            @if ($isEdit)
                <input type="hidden" name="expected_updated_at" value="{{ $config['updatedAt'] }}">
            @endif
            @if ($deal->lead_id)
                <input type="hidden" name="lead_id" value="{{ $deal->lead_id }}">
            @endif

            {{-- ===== Detalle ===== --}}
            <div class="dv2f-secs" data-sap-tab-panel="detalle">
                <section class="dv2f-sec dv2f-sec--main">
                    <div class="dv2f-sec__h"><span class="dv2f-sec__t">Datos del negocio</span></div>
                    <div class="dv2f-grid">
                        @include('admin.deals-v2.ficha._field', ['fid' => 'name', 'name' => 'name', 'label' => 'Nombre del negocio', 'req' => true, 'full' => true, 'tab' => 'detalle', 'value' => $f('name')])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'pipe', 'name' => 'pipeline_id', 'label' => 'Pipeline', 'type' => 'f4', 'req' => true, 'tab' => 'detalle', 'entity' => 'pipelines',
                            'value' => $deal->pipeline_id, 'display' => $pipelineName, 'placeholder' => 'Selecciona un pipeline'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'stage', 'name' => 'pipeline_stage_id', 'label' => 'Etapa', 'type' => 'f4', 'tab' => 'detalle', 'entity' => 'stages',
                            'value' => $deal->pipeline_stage_id, 'display' => $stageLabel, 'params' => ['pipeline_id' => $deal->pipeline_id], 'hint' => 'Para mover con historial, usa el Kanban', 'placeholder' => 'Elegir…'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'amount', 'name' => 'amount', 'label' => 'Monto', 'tab' => 'detalle', 'value' => $amountInput, 'inputmode' => 'decimal'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'cur', 'name' => 'currency', 'label' => 'Moneda', 'type' => 'f4', 'tab' => 'detalle', 'entity' => 'currencies',
                            'value' => $deal->currency ?: 'MXN', 'display' => $deal->currency ?: 'MXN', 'placeholder' => 'Elegir…'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'close', 'name' => 'expected_close_date', 'label' => 'Fecha estimada de cierre', 'type' => 'date', 'tab' => 'detalle',
                            'value' => $deal->expected_close_date?->toDateString(), 'display' => $deal->expected_close_date ? $closeLabel : ''])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'owner', 'name' => 'owner_id', 'label' => 'Responsable', 'type' => 'f4', 'tab' => 'detalle', 'entity' => 'owners',
                            'value' => $deal->owner_id, 'display' => $ownerName ?: ($isView ? 'Sin asignar' : null), 'placeholder' => 'Sin asignar', 'clearLabel' => 'Sin asignar'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'origin', 'name' => 'source', 'label' => 'Origen', 'tab' => 'detalle', 'value' => $f('source'), 'hint' => 'Ej. Referencia, Sitio web, Llamada…'])
                    </div>
                </section>
                <section class="dv2f-sec dv2f-sec--side">
                    <div class="dv2f-sec__h"><span class="dv2f-sec__t">Estado</span></div>
                    <div class="dv2f-grid">
                        @include('admin.deals-v2.ficha._field', ['fid' => 'est', 'name' => 'status', 'label' => 'Estado', 'type' => 'f4', 'full' => true, 'tab' => 'detalle', 'entity' => 'statuses',
                            'value' => $deal->status ?: 'open', 'display' => ['open' => 'Abierto', 'won' => 'Ganado', 'lost' => 'Perdido'][$deal->status ?: 'open'] ?? 'Abierto', 'placeholder' => 'Elegir…'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'lost', 'name' => 'lost_reason', 'label' => 'Motivo de pérdida', 'type' => 'f4', 'full' => true, 'tab' => 'detalle', 'entity' => 'lost-reasons',
                            'value' => $deal->lost_reason, 'display' => $deal->lost_reason, 'placeholder' => 'Selecciona un motivo…', 'req' => $deal->status === 'lost', 'clearLabel' => 'Sin motivo'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'notes', 'name' => 'notes', 'label' => 'Notas internas', 'type' => 'area', 'full' => true, 'tab' => 'detalle', 'value' => $f('notes')])
                    </div>
                </section>
            </div>

            {{-- ===== Cliente y contacto ===== --}}
            <div class="dv2f-secs" data-sap-tab-panel="cliente" hidden>
                <section class="dv2f-sec dv2f-sec--main">
                    <div class="dv2f-sec__h"><span class="dv2f-sec__t">Cliente / contacto</span></div>
                    <div class="dv2f-grid">
                        @include('admin.deals-v2.ficha._field', ['fid' => 'customer', 'name' => 'customer_id', 'label' => 'Cliente existente', 'type' => 'f4', 'full' => true, 'tab' => 'cliente', 'entity' => 'customers',
                            'value' => $deal->customer_id, 'display' => $customerLabel ?: ($isView ? '— Sin cliente (usar datos de contacto abajo) —' : null),
                            'placeholder' => '— Sin cliente (usar datos de contacto abajo) —', 'clearLabel' => '— Sin cliente (usar datos de contacto abajo) —', 'allowCreate' => true])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'contact', 'name' => 'contact_id', 'label' => 'Contacto', 'type' => 'f4', 'full' => true, 'tab' => 'cliente', 'entity' => 'contacts',
                            'value' => $deal->contact_id, 'display' => $contact?->name, 'params' => ['customer_id' => $deal->customer_id], 'hint' => 'Persona de contacto del cliente elegido',
                            'placeholder' => 'Elegir…', 'clearLabel' => 'Sin contacto'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'cCompany', 'name' => 'company_snapshot', 'label' => 'Empresa', 'tab' => 'cliente', 'value' => $f('company_snapshot')])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'cName', 'name' => 'contact_snapshot_name', 'label' => 'Nombre de contacto', 'tab' => 'cliente', 'value' => $f('contact_snapshot_name')])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'cEmail', 'name' => 'contact_snapshot_email', 'label' => 'Email de contacto', 'tab' => 'cliente', 'value' => $f('contact_snapshot_email'), 'inputmode' => 'email'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'cPhone', 'name' => 'contact_snapshot_phone', 'label' => 'Teléfono de contacto', 'tab' => 'cliente', 'value' => $f('contact_snapshot_phone'), 'inputmode' => 'tel'])
                        @include('admin.deals-v2.ficha._field', ['fid' => 'register', 'name' => 'register_customer', 'label' => 'Registrar como cliente al guardar', 'type' => 'switch', 'full' => true, 'tab' => 'cliente',
                            'value' => false, 'onT' => 'Sí, crear cliente', 'offT' => 'No'])
                    </div>
                    <div class="dv2f-sec__note">Los datos de contacto solo se usan cuando no hay cliente registrado.</div>
                </section>
            </div>
        </form>

        {{-- ===== Cotizaciones ===== --}}
        <div class="dv2f-secs" data-sap-tab-panel="cotizaciones" hidden>
            <x-sap.mini-table class="dv2f-mt" :table="[
                'id' => 'cotizaciones', 'title' => 'Cotizaciones ligadas', 'openLabel' => 'la cotización',
                'meta' => $isCreate ? 'Guarda el negocio para ligarle cotizaciones' : null,
                'columns' => [['label' => 'FOLIO'], ['label' => 'FECHA', 'type' => 'date'], ['label' => 'ESTADO'], ['label' => 'TOTAL', 'right' => true, 'type' => 'money']],
                'rows' => $quoteRows,
                'action' => $quoteUrl ? ['label' => '+ Nueva cotización', 'url' => $quoteUrl] : ['label' => '+ Nueva cotización', 'event' => 'dv2-quote-unsaved'],
            ]" />
        </div>

        {{-- ===== Contactos ===== --}}
        <div class="dv2f-secs" data-sap-tab-panel="contactos" hidden>
            @if (count($contactRows))
                <x-sap.mini-table class="dv2f-mt" :table="[
                    'id' => 'contactos', 'title' => 'Contactos asociados', 'footTotals' => false,
                    'columns' => [['label' => 'NOMBRE'], ['label' => 'CARGO'], ['label' => 'CORREO'], ['label' => 'TELÉFONO']],
                    'rows' => $contactRows,
                ]" />
            @else
                <section class="dv2f-sec dv2f-sec--wide">
                    <div class="dv2f-sec__h"><span class="dv2f-sec__t">Contactos asociados</span></div>
                    <div class="dv2f-sec__note">No hay contactos asociados a este negocio.</div>
                </section>
            @endif
        </div>

        {{-- ===== Tareas ===== --}}
        <div class="dv2f-secs" data-sap-tab-panel="tareas" hidden>
            <section class="dv2f-sec dv2f-sec--wide">
                <div class="dv2f-sec__h">
                    <span class="dv2f-sec__t">Tareas</span>
                    <span class="dv2f-sec__meta" id="dv2fTasksMeta">{{ $openTasks ? $openTasks . ($openTasks === 1 ? ' abierta' : ' abiertas') : '' }}</span>
                    @if ($did && $canEdit)
                        <button type="button" class="dv2f-sec__act" id="dv2fNewTask">+ Crear tarea</button>
                    @elseif (! $did)
                        <button type="button" class="dv2f-sec__act" disabled title="Guarda el negocio para agendarle tareas">+ Crear tarea</button>
                    @endif
                </div>
                <ol class="dv2f-list" id="dv2fTasks">
                    @forelse ($taskRows as $t)
                        @include('admin.deals-v2.ficha._task_row', ['t' => $t])
                    @empty
                        <li class="dv2f-list__empty">{{ $did ? 'Sin tareas todavía.' : 'Guarda el negocio para agendarle tareas.' }}</li>
                    @endforelse
                </ol>
            </section>
        </div>

        {{-- ===== Actividad ===== --}}
        <div class="dv2f-secs" data-sap-tab-panel="actividad" hidden>
            <section class="dv2f-sec dv2f-sec--main">
                <div class="dv2f-sec__h"><span class="dv2f-sec__t">Movimientos de etapa y actividad</span></div>
                <ol class="dv2f-tl">
                    @forelse ($activity as $i => $e)
                        <li class="dv2f-tl__i">
                            <div class="dv2f-tl__rail"><span class="dv2f-tl__dot" style="background: {{ $i === 0 ? '#f97316' : '#9ca3af' }};"></span><span class="dv2f-tl__line"></span></div>
                            <div class="dv2f-tl__body"><span class="dv2f-tl__what">{{ $e['what'] }}</span><span class="dv2f-tl__who">{{ $e['who'] }} · {{ $e['when'] }}</span></div>
                        </li>
                    @empty
                        <li class="dv2f-list__empty">{{ $did ? 'Sin movimientos todavía.' : 'La actividad empieza al guardar el negocio.' }}</li>
                    @endforelse
                </ol>
            </section>
        </div>
    </div>
</x-sap.page>

@include('admin.deals-v2.partials.task-dialog')
@unless ($isCreate)
    @includeIf('admin.deals-v2.partials.close-dialog')
    @include('admin.deals-v2.partials.delete-dialog')
    @include('admin.deals-v2.partials.export-panel')
@endunless

<script>window.DV2F_CONFIG = @json($config);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    @unless ($isCreate)
        @foreach (['deals-close.js'] as $js)
            @if (file_exists(public_path('js/admin/sap/' . $js)))
                <script src="{{ asset('js/admin/sap/' . $js) }}?v={{ @filemtime(public_path('js/admin/sap/' . $js)) }}"></script>
            @endif
        @endforeach
    @endunless
    <script src="{{ asset('js/admin/sap/deals-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/deals-ficha.js')) }}"></script>
@endpush
