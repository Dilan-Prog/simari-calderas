{{-- Renglón de la pestaña «Tareas» (lista del diseño: título, «fecha · responsable» y chip Hoy / Próxima). La casilla
     completa o reabre la tarea (admin.deals-v2.tasks.toggle). deals-ficha.js pinta igual las que agrega. --}}
@php
    $tone = ['ok' => ['#15803d', '#e6f4ea'], 'bad' => ['#b91c1c', '#fde8e8'], 'warn' => ['#a16207', '#fef3c7'], 'info' => ['#1d4ed8', '#e8effd'], 'neu' => ['#4b5563', '#f0f1f3']][$t['chip'][1]] ?? ['#4b5563', '#f0f1f3'];
@endphp
<li class="dv2f-list__i {{ $t['closed'] ? 'is-done' : '' }}" data-task-id="{{ $t['id'] }}">
    <button type="button" class="dv2f-check" role="checkbox" aria-checked="{{ $t['closed'] ? 'true' : 'false' }}" data-task-toggle="{{ $t['toggle_url'] }}"
            title="{{ $t['closed'] ? 'Reabrir la tarea' : 'Marcar como completada' }}" aria-label="{{ $t['closed'] ? 'Reabrir' : 'Completar' }} «{{ $t['title'] }}»">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
    </button>
    <span class="dv2f-list__txt">
        @if ($t['url'])<a class="dv2f-list__t" href="{{ $t['url'] }}">{{ $t['title'] }}</a>@else<span class="dv2f-list__t">{{ $t['title'] }}</span>@endif
        <span class="dv2f-list__sub">{{ $t['sub'] }}</span>
    </span>
    <span class="dv2f-list__chip" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};">{{ $t['chip'][0] }}</span>
    <span class="dv2f-list__right">{{ $t['priority'] ? 'Prioridad ' . mb_strtolower($t['priority']) : '' }}</span>
</li>
