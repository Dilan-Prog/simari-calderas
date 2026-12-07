@extends('admin.layouts.master')
@section('title', 'Gestión de correos - Admin')
@push('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700;800&display=swap">
    @vite(['resources/css/admin/pages/erp-core.css'])
    @include('admin.emails.partials._styles')
@endpush
@section('content')
    @php
        $U = \App\Http\Controllers\Backend\Mail\Support\MailUi::class;
        // URL de la bandeja conservando la vista actual; $set fija parámetros, $drop los quita.
        $query = request()->query();
        $mxUrl = function (array $set = [], array $drop = []) use ($query) {
            // Abrir una conversación conserva la página de la lista; cualquier otro cambio vuelve a la 1.
            $keepPage = array_key_exists('thread', $set) && ! in_array('page', $drop, true);
            $params = array_merge(\Illuminate\Support\Arr::except($query, $keepPage ? $drop : array_merge($drop, ['page'])), $set);
            return route('admin.emails.index', array_filter($params, fn ($v) => $v !== null && $v !== '' && $v !== false && $v !== 0));
        };
        $ctxFolderId = $ctx['type'] === 'folder' ? $ctx['key'] : null;
    @endphp

    <div class="mx-shell {{ $selected ? 'has-thread' : '' }}" data-mx
         data-mx-live="{{ route('admin.emails.live') }}" data-mx-fp="{{ $fingerprint }}"
         data-mx-bulk="{{ route('admin.emails.threads.bulk') }}" data-mx-destroy="{{ route('admin.emails.threads.destroy') }}"
         data-mx-sync="{{ route('admin.emails.sync') }}" data-mx-contacts="{{ route('admin.emails.contacts') }}"
         data-mx-ctx-folder="{{ $ctxFolderId }}">
        @if (session('success') || session('error'))
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    if (!window.eqToast) return;
                    @if (session('success')) window.eqToast({ type: 'ok', title: 'Listo', body: @json(session('success'), JSON_UNESCAPED_UNICODE), seconds: 4 }); @endif
                    @if (session('error')) window.eqToast({ type: 'err', title: 'No se pudo completar', body: @json(session('error'), JSON_UNESCAPED_UNICODE) }); @endif
                });
            </script>
        @endif

        <header class="mx-top">
            <button type="button" class="mx-icbtn mx-folders-btn" data-mx-folders-toggle aria-label="Carpetas" title="Carpetas">{!! $U::icon('menu') !!}</button>
            <h1 class="mx-title">Gestión de correos</h1>
            <form class="mx-search" method="GET" action="{{ route('admin.emails.index') }}" role="search" data-mx-search>
                @foreach ($ctxParams as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                @foreach (['unread', 'attach', 'mine', 'cat'] as $fk)
                    @if (! empty($filters[$fk]))<input type="hidden" name="{{ $fk }}" value="{{ $filters[$fk] === true ? 1 : $filters[$fk] }}">@endif
                @endforeach
                {!! $U::icon('search') !!}
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Buscar por asunto, remitente, destinatario o texto" aria-label="Buscar correos" autocomplete="off">
                <label class="mx-search-all" title="Buscar en todas las carpetas"><input type="checkbox" name="all" value="1" @checked($filters['all'])><span>Todo el buzón</span></label>
            </form>
            @if ($can['create'])
                <a class="erp-btn erp-btn--primary mx-top-compose" href="{{ route('admin.emails.compose', ['back' => url()->full()]) }}">{!! $U::icon('pen') !!}<span>Redactar</span></a>
            @endif
        </header>

        <div class="mx">
            <aside class="mx-folders" data-mx-pane="folders" aria-label="Carpetas">
                @include('admin.emails.partials._folders')
            </aside>
            <section class="mx-list" data-mx-pane="list" aria-label="Conversaciones">
                @include('admin.emails.partials._list')
            </section>
            <section class="mx-reader" data-mx-pane="reader" aria-label="Lectura">
                @include('admin.emails.partials._reader')
            </section>
        </div>
        <div class="mx-backdrop" data-mx-folders-toggle></div>
    </div>
@endsection
@push('scripts')
    @include('admin.emails.partials._scripts')
@endpush
