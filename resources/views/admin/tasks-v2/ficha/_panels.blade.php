{{-- Pestañas Notas, Relacionado y Registro (TareaVer.dc.html). En Ver, Notas trae además «Agregar nota»; en Editar
     son de consulta (la nota se escribe en «Recordatorio y nota» de la pestaña General). --}}
@php
    $FC = \App\Http\Controllers\Backend\TasksV2\FichaController::class;
    $canNote = $isView && ! $deleted;
@endphp

{{-- ===== Notas ===== --}}
<div class="tv2f-grid12" data-sap-tab-panel="notas" hidden>
    <section class="tv2f-card {{ $canNote ? 'tv2f-span8' : 'tv2f-span12' }}" aria-label="Notas internas">
        <div class="tv2f-card__h"><span class="tv2f-card__t">Notas internas</span><span class="tv2f-card__meta"><span class="tv2f-count-pill" id="tv2fNotesN">{{ count($notes) }}</span></span></div>
        <div class="tv2f-card__b">
            <ol class="tv2f-notes" id="tv2fNotes" aria-label="Notas, de la más reciente a la más antigua">
                @forelse ($notes as $n)
                    <li class="tv2f-note">
                        <span class="tv2f-note__av" aria-hidden="true">{{ $n['ini'] }}</span>
                        <div class="tv2f-note__body">
                            <div class="tv2f-note__top"><b>{{ $n['who'] }}</b><span>{{ $n['when'] }}</span></div>
                            <p>{{ $n['body'] }}</p>
                        </div>
                    </li>
                @empty
                    <li class="tv2f-empty" id="tv2fNotesEmpty">{{ $canNote ? 'Aún no hay notas. Escribe una en «Agregar nota».' : ($isEdit ? 'Aún no hay notas. Escribe una en «Agregar nota» (pestaña General).' : 'Aún no hay notas.') }}</li>
                @endforelse
            </ol>
            <p class="tv2f-foot">Las notas son internas (no las ve el cliente) y no se pueden editar ni borrar.</p>
        </div>
    </section>
    @if ($canNote)
        <section class="tv2f-card tv2f-span4" aria-label="Agregar nota">
            <div class="tv2f-card__h"><span class="tv2f-card__t">Agregar nota</span></div>
            <div class="tv2f-card__b tv2f-card__b--col">
                <label for="tv2fNoteText" class="tv2f-fld__l">Nota interna</label>
                <textarea id="tv2fNoteText" class="tv2f-in tv2f-in--area tv2f-in--note" maxlength="2000" placeholder="Escribe una nota interna…"></textarea>
                <div class="tv2f-note__actions">
                    <span class="tv2f-note__n"><span id="tv2fNoteN">0</span> / 2000</span>
                    <button type="button" class="tv2f-btn tv2f-btn--pri" id="tv2fNoteSave" disabled>Guardar nota</button>
                </div>
            </div>
        </section>
    @endif
</div>

{{-- ===== Relacionado ===== --}}
<div class="tv2f-grid12" data-sap-tab-panel="relacionado" hidden>
    @if ($relCard)
        <section class="tv2f-card {{ count($others) ? 'tv2f-span7' : 'tv2f-span12' }}" aria-label="{{ $relCard['title'] }}">
            <div class="tv2f-card__h">
                <span class="tv2f-card__t">{{ $relCard['title'] }}</span>
                @if (! empty($relCard['state']))<span class="tv2f-card__meta"><span class="tv2f-state">{{ $relCard['state'] }}</span></span>@endif
            </div>
            <div class="tv2f-card__b tv2f-card__b--col">
                <div class="tv2f-rel">
                    <span class="tv2f-rel__av" aria-hidden="true">{{ $relCard['ini'] }}</span>
                    <div class="tv2f-rel__txt">
                        @if (! empty($relCard['url']))
                            <a class="tv2f-lnk tv2f-rel__name" href="{{ $relCard['url'] }}">{{ $relCard['name'] }}</a>
                        @else
                            <b class="tv2f-rel__name">{{ $relCard['name'] }}</b>
                        @endif
                        @if (! empty($relCard['sub']))<span class="tv2f-rel__sub">{{ $relCard['sub'] }}</span>@endif
                    </div>
                </div>
                @if (count($relCard['rows']))
                    @include('admin.tasks-v2.ficha._kv', ['rows' => $relCard['rows'], 'cols' => 2, 'lw' => 120])
                @endif
                @if (count($relCard['actions']))
                    <div class="tv2f-rel__acts">
                        @foreach ($relCard['actions'] as $a)
                            <a class="tv2f-btn {{ ! empty($a['primary']) ? 'tv2f-btn--pri' : '' }}" href="{{ $a['url'] }}">{{ $a['label'] }}</a>
                        @endforeach
                    </div>
                @endif
                @if (! empty($relCard['note']))<p class="tv2f-foot">{{ $relCard['note'] }}</p>@endif
            </div>
        </section>
    @else
        <section class="tv2f-card tv2f-span12" aria-label="Registro relacionado">
            <div class="tv2f-card__h"><span class="tv2f-card__t">Registro relacionado</span></div>
            <div class="tv2f-card__b"><p class="tv2f-empty">Elige uno en «Relacionado con» (F4 busca en leads, clientes, negocios y cotizaciones).</p></div>
        </section>
    @endif
    @if (count($others))
        @php
            $relWord = ['lead' => 'de este lead', 'cliente' => 'de este cliente', 'negocio' => 'de este negocio', 'cotizacion' => 'de esta cotización'][$related['key']] ?? 'de este registro';
        @endphp
        <section class="tv2f-card tv2f-span5" aria-label="Otras tareas {{ $relWord }}">
            <div class="tv2f-card__h"><span class="tv2f-card__t">Otras tareas {{ $relWord }}</span><span class="tv2f-card__meta"><span class="tv2f-count-pill">{{ count($others) }}</span></span></div>
            <div class="tv2f-card__b">
                <div class="tv2f-alv" role="table" aria-label="Otras tareas {{ $relWord }}">
                    <div class="tv2f-alv__h tv2f-alv--others" role="row"><span role="columnheader">Folio</span><span role="columnheader">Tarea</span><span role="columnheader">Estado</span><span role="columnheader">Vence</span></div>
                    @foreach ($others as $o)
                        <div class="tv2f-alv__r tv2f-alv--others {{ $o['current'] ? 'is-cur' : '' }}" role="row">
                            <a role="cell" class="tv2f-lnk tv2f-mono" href="{{ $o['url'] }}">{{ $o['folio'] }}</a>
                            <span role="cell" class="tv2f-ell" title="{{ $o['title'] }}">{{ $o['title'] }}{{ $o['current'] ? ' (esta)' : '' }}</span>
                            <span role="cell"><span class="tv2f-pill" style="color: {{ $o['pill'][0] }}; background: {{ $o['pill'][1] }};"><span style="background: {{ $o['pill'][2] }};"></span>{{ $o['status'] }}</span></span>
                            <span role="cell" style="color: {{ $o['late'] ? '#b91c1c' : '#4b5563' }}; font-weight: {{ $o['late'] ? '700' : '500' }};">{{ $o['due'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</div>

{{-- ===== Registro ===== --}}
<div class="tv2f-grid12" data-sap-tab-panel="registro" hidden>
    <section class="tv2f-card tv2f-span4" aria-label="Datos del registro">
        <div class="tv2f-card__h"><span class="tv2f-card__t">Datos del registro</span></div>
        <div class="tv2f-card__b">@include('admin.tasks-v2.ficha._kv', ['rows' => $audRows ?? [], 'cols' => 1, 'lw' => 110])</div>
    </section>
    <section class="tv2f-card tv2f-span8" aria-label="Movimientos">
        <div class="tv2f-card__h"><span class="tv2f-card__t">Movimientos</span><span class="tv2f-card__meta"><span class="tv2f-count-pill" id="tv2fEventsN">{{ count($timeline) }}</span></span></div>
        <div class="tv2f-card__b">
            <div class="tv2f-alv" role="table" aria-label="Movimientos de la tarea">
                <div class="tv2f-alv__h tv2f-alv--events" role="row"><span role="columnheader">Fecha</span><span role="columnheader">Usuario</span><span role="columnheader">Movimiento</span></div>
                <div id="tv2fEvents">
                    @foreach ($timeline as $i => $e)
                        <div class="tv2f-alv__r tv2f-alv--events {{ $i === 0 ? 'is-cur' : '' }}" role="row">
                            <span role="cell" class="tv2f-ell">{{ $e['when'] }}</span>
                            <span role="cell" class="tv2f-ell" title="{{ $e['who'] }}">{{ $e['who'] }}</span>
                            <span role="cell" class="tv2f-ev">{{ $e['what'] }}@if (! empty($e['body']))<span class="tv2f-ev__body">{{ $e['body'] }}</span>@endif</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <p class="tv2f-foot">Cada cambio queda en task_events (y en Auditoría). Eliminar es borrado lógico: la tarea sigue en «Todas» como «Eliminada por…».</p>
        </div>
    </section>
</div>
