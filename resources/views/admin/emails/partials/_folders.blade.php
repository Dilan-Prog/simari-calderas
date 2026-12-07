{{-- Panel izquierdo: buzón, Redactar, carpetas con conteos, vistas, categorías, etiquetas y sincronización. --}}
<div class="mx-acct">
    <b title="{{ $account->name }}">{{ $account->name }}</b>
    <span title="{{ $account->email }}">{{ $account->email }}</span>
</div>
@if ($can['create'])
    <a class="erp-btn erp-btn--primary mx-compose-btn" href="{{ route('admin.emails.compose', ['back' => url()->full()]) }}">{!! $U::icon('pen') !!} Redactar</a>
@endif

<nav aria-label="Carpetas del buzón">
    @forelse ($tree as $row)
        @php
            $f = $row['folder'];
            $cnt = $folderCounts[$f->id] ?? ['total' => 0, 'unread' => 0];
            $on = $ctx['type'] === 'folder' && (int) $ctx['key'] === (int) $f->id;
            // En Enviados / Borradores importa cuántos hay; en las demás, los no leídos.
            $showUnread = $cnt['unread'] > 0 && ! in_array($f->role, ['sent', 'drafts', 'trash', 'spam'], true);
            $serverTotal = (int) $f->total_count;
        @endphp
        <a class="mx-folder {{ $on ? 'is-on' : '' }} {{ $showUnread ? 'has-unread' : '' }} {{ $cnt['total'] ? '' : 'is-empty' }}"
           href="{{ route('admin.emails.index', ['folder' => $f->id]) }}" data-mx-nav data-mx-folder="{{ $f->id }}"
           style="padding-left: {{ 8 + $row['depth'] * 14 }}px"
           title="{{ $row['label'] }}: {{ $cnt['total'] }} {{ $cnt['total'] === 1 ? 'correo' : 'correos' }}{{ $cnt['unread'] ? ', ' . $cnt['unread'] . ' sin leer' : '' }}{{ $serverTotal > $cnt['total'] ? ' · ' . $serverTotal . ' en el servidor' : '' }}"
           @if ($on) aria-current="page" @endif>
            {!! $U::icon($f->role) !!}
            <span class="mx-folder-name">{{ $row['label'] }}</span>
            <span class="mx-cnt" data-mx-count="{{ $f->id }}">
                @if ($showUnread)<b>{{ $cnt['unread'] }}</b>@endif
                <span>{{ number_format($cnt['total']) }}</span>
            </span>
        </a>
    @empty
        <p class="mx-note">Aún no hay carpetas. Se cargan con la primera sincronización.</p>
    @endforelse
</nav>

<div class="mx-sec">Vistas</div>
@foreach (\App\Http\Controllers\Backend\Mail\Support\MailboxQuery::VIEWS as $vk => $vl)
    @php $on = $ctx['type'] === 'view' && $ctx['key'] === $vk; $n = $side['views'][$vk] ?? 0; @endphp
    <a class="mx-folder {{ $on ? 'is-on' : '' }} {{ $n ? '' : 'is-empty' }}" href="{{ route('admin.emails.index', ['view' => $vk]) }}" data-mx-nav @if ($on) aria-current="page" @endif>
        {!! $U::icon(['starred' => 'star', 'unread' => 'unread', 'attachments' => 'clip'][$vk]) !!}
        <span class="mx-folder-name">{{ $vl }}</span>
        <span class="mx-cnt"><span>{{ number_format($n) }}</span></span>
    </a>
@endforeach

<div class="mx-sec">Categorías</div>
@foreach (\App\Models\Mail\EmailThread::CATEGORIES as $ck => $cl)
    @php $on = $ctx['type'] === 'category' && $ctx['key'] === $ck; $n = $side['categories'][$ck] ?? 0; @endphp
    <a class="mx-folder {{ $on ? 'is-on' : '' }} {{ $n ? '' : 'is-empty' }}" href="{{ route('admin.emails.index', ['category' => $ck]) }}" data-mx-nav @if ($on) aria-current="page" @endif>
        {!! $U::icon('tag') !!}
        <span class="mx-folder-name">{{ $cl }}</span>
        <span class="mx-cnt"><span>{{ number_format($n) }}</span></span>
    </a>
@endforeach

<div class="mx-sec">
    Etiquetas
    @if ($can['settings'] && $integrationsUrl)<a href="{{ $integrationsUrl }}" title="Crear y editar etiquetas en Integraciones">Administrar</a>@endif
</div>
@forelse ($labels as $label)
    @php $on = $ctx['type'] === 'label' && (int) $ctx['key'] === (int) $label->id; $n = $side['labels'][$label->id] ?? 0; @endphp
    <a class="mx-folder {{ $on ? 'is-on' : '' }} {{ $n ? '' : 'is-empty' }}" href="{{ route('admin.emails.index', ['label' => $label->id]) }}" data-mx-nav @if ($on) aria-current="page" @endif>
        <span class="mx-dot" style="--c: {{ preg_match('/^#[0-9a-f]{3,8}$/i', $label->color) ? $label->color : '#6b7280' }}"></span>
        <span class="mx-folder-name">{{ $label->name }}</span>
        <span class="mx-cnt"><span>{{ number_format($n) }}</span></span>
    </a>
@empty
    <p class="mx-note" style="padding: 0 8px">Sin etiquetas todavía.</p>
@endforelse

<div class="mx-syncbox" data-mx-syncbox>
    <span data-mx-synced>Última sincronización {{ $account->last_synced_at ? 'hace ' . $account->last_synced_at->locale('es')->diffForHumans(null, true) : 'pendiente' }}</span>
    · <button type="button" data-mx-sync-btn>Sincronizar</button>
    @if ($pending ?? 0)
        <div class="mx-note" title="Cambios hechos aquí que el servidor de correo aún no confirma; se reintentan solos.">{{ $pending }} {{ $pending === 1 ? 'cambio pendiente' : 'cambios pendientes' }} de sincronizar con el servidor.</div>
    @endif
    @if ($account->last_error)
        <div class="mx-syncerr" role="status">
            Error de sincronización: {{ \Illuminate\Support\Str::limit($account->last_error, 160) }}
            @if ($can['settings'] && $integrationsUrl) <a href="{{ $integrationsUrl }}">Revisar buzón</a>@endif
        </div>
    @endif
</div>
