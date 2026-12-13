{{-- Encabezado de la tarea.
     Ver (TareaVer.dc.html): mosaico 60 px, título 17 px con Folio / Tipo, 6 indicadores (Estado, Prioridad, Vence,
     Responsable, Origen, Relacionado) y pestañas con «Modificada … · …» a la derecha.
     Crear / Editar (VentasCRM-tasks.dc.html, FICHA): eyebrow «TAREA · ORIGEN», nombre 24 px, chips de estado y modo,
     renglón Folio + datos clave y cifras (Editar) o AVANCE (Crear). Los ids tv2fH* los actualiza tasks-ficha.js. --}}
@php
    $tabDefs = [];
    $tabCounts = $isCreate ? [] : ['notas' => $counts['notas'], 'registro' => $counts['registro']];
    foreach ($tabs as $key => $tlabel) {
        $n = $tabCounts[$key] ?? 0;
        $tabDefs[] = ['key' => $key, 'label' => $tlabel, 'badge' => $n ? ['type' => 'count', 'value' => $n] : null];
    }
    $closed = $task->status === 'closed';
    $originEyebrow = $isCreate ? 'MANUAL' : mb_strtoupper($origin['key'] === 'auto' ? 'Automatización' : ($origin['key'] === 'correo' ? 'Correo N8N' : 'Manual'));
@endphp
<section class="tv2f-head" id="tv2fHead" aria-label="Encabezado de la tarea">
    @if ($isView)
        <div class="tv2f-vhead">
            <div class="tv2f-vhead__id">
                <span class="tv2f-vhead__tile {{ $closed ? 'is-done' : '' }} {{ $deleted ? 'is-del' : '' }}" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $closed ? 'M20 6 9 17l-5-5' : 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11' }}"></path></svg>
                </span>
                <div class="tv2f-vhead__txt">
                    <h1 class="tv2f-vhead__title" title="{{ $task->title }}" @if ($deleted) style="text-decoration: line-through; color: #6b7280;" @endif>{{ $task->title }}</h1>
                    <div class="tv2f-vhead__keys">
                        <span>Folio</span><b class="tv2f-mono">{{ $task->folio }}</b>
                        <span>Tipo</span><span class="tv2f-vhead__tipo"><b>{{ $task->type ? (\App\Models\Task::TYPES[$task->type] ?? $task->type) : 'Sin tipo' }}</b> · {{ $origin['key'] === 'auto' ? 'creada por automatización' : ($origin['key'] === 'correo' ? 'creada por correo N8N' : 'creada a mano') }}</span>
                    </div>
                </div>
            </div>
            <div class="tv2f-tiles" aria-label="Datos clave">
                @foreach ($tiles as $k)
                    @php
                        $tag = ! empty($k['href']) ? 'a' : 'button';
                    @endphp
                    <{{ $tag }} class="tv2f-tile" @if ($tag === 'a') href="{{ $k['href'] }}" @else type="button" @endif
                        title="{{ $k['tip'] }}" style="border-color: {{ $k['bd'] ?? '#e6e8eb' }};"
                        @if (! empty($k['id'])) id="{{ $k['id'] }}" @endif
                        @if (! empty($k['tab'])) data-tv2f-tab="{{ $k['tab'] }}" @endif
                        @if (! empty($k['action']) && ! $deleted) data-tv2f-act="{{ $k['action'] }}" @endif>
                        <span class="tv2f-tile__l">{{ $k['l'] }}</span>
                        @if (! empty($k['pill']))
                            <span class="tv2f-pill tv2f-pill--lg" data-t style="color: {{ $k['pill'][0] }}; background: {{ $k['pill'][1] }};"><span style="background: {{ $k['pill'][2] }};"></span><span data-v>{{ $k['v'] }}</span></span>
                        @else
                            <span class="tv2f-tile__v" data-v style="color: {{ $k['c'] ?? '#17191c' }};">{{ $k['v'] }}</span>
                        @endif
                        <span class="tv2f-tile__s" data-s>{{ $k['s'] }}</span>
                    </{{ $tag }}>
                @endforeach
            </div>
        </div>
        <div class="tv2f-tabrow">
            <x-sap.tabs class="tv2f-tabs" :tabs="$tabDefs" active="resumen" page-key="tasks-ficha" />
            <span class="tv2f-tabrow__mod">Modificada {{ $updatedLabel }} · {{ $updatedBy }}</span>
        </div>
    @else
        @php
            $st = $isCreate ? ['Borrador sin guardar', '#4b5563', '#f0f1f3', '#9ca3af'] : array_merge([\App\Models\Task::statusLabel((string) $task->status)], $statusPill);
            $modeLabel = $isCreate ? 'Creando' : 'Editando';
            $modeIcon = $isCreate ? 'M5 12h14M12 5v14' : 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4';
            $relHead = $related['key'] && $related['label'] ? $related['kind'] . ' · ' . $related['label'] : ($task->related_reference ?: '—');
        @endphp
        <div class="tv2f-head__row">
            <div class="tv2f-head__tile" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></div>
            <div class="tv2f-head__main">
                <span class="tv2f-head__eyebrow">TAREA · {{ $originEyebrow }}</span>
                <div class="tv2f-head__titlebar">
                    <h1 class="tv2f-head__title" id="tv2fHName">{{ $task->title ?: 'Nueva tarea' }}</h1>
                    <span class="tv2f-chip" id="tv2fHStatus" style="color: {{ $st[1] }}; background: {{ $st[2] }};"><span class="tv2f-chip__dot" style="background: {{ $st[3] }};"></span><span data-t>{{ $st[0] }}</span></span>
                    <span class="tv2f-chip" style="color: #c2410c; background: #fff4ec; gap: 5px;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
                </div>
                <div class="tv2f-head__keys">
                    <span>Folio <b class="tv2f-mono">{{ $task->exists ? $task->folio : 'Se asigna al guardar' }}</b></span>
                    <span>Responsable <b id="tv2fHOwner">{{ $ownerName ?: 'Sin asignar' }}</b></span>
                    <span>Vence <b id="tv2fHDue">{{ $task->due_at ? \App\Http\Controllers\Backend\TasksV2\FichaController::dateLabel($task->due_at) : '—' }}</b></span>
                    <span>Relacionado <b id="tv2fHRel">{{ $relHead }}</b></span>
                    <span>Tipo <b id="tv2fHType">{{ $task->type ? (\App\Models\Task::TYPES[$task->type] ?? $task->type) : '—' }}</b></span>
                </div>
            </div>
            @if ($isCreate)
                <div class="tv2f-prog" id="tv2fProg" aria-label="Avance de las secciones obligatorias">
                    <span class="tv2f-prog__top"><span class="tv2f-kpi__l">AVANCE</span><span class="tv2f-prog__right" id="tv2fProgRight">Faltan 1</span></span>
                    <span class="tv2f-prog__text"><span class="tv2f-prog__n" id="tv2fProgText">0 de 1</span> secciones obligatorias completas</span>
                    <span class="tv2f-prog__bar" aria-hidden="true" style="grid-template-columns: repeat(1, minmax(0, 1fr));"><span id="tv2fProgSeg0" title="General"></span></span>
                </div>
            @else
                <div class="tv2f-head__chips">
                    <div class="tv2f-kpi"><span class="tv2f-kpi__l">PRIORIDAD</span><span class="tv2f-kpi__v" id="tv2fHPrio" style="color: {{ $priorityPill[0] }};">{{ $task->priority ? (\App\Models\Task::PRIORITIES[$task->priority] ?? $task->priority) : '—' }}</span></div>
                    <div class="tv2f-kpi"><span class="tv2f-kpi__l">NOTAS</span><span class="tv2f-kpi__v">{{ $counts['notas'] }}</span></div>
                    <div class="tv2f-kpi"><span class="tv2f-kpi__l">CREADA</span><span class="tv2f-kpi__v">{{ \App\Http\Controllers\Backend\TasksV2\FichaController::dayLabel($task->created_at) }}</span></div>
                </div>
            @endif
        </div>
        <x-sap.tabs class="tv2f-tabs tv2f-tabs--form" :tabs="$tabDefs" active="general" page-key="tasks-ficha-form" />
        @if ($isCreate)
            <span class="tv2f-legend" aria-hidden="true">
                <span><span class="tv2f-legend__ok"><svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span>Completa</span>
                <span><span class="tv2f-legend__dot"></span>Faltan obligatorios</span>
                <span><span class="tv2f-legend__req">*</span>Campo obligatorio</span>
            </span>
        @endif
    @endif
</section>
