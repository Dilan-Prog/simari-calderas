@extends('admin.layouts.master')

{{-- Tareas v2 · Ficha (Ver / Crear / Editar). Ver: porte de TareaVer.dc.html (6 indicadores y pestañas Resumen, Notas,
     Relacionado, Registro). Crear / Editar: porte de VentasCRM-tasks.dc.html (pestaña General con «Recordatorio y nota»).
     Contrato: side-session-notes/contratos-tareas-sap.md (FICHA). --}}
@php
    use App\Http\Controllers\Backend\TasksV2\FichaController as FC;
    use App\Models\Task;

    $isCreate = $mode === 'crear';
    $isView = $mode === 'ver';
    $isEdit = $mode === 'editar';
    $tid = $task->id;
    $label = $tid ? $task->folio . ' · ' . $task->title : 'Nueva tarea';

    $indexUrl = route('admin.tasks-v2.index');
    $showUrl = $tid ? route('admin.tasks-v2.show', $tid) : null;
    $editUrl = $tid && ! $deleted ? route('admin.tasks-v2.edit', $tid) : null;
    $createUrl = route('admin.tasks-v2.create');

    $title = $isCreate ? 'Nueva tarea' : ($isEdit ? 'Editar ' . $task->folio : 'Tarea ' . $task->folio);
    $breadcrumb = [['label' => 'Ventas y CRM', 'url' => null], ['label' => 'Tareas', 'url' => $indexUrl]];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nueva', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $task->folio, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $task->folio, 'url' => null];
    }

    $closed = $task->status === 'closed';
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
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Tareas'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Guardar tarea (Ctrl+S)'],
            ['id' => 'save-new', 'label' => 'Guardar y crear otra', 'icon' => 'plus', 'shortcut' => 'Ctrl+Shift+S', 'group' => 2, 'tooltip' => 'Guarda y deja un formulario limpio para la siguiente (Ctrl+Shift+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'tooltip' => 'Cancelar: salir sin guardar (Esc)'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false, 'tooltip' => 'Deshacer la última edición (Ctrl+Z)'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false, 'tooltip' => 'Rehacer (Ctrl+Y)'],
        ], $grey(['copy', 'delete', 'export', 'import', 'print'], 'Crear', 4));
    } elseif ($isEdit) {
        $actions = array_merge([
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $showUrl, 'tooltip' => 'Atrás: regresa a la ficha'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'group' => 2, 'tooltip' => 'Guardar cambios (Ctrl+S)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha (Esc)'],
            // Diseño (Editar): Completar / Reabrir junto a Cancelar; se aplica al momento y no toca los demás cambios del formulario.
            ['id' => 'edit-close', 'label' => $closed ? 'Reabrir' : 'Completar', 'icon' => 'check', 'shortcut' => 'Ctrl+Enter', 'group' => 3,
                'tooltip' => $closed ? 'Reabrir: regresa la tarea a «Abierto»' : 'Completar: pasa la(s) tarea(s) a «Cerrada» y registra la fecha de cierre'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'shortcut' => 'Ctrl+Z', 'group' => 3, 'enabled' => false, 'tooltip' => 'Deshacer la última edición (Ctrl+Z)'],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'shortcut' => 'Ctrl+Y', 'group' => 3, 'enabled' => false, 'tooltip' => 'Rehacer (Ctrl+Y)'],
        ], $grey(['create', 'copy', 'delete', 'export', 'print'], 'Editar', 5));
    } elseif ($deleted) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Tareas'],
            ['id' => 'restore', 'label' => 'Restaurar', 'icon' => 'discard', 'group' => 2, 'tooltip' => 'Restaurar: deshace el borrado y la regresa tal como estaba'],
            ['id' => 'x-edit', 'label' => 'Editar', 'icon' => 'pencil', 'group' => 2, 'enabled' => false, 'tooltip' => 'Editar: restaura la tarea primero'],
            ['id' => 'x-delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'enabled' => false, 'danger' => true, 'tooltip' => 'Ya está eliminada'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 5, 'tooltip' => 'Actualizar (F5)'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 5, 'tooltip' => 'Imprimir la ficha (Ctrl+P)'],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'shortcut' => 'Alt+←', 'group' => 1, 'href' => $indexUrl, 'tooltip' => 'Atrás: regresa a la vista general de Tareas'],
            $closed
                ? ['id' => 'reopen', 'label' => 'Reabrir', 'icon' => 'discard', 'group' => 2, 'tooltip' => 'Reabrir: regresa la tarea a «Abierto»']
                : ['id' => 'complete', 'label' => 'Completar', 'icon' => 'check', 'shortcut' => 'Ctrl+Enter', 'group' => 2, 'primary' => true, 'tooltip' => 'Completar: pasa la tarea a «Cerrada» (Ctrl+Enter)'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'pencil', 'shortcut' => 'Ctrl+E', 'group' => 2, 'href' => $editUrl, 'tooltip' => 'Editar: abre la tarea para cambiarla (Ctrl+E)'],
            ['id' => 'reassign', 'label' => 'Reasignar', 'icon' => 'user', 'group' => 2, 'tooltip' => 'Reasignar: cambiar el responsable (F4) · queda en el historial'],
            ['id' => 'postpone', 'label' => 'Posponer', 'icon' => 'clock', 'group' => 2, 'enabled' => ! $closed,
                'tooltip' => $closed ? 'Posponer: la tarea está cerrada' : 'Posponer la fecha límite: +1 día, +3 días o +1 semana',
                'menu' => [['1d', '+1 día'], ['3d', '+3 días'], ['1w', '+1 semana']]],
            ['id' => 'note', 'label' => 'Agregar nota', 'icon' => 'note', 'group' => 3, 'tooltip' => 'Agregar una nota interna'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'shortcut' => 'Supr', 'group' => 3, 'danger' => true, 'tooltip' => 'Eliminar: borrado lógico, pide confirmación'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'shortcut' => 'F5', 'group' => 5, 'tooltip' => 'Actualizar (F5)'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'shortcut' => 'Ctrl+P', 'group' => 5, 'tooltip' => 'Imprimir la ficha (Ctrl+P)'],
        ];
    }

    $classic = $tid ? route('admin.tasks.show', $tid) : route('admin.tasks.index');
    $initialStatus = session('success') ?: ($isView ? ($statusText ?? null) : null);
    $initialTone = session('success') ? 'ok' : ($statusTone ?? 'info');

    $config = [
        'mode' => $mode,
        'taskId' => $tid,
        'folio' => $tid ? $task->folio : null,
        'title' => $task->title,
        'status' => $task->status ?: 'open',
        'deleted' => $deleted,
        'ownerId' => $task->assigned_to,
        'saveUrl' => $isCreate ? route('admin.tasks-v2.store') : ($tid && ! $deleted ? route('admin.tasks-v2.update', $tid) : null),
        'showUrl' => $showUrl,
        'editUrl' => $editUrl,
        'indexUrl' => $indexUrl,
        'createUrl' => $createUrl,
        'copyOf' => $copyOf ?? null,
        'f4Url' => url('/admin/tareas-v2/f4/__ENTITY__'),
        'urls' => $tid ? [
            'complete' => route('admin.tasks-v2.complete', $tid),
            'reopen' => route('admin.tasks-v2.reopen', $tid),
            'reassign' => route('admin.tasks-v2.reassign', $tid),
            'postpone' => route('admin.tasks-v2.postpone', $tid),
            'note' => route('admin.tasks-v2.notes.store', $tid),
            'restore' => route('admin.tasks-v2.restore', $tid),
        ] : null,
        'updatedAt' => $task->updated_at?->toIso8601String(),
        'closed' => $closed,
        'tabs' => $tabs,
        'reminders' => collect(Task::REMINDERS)->map(fn ($r) => $r[0])->all(),
        'types' => Task::TYPES,
        'statuses' => Task::STATUSES,
        'priorities' => Task::PRIORITIES,
    ];
@endphp

@section('title', $title . ' · Tareas')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/tasks-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/tasks-ficha.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ventas y CRM › Tareas"
            :back="$isEdit ? $showUrl : $indexUrl" :up="$indexUrl" :classic-url="$classic" find-scope="datos de la tarea"
            :status="$initialStatus" :status-tone="$initialTone">
    <x-slot:header>
        @include('admin.tasks-v2.ficha._header')
    </x-slot:header>

    <div class="tv2f" id="tv2fRoot" data-mode="{{ $mode }}">
        @if ($deleted)
            <div class="tv2f-delband" role="status">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path></svg>
                <span class="tv2f-delband__t"><b>Eliminada por {{ $deletedBy ?? 'Sistema' }}</b> el {{ $deletedAt }} · queda en la vista «Todas» como «Eliminada por {{ $deletedBy ?? 'Sistema' }}». Solo lectura.</span>
                <button type="button" class="tv2f-delband__btn" data-tv2f-act="restore">Restaurar</button>
            </div>
        @endif
        @if ($isEdit)
            <div class="tv2f-band" role="status">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4"></path></svg>
                <b>Editando: {{ $label }}</b>
                <span id="tv2fEditSub">Sin cambios todavía · «Guardar» registra cada cambio en el historial</span>
            </div>
        @endif
        @unless ($isView)
            <div class="tv2f-ok" role="status" id="tv2fOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="tv2f-ok__t" id="tv2fOkText"></span>
                <a class="tv2f-ok__pri" id="tv2fOkVer" href="#" hidden>Ver ficha →</a>
                <a class="tv2f-ok__sec" id="tv2fOkOther" href="{{ $createUrl }}" hidden>Crear otra tarea</a>
            </div>
            <div class="tv2f-err" role="alert" id="tv2fErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="tv2f-err__t" id="tv2fErrText"></span>
                <button type="button" class="tv2f-err__pri" id="tv2fErrGo">Ir al error →</button>
                <button type="button" class="tv2f-err__sec" id="tv2fErrNext" hidden>Siguiente error</button>
                <button type="button" class="tv2f-err__sec" id="tv2fErrReload" hidden>Recargar la ficha</button>
            </div>
        @endunless

        @if ($isView)
            {{-- ===== Resumen ===== --}}
            <div class="tv2f-grid12" data-sap-tab-panel="resumen">
                <section class="tv2f-card tv2f-span8" aria-label="Datos de la tarea">
                    <div class="tv2f-card__h"><span class="tv2f-card__t">Datos de la tarea</span><span class="tv2f-card__meta"><span class="tv2f-count-pill">ID {{ $tid }}</span></span></div>
                    <div class="tv2f-card__b">@include('admin.tasks-v2.ficha._kv', ['rows' => $genRows, 'cols' => 2, 'lw' => 130])</div>
                </section>
                <section class="tv2f-card tv2f-span4" aria-label="Descripción">
                    <div class="tv2f-card__h"><span class="tv2f-card__t">Descripción</span></div>
                    <div class="tv2f-card__b">
                        @if (trim((string) $task->description) !== '')
                            <p class="tv2f-desc">{{ $task->description }}</p>
                        @else
                            <p class="tv2f-empty">Sin descripción.</p>
                        @endif
                    </div>
                </section>
                @if ($why)
                    <section class="tv2f-card tv2f-span8" aria-label="Por qué existe esta tarea">
                        <div class="tv2f-card__h"><span class="tv2f-card__t">Por qué existe esta tarea</span>
                            @if (! empty($why['link']))<span class="tv2f-card__meta"><a class="tv2f-lnk" href="{{ $why['link']['url'] }}">{{ $why['link']['label'] }}</a></span>@endif
                        </div>
                        <div class="tv2f-card__b tv2f-card__b--col">
                            <div class="tv2f-why">
                                <span class="tv2f-why__ico" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01"></path></svg></span>
                                <p>{{ $why['text'] }}</p>
                            </div>
                            @include('admin.tasks-v2.ficha._kv', ['rows' => $why['rows'], 'cols' => 2, 'lw' => 130])
                            @if (! empty($why['excerpt']))<blockquote class="tv2f-quote">{{ $why['excerpt'] }}</blockquote>@endif
                        </div>
                    </section>
                @endif
                <section class="tv2f-card tv2f-span4" aria-label="Recordatorio">
                    <div class="tv2f-card__h"><span class="tv2f-card__t">Recordatorio</span></div>
                    <div class="tv2f-card__b">@include('admin.tasks-v2.ficha._kv', ['rows' => $remRows, 'cols' => 1, 'lw' => 120])</div>
                </section>
            </div>
            @include('admin.tasks-v2.ficha._panels')
        @else
            <form id="tv2fForm" class="tv2f-form" novalidate onsubmit="return false" autocomplete="off">
                @csrf
                @if ($isEdit)
                    <input type="hidden" name="expected_updated_at" value="{{ $config['updatedAt'] }}">
                @endif
                {{-- ===== General ===== --}}
                <div class="tv2f-grid12" data-sap-tab-panel="general">
                    <section class="tv2f-card tv2f-span8" aria-label="Datos de la tarea">
                        <div class="tv2f-card__h"><span class="tv2f-card__t">Datos de la tarea</span></div>
                        <div class="tv2f-grid">
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'title', 'name' => 'title', 'label' => 'Título', 'req' => true, 'full' => true, 'tab' => 'general', 'value' => old('title', $task->title), 'maxlength' => 255])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'type', 'name' => 'type', 'label' => 'Tipo', 'type' => 'f4', 'tab' => 'general', 'entity' => 'types',
                                'value' => $task->type, 'display' => $task->type ? (Task::TYPES[$task->type] ?? $task->type) : null, 'placeholder' => 'Seleccionar tipo…', 'clearLabel' => 'Sin tipo'])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'priority', 'name' => 'priority', 'label' => 'Prioridad', 'type' => 'f4', 'tab' => 'general', 'entity' => 'priorities',
                                'value' => $task->priority, 'display' => $task->priority ? (Task::PRIORITIES[$task->priority] ?? $task->priority) : null, 'placeholder' => 'Elegir…'])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'dueD', 'name' => 'due_date', 'label' => 'Vence · fecha', 'type' => 'date', 'tab' => 'general', 'hint' => 'DD/MM/AAAA · calendario con F4',
                                'value' => $task->due_at?->toDateString()])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'dueH', 'name' => 'due_time', 'label' => 'Vence · hora', 'tab' => 'general', 'hint' => '24 h, ej. 16:00',
                                'value' => $task->due_at?->format('H:i'), 'placeholder' => 'HH:MM', 'maxlength' => 5, 'inputmode' => 'numeric', 'mono' => true])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'owner', 'name' => 'assigned_to', 'label' => 'Responsable', 'type' => 'f4', 'req' => true, 'tab' => 'general', 'entity' => 'users',
                                'value' => $task->assigned_to, 'display' => $ownerName, 'placeholder' => 'Seleccionar responsable…', 'hint' => 'Puesto y carga en F4'])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'status', 'name' => 'status', 'label' => 'Estado', 'type' => 'f4', 'tab' => 'general', 'entity' => 'statuses',
                                'value' => $task->status ?: 'open', 'display' => Task::statusLabel((string) ($task->status ?: 'open')), 'hint' => '«Cerrada» equivale a Completar', 'placeholder' => 'Elegir…'])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'rel', 'name' => 'related', 'label' => 'Relacionado con', 'type' => 'f4', 'full' => true, 'tab' => 'general', 'entity' => 'related',
                                'value' => $relValue['id'] ?? null, 'display' => $relValue ? $relValue['kind'] . ' · ' . $relValue['label'] : null, 'placeholder' => 'Seleccionar registro…',
                                'clearLabel' => 'Sin registro relacionado', 'hint' => 'F4 busca en leads, clientes, negocios y cotizaciones', 'f4Title' => 'Relacionado con'])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'ref', 'name' => 'related_reference', 'label' => 'Referencia', 'full' => true, 'tab' => 'general',
                                'value' => $task->related_reference, 'maxlength' => 255, 'hint' => 'Texto libre si no hay registro (un folio de cotización la liga sola)'])
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'desc', 'name' => 'description', 'label' => 'Descripción', 'type' => 'area', 'full' => true, 'tab' => 'general', 'value' => $task->description, 'rows' => 4])
                        </div>
                    </section>
                    <section class="tv2f-card tv2f-span4" aria-label="Recordatorio y nota">
                        <div class="tv2f-card__h"><span class="tv2f-card__t">Recordatorio y nota</span></div>
                        <div class="tv2f-grid tv2f-grid--one">
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'remind', 'name' => 'remind_offset', 'label' => 'Recordatorio', 'type' => 'f4', 'full' => true, 'tab' => 'general', 'entity' => 'reminders',
                                'value' => $task->remind_offset, 'display' => $task->remind_offset ? (Task::REMINDERS[$task->remind_offset][0] ?? null) : null, 'placeholder' => 'Sin recordatorio', 'clearLabel' => 'Sin recordatorio'])
                            <div class="tv2f-fld is-full" data-fid="via" data-tab="general" data-label="Avisar por">
                                <span class="tv2f-fld__l" id="lbl-via">Avisar por</span>
                                <div class="tv2f-radios" role="radiogroup" aria-labelledby="lbl-via">
                                    @php $viaNow = $task->remind_via === 'correo' ? 'correo' : 'panel'; @endphp
                                    <label class="tv2f-radio"><input type="radio" name="remind_via" value="panel" @checked($viaNow === 'panel')> Notificación en el panel</label>
                                    <label class="tv2f-radio" title="Llega al correo del responsable y también a la campana del panel"><input type="radio" name="remind_via" value="correo" @checked($viaNow === 'correo')> Correo <span class="tv2f-fld__hint">al correo del responsable, además del panel</span></label>
                                    <label class="tv2f-radio is-dis" title="Solo se envía WhatsApp a clientes desde sus conversaciones; no hay canal para avisar a usuarios internos."><input type="radio" disabled> WhatsApp <span class="tv2f-soon">no disponible</span></label>
                                    <span class="tv2f-fld__hint">WhatsApp: solo se envía WhatsApp a clientes desde sus conversaciones; no hay canal para avisar a usuarios internos.</span>
                                </div>
                                <span class="tv2f-fld__msg" id="msg-via" hidden></span>
                            </div>
                            @include('admin.tasks-v2.ficha._field', ['fid' => 'note', 'name' => 'note', 'label' => 'Agregar nota', 'type' => 'area', 'full' => true, 'tab' => 'general', 'value' => '',
                                'hint' => 'Se agrega a las notas; no borra las anteriores', 'maxlength' => 2000, 'counter' => true, 'placeholder' => 'Escribe una nota interna…'])
                        </div>
                        <div class="tv2f-card__note">Hoy el responsable y quien la creó reciben notificación en el panel por cada movimiento. El recordatorio por correo llega solo al responsable.</div>
                    </section>
                </div>
            </form>
            @if ($isEdit)
                @include('admin.tasks-v2.ficha._panels')
            @endif
        @endif
    </div>
</x-sap.page>

@if ($isView && ! $deleted)
    @include('admin.tasks-v2.partials.delete-dialog')
@endif

<script>window.TV2F_CONFIG = @json($config);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/tasks-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/tasks-ficha.js')) }}"></script>
@endpush
