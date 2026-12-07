{{-- Panel central: conversaciones de la carpeta / vista con filtros, selección en lote y paginación. --}}
@php
    $isTrash = $mq->isTrashContext($ctx);
    $isSpam = $ctx['type'] === 'folder' && $ctx['folder'] && $ctx['folder']->role === 'spam';
    $moveTargets = collect($tree)->filter(fn ($r) => $r['folder']->is_selectable && ! in_array($r['folder']->role, ['drafts'], true) && (int) $r['folder']->id !== (int) $ctxFolderId);
@endphp
<div class="mx-list-head">
    <div class="mx-list-title">
        <h2>{{ $ctx['title'] }}</h2>
        <span>{{ number_format($threads->total()) }} {{ $threads->total() === 1 ? 'conversación' : 'conversaciones' }}</span>
        <button type="button" class="mx-icbtn" data-mx-refresh title="Actualizar" aria-label="Actualizar">{!! $U::icon('refresh') !!}</button>
    </div>
    <div class="mx-chips" role="group" aria-label="Filtros">
        <a class="mx-chip {{ $filters['unread'] ? 'is-on' : '' }}" href="{{ $mxUrl(['unread' => $filters['unread'] ? null : 1], ['thread']) }}" data-mx-nav>No leídos</a>
        <a class="mx-chip {{ $filters['attach'] ? 'is-on' : '' }}" href="{{ $mxUrl(['attach' => $filters['attach'] ? null : 1], ['thread']) }}" data-mx-nav>{!! $U::icon('clip') !!} Con adjuntos</a>
        <a class="mx-chip {{ $filters['mine'] ? 'is-on' : '' }}" href="{{ $mxUrl(['mine' => $filters['mine'] ? null : 1], ['thread']) }}" data-mx-nav>Asignados a mí</a>
        @if ($ctx['type'] !== 'category')
            <label class="mx-chip {{ $filters['cat'] ? 'is-on' : '' }}">
                <span class="mx-sr">Categoría</span>
                <select data-mx-nav-select aria-label="Filtrar por categoría">
                    <option value="{{ $mxUrl([], ['cat', 'thread']) }}">Categoría: todas</option>
                    @foreach (\App\Models\Mail\EmailThread::CATEGORIES as $ck => $cl)
                        <option value="{{ $mxUrl(['cat' => $ck], ['thread']) }}" @selected($filters['cat'] === $ck)>{{ $cl }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if ($isTrash || $isSpam)
            @if ($can['delete'] && $threads->total())
                <button type="button" class="mx-chip" data-mx-empty-folder="{{ route('admin.emails.folders.empty', $ctx['folder']) }}" data-mx-confirm="¿Vaciar {{ $ctx['title'] }}? Los correos se eliminan definitivamente del servidor.">Vaciar {{ $ctx['title'] }}</button>
            @endif
        @endif
    </div>
    @if ($filters['q'] !== '')
        <p class="mx-note">
            Resultados de «{{ $filters['q'] }}» {{ $filters['all'] ? 'en todo el buzón' : 'en ' . $ctx['title'] }}.
            @unless ($filters['all'])<a href="{{ $mxUrl(['all' => 1], ['thread']) }}" data-mx-nav>Buscar en todo el buzón</a> ·@endunless
            <a href="{{ $mxUrl([], ['q', 'all', 'thread']) }}" data-mx-nav>Quitar búsqueda</a>
        </p>
    @endif
</div>

@if ($importing)
    <div class="mx-banner" role="status"><span class="mx-spin" aria-hidden="true"></span> <span>Importando tus correos… <b data-mx-imported>{{ number_format((int) $importedCount) }}</b> importados. Puedes seguir trabajando; la lista se actualiza sola.</span></div>
@endif

@if ($can['edit'])
    <div class="mx-bulk" data-mx-bulkbar>
        <span class="mx-bulk-n" data-mx-seln>0</span>
        @if ($isTrash)
            <button type="button" class="mx-icbtn" data-mx-act="restore">{!! $U::icon('restore') !!} Restaurar</button>
            @if ($can['delete'])
                <button type="button" class="mx-icbtn mx-icbtn--danger" data-mx-act="destroy" data-mx-confirm="¿Eliminar definitivamente? No se puede deshacer.">{!! $U::icon('trash') !!} Eliminar definitivamente</button>
            @endif
        @else
            <button type="button" class="mx-icbtn" data-mx-act="read" title="Marcar como leído">{!! $U::icon('check') !!} Leído</button>
            <button type="button" class="mx-icbtn" data-mx-act="unread" title="Marcar como no leído">{!! $U::icon('unread') !!} No leído</button>
            <details class="mx-dd">
                <summary class="mx-icbtn">{!! $U::icon('move') !!} Mover</summary>
                <div class="mx-dd-menu">
                    @foreach ($moveTargets as $r)
                        <button type="button" data-mx-act="move" data-folder="{{ $r['folder']->id }}" style="padding-left: {{ 9 + $r['depth'] * 12 }}px">{!! $U::icon($r['folder']->role) !!} {{ $r['label'] }}</button>
                    @endforeach
                </div>
            </details>
            <details class="mx-dd">
                <summary class="mx-icbtn">{!! $U::icon('tag') !!} Etiquetar</summary>
                <div class="mx-dd-menu">
                    @forelse ($labels as $label)
                        <button type="button" data-mx-act="label_add" data-label="{{ $label->id }}"><span class="mx-dot" style="--c: {{ $label->color }}"></span> {{ $label->name }}</button>
                    @empty
                        <span class="mx-dd-h">Sin etiquetas</span>
                    @endforelse
                    @if ($labels->count())
                        <hr><div class="mx-dd-h">Quitar etiqueta</div>
                        @foreach ($labels as $label)
                            <button type="button" data-mx-act="label_remove" data-label="{{ $label->id }}"><span class="mx-dot" style="--c: {{ $label->color }}"></span> {{ $label->name }}</button>
                        @endforeach
                    @endif
                </div>
            </details>
            <details class="mx-dd">
                <summary class="mx-icbtn">Clasificar</summary>
                <div class="mx-dd-menu">
                    @foreach (\App\Models\Mail\EmailThread::CATEGORIES as $ck => $cl)
                        <button type="button" data-mx-act="category" data-category="{{ $ck }}">{{ $cl }}</button>
                    @endforeach
                    <hr><button type="button" data-mx-act="category" data-category="">Sin clasificación</button>
                </div>
            </details>
            <button type="button" class="mx-icbtn mx-icbtn--danger" data-mx-act="trash" title="Enviar a la Papelera">{!! $U::icon('trash') !!} Papelera</button>
        @endif
    </div>
    @if ($threads->count())
        <label class="mx-selall"><input type="checkbox" data-mx-selall> Seleccionar todo lo visible</label>
    @endif
@endif

<div class="mx-rows" data-mx-rows>
    @forelse ($threads as $t)
        @php
            $isOn = $selected && (int) $selected->id === (int) $t->id;
            $party = $t->customer ? ['Cliente', trim(($t->customer->company ?: trim($t->customer->first_name . ' ' . $t->customer->last_name)))]
                : ($t->supplier ? ['Proveedor', $t->supplier->company_name ?: $t->supplier->contact_name]
                : ($t->lead ? ['Prospecto', $t->lead->contact_company ?: $t->lead->contact_name] : null));
        @endphp
        <div class="mx-row {{ $t->row_unread ? 'is-unread' : '' }} {{ $isOn ? 'is-active' : '' }}" data-mx-row="{{ $t->id }}">
            @if ($can['edit'])
                <label class="mx-row-check"><input type="checkbox" value="{{ $t->id }}" data-mx-check aria-label="Seleccionar «{{ $t->row_subject }}»"></label>
            @endif
            <a class="mx-row-link" href="{{ $mxUrl(['thread' => $t->id]) }}" data-mx-nav data-mx-open>
                <span class="mx-av" style="--h: {{ $U::avatarHue($t->row_avatar_key) }}" aria-hidden="true">{{ $U::initials($t->row_avatar_name) }}</span>
                <span class="mx-row-main">
                    <span class="mx-row-top">
                        <span class="mx-row-who">{{ $t->row_people }}@if ($t->row_count > 1) <em>({{ $t->row_count }})</em>@endif</span>
                        <span class="mx-row-date" title="{{ $U::longDate($t->row_at) }}">{{ $U::shortDate($t->row_at) }}</span>
                    </span>
                    <span class="mx-row-subj">{{ $t->row_subject }}</span>
                    <span class="mx-row-snip">{{ $t->row_snippet ?: ' ' }}</span>
                    <span class="mx-row-meta">@if ($t->row_draft)<span class="mx-tag mx-tag--draft">Borrador</span>@endif @if ($t->row_bounce)<span class="mx-tag mx-tag--bounce">No entregado</span>@endif @if ($t->category)<span class="mx-tag mx-tag--cat">{{ \App\Models\Mail\EmailThread::CATEGORIES[$t->category] ?? $t->category }}</span>@endif @foreach ($t->labels as $lb)<span class="mx-tag mx-tag--label" style="--c: {{ $lb->color }}">{{ $lb->name }}</span>@endforeach @if ($party)<span class="mx-tag mx-tag--party" title="{{ $party[0] }}">{!! $U::icon($party[0] === 'Proveedor' ? 'building' : 'user', 'mx-ic') !!} {{ $party[1] }}</span>@endif @if ($t->assignee)<span class="mx-tag mx-tag--who" title="Asignado a {{ $t->assignee->first_name }} {{ $t->assignee->last_name }}">{{ $U::initials($t->assignee->first_name . ' ' . $t->assignee->last_name) }}</span>@endif</span>
                </span>
            </a>
            <span class="mx-row-side">
                @if ($can['edit'])
                    <button type="button" class="mx-star {{ $t->row_starred ? 'is-on' : '' }}" data-mx-star="{{ $t->id }}" aria-pressed="{{ $t->row_starred ? 'true' : 'false' }}" title="{{ $t->row_starred ? 'Quitar destacado' : 'Destacar' }}">{!! $U::icon('star') !!}</button>
                @elseif ($t->row_starred)
                    <span class="mx-star is-on">{!! $U::icon('star') !!}</span>
                @endif
                @if ($t->row_attach)<span class="mx-clip" title="Con adjuntos">{!! $U::icon('clip') !!}</span>@endif
            </span>
        </div>
    @empty
        <div class="mx-empty">
            @if ($filters['q'] !== '' || $filters['unread'] || $filters['attach'] || $filters['mine'] || $filters['cat'])
                <b>No hay correos con estos filtros</b> Ajusta la búsqueda o quita filtros.
            @elseif ($importing)
                <b>Importando…</b> Los correos aparecerán aquí en cuanto se descarguen.
            @else
                <b>No hay correos aquí</b> {{ $ctx['title'] }} está vacía.
            @endif
        </div>
    @endforelse
</div>

@if ($threads->lastPage() > 1)
    <div class="mx-pager">
        <span>{{ number_format($threads->firstItem()) }}–{{ number_format($threads->lastItem()) }} de {{ number_format($threads->total()) }}</span>
        <div>
            @if ($threads->onFirstPage())
                <span class="mx-icbtn" aria-disabled="true" style="opacity:.45">Anteriores</span>
            @else
                <a class="mx-icbtn" href="{{ $mxUrl(['page' => $threads->currentPage() - 1], ['thread']) }}" data-mx-nav>Anteriores</a>
            @endif
            @if ($threads->hasMorePages())
                <a class="mx-icbtn" href="{{ $mxUrl(['page' => $threads->currentPage() + 1], ['thread']) }}" data-mx-nav>Siguientes</a>
            @else
                <span class="mx-icbtn" aria-disabled="true" style="opacity:.45">Siguientes</span>
            @endif
        </div>
    </div>
@endif
