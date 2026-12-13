@props([
    'title' => '',
    'breadcrumb' => [],
    'actions' => [],
    'mode' => null,
    'module' => 'Ecommerce › Productos',
    'back' => null,
    'classicUrl' => null,
    'status' => null,
    'statusTone' => 'ok',
])
@php
    /*
     * Página estilo SAP: header compacto, barra de acciones (44 px) con ruta
     * clicable, contenido y barra de estado (28 px). Contrato en
     * side-session-notes/contratos-sap-productos.md.
     */
    $user = auth()->user();
    $userName = $user ? trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) : '';
    if ($userName === '' && $user) $userName = $user->name ?? $user->email ?? '';
    $initials = collect(preg_split('/\s+/', trim($userName)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $roleName = optional(optional($user)->role)->name_role_es ?: optional(optional($user)->role)->name_role;

    // Acciones: sin permiso no se pintan; se agrupan para poner separadores.
    $visible = collect($actions)->filter(function ($a) use ($user) {
        if (empty($a['permission'])) return true;
        if (! $user) return false;
        [$m, $act] = array_pad((array) $a['permission'], 2, 'view');
        return $user->hasPermission($m, $act);
    })->values();
    $groups = $visible->groupBy(fn ($a) => (int) ($a['group'] ?? 0))->sortKeys();

    // Ruta: más de 3 niveles → se recortan los intermedios con «…».
    $crumbs = array_values($breadcrumb);
    $hidden = [];
    if (count($crumbs) > 3) {
        $hidden = array_slice($crumbs, 1, count($crumbs) - 2);
        $crumbs = [$crumbs[0], ['label' => '…', 'url' => null, 'more' => implode(' › ', array_column($hidden, 'label'))], $crumbs[count($crumbs) - 1]];
    }
    $modeLabel = ['ver' => 'ver', 'editar' => 'editar', 'crear' => 'crear'][$mode] ?? null;
@endphp
@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/admin/sap/sap.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/admin/sap/sap-shell.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-shell.js')) }}"></script>
        <script src="{{ asset('js/admin/sap/sap-f4.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-f4.js')) }}"></script>
        <script src="{{ asset('js/admin/sap/sap-tabs.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-tabs.js')) }}"></script>
    @endpush
@endonce
<div class="sap-page" data-sap-page @if($back) data-sap-back="{{ $back }}" @endif @if($mode) data-sap-mode="{{ $mode }}" @endif
     @if($status) data-sap-initial-status="{{ $status }}" data-sap-initial-tone="{{ $statusTone }}" @endif>
    <header class="sap-header">
        <span class="sap-header__title" data-sap-title>{{ $title }}</span>
        @if ($module)<span class="sap-header__module">{{ $module }}</span>@endif
        <span class="sap-header__spacer"></span>
        {{-- Con el header único (ui.sap_nav) el buscador ya está arriba: aquí no se repite. --}}
        @unless (\App\Http\Controllers\Backend\Nav\NavPagesController::headerOn())
            <button type="button" class="sap-header__search" data-sap-search title="Buscar módulo o documento">
                <x-sap.icon name="search" /><span>Buscar módulo o acción…</span><kbd>Ctrl K</kbd>
            </button>
        @endunless
        @if ($classicUrl)
            <a class="sap-header__switch" href="{{ $classicUrl }}{{ str_contains($classicUrl, '?') ? '&' : '?' }}clasica=1" data-sap-nav>Volver a la vista clásica</a>
        @endif
        {{-- Con el header único el usuario ya está arriba, en el menú del perfil. --}}
        @if ($user && ! \App\Http\Controllers\Backend\Nav\NavPagesController::headerOn())
            <span class="sap-header__user">
                <span class="sap-header__avatar" aria-hidden="true">{{ $initials }}</span>
                <span>{{ $userName }}</span>
                @if ($roleName)<span class="sap-header__role">· {{ $roleName }}</span>@endif
            </span>
        @endif
    </header>

    <nav class="sap-actionbar" aria-label="Acciones">
        <div class="sap-actionbar__buttons" role="toolbar">
            @foreach ($groups as $gi => $group)
                @if (! $loop->first)<span class="sap-actionbar__sep" aria-hidden="true"></span>@endif
                @foreach ($group as $a)
                    @php
                        $enabled = $a['enabled'] ?? true;
                        $enabledAttr = is_bool($enabled) ? ($enabled ? 'true' : 'false') : $enabled;
                        $cls = 'sap-btn' . (! empty($a['primary']) ? ' sap-btn--primary' : '') . (! empty($a['danger']) ? ' sap-btn--danger' : '');
                        $tip = $a['tooltip'] ?? $a['label'];
                    @endphp
                    <button type="button" class="{{ $cls }}"
                            data-sap-action="{{ $a['id'] }}"
                            data-sap-enabled="{{ $enabledAttr }}"
                            data-sap-tip="{{ $tip }}"
                            @if (! empty($a['shortcut'])) data-sap-shortcut="{{ $a['shortcut'] }}" @endif
                            @if (! empty($a['href'])) data-sap-href="{{ $a['href'] }}" @endif
                            @if (! empty($a['menu'])) data-sap-menu="{{ json_encode(array_values($a['menu'])) }}" aria-haspopup="menu" @endif
                            @if ($enabled === false || in_array($enabled, ['one', 'many', 'any'], true)) disabled aria-disabled="true" @endif
                            aria-label="{{ $a['label'] }}">
                        <x-sap.icon :name="$a['icon'] ?? $a['id']" />
                        <span class="sap-btn__label">{{ $a['label'] }}</span>
                        @if (! empty($a['menu']))<span class="sap-btn__caret" aria-hidden="true">▾</span>@endif
                        @if (! empty($a['badge']))<span class="sap-btn__badge">{{ $a['badge'] }}</span>@endif
                    </button>
                @endforeach
            @endforeach
        </div>
        <div class="sap-actionbar__crumbs">
            <ol class="sap-crumbs" aria-label="Ruta">
                @foreach ($crumbs as $c)
                    @if (! $loop->first)<li class="sap-crumbs__sep" aria-hidden="true">›</li>@endif
                    @if ($loop->last)
                        <li class="sap-crumbs__current" aria-current="page" title="{{ $c['label'] }}">{{ $c['label'] }}</li>
                    @elseif (! empty($c['more']))
                        <li class="sap-crumbs__more" title="{{ $c['more'] }}">…</li>
                    @elseif (! empty($c['url']))
                        <li><a href="{{ $c['url'] }}" data-sap-nav>{{ $c['label'] }}</a></li>
                    @else
                        <li>{{ $c['label'] }}</li>
                    @endif
                @endforeach
            </ol>
        </div>
    </nav>

    @isset($header)
        <div class="sap-objheader">{{ $header }}</div>
    @endisset

    <main class="sap-content">
        {{ $slot }}
    </main>

    <footer class="sap-statusbar" data-sap-statusbar data-tone="info" role="status" aria-live="polite">
        <div class="sap-statusbar__msg">
            <span class="sap-statusbar__dot" aria-hidden="true"></span>
            <span class="sap-statusbar__text" data-sap-status-text></span>
            <span data-sap-status-actions style="display:flex;gap:10px"></span>
        </div>
        <span class="sap-statusbar__meta">
            {{ $userName }}@if ($roleName) · {{ $roleName }}@endif · {{ $module }}@if ($modeLabel) · {{ $modeLabel }}@endif · Sincronizado <span data-sap-status-time></span>
        </span>
    </footer>
</div>
