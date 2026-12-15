@props([
    'title' => '',
    'breadcrumb' => [],
    'actions' => [],
    'mode' => null,
    'module' => 'Ecommerce › Productos',
    'back' => null,
    'up' => null,
    'exit' => null,
    'classicUrl' => null,
    'status' => null,
    'statusTone' => 'ok',
    'statusMeta' => null,
    'findScope' => 'en esta pantalla',
    'toolbarLabel' => null, // aria-label de la barra de acciones; por omisión «Acciones de {título}»
    'sapDates' => false,    // true: todo input[type=date] de la página se vuelve campo DD/MM/AAAA con calendario (sap-datepicker.js)
    'f4Selects' => false,   // true: todo <select> de la página se pinta con lupa F4 (SAP.f4.select), ver sap-f4.js
])
@php
    /*
     * Página estilo SAP, copiada del diseño aprobado (Modulo.dc.html y
     * ProductosVistaGeneral.dc.html): barra estándar (32 px) bajo el header,
     * barra de acciones (44 px) con la ruta a la derecha, contenido y barra de
     * estado (28 px). Sin fila de título oscura. Contratos en
     * side-session-notes/contratos-sap-productos.md y contratos-fidelidad-diseno.md.
     *
     * Acciones (props del arreglo): id, label, icon, group, primary, danger,
     * enabled (true|false|'one'|'many'|'any'), shortcut, tooltip, href, menu,
     * badge, permission y, nuevas y opcionales:
     *   iconOnly  → solo ícono (por omisión: back, undo, redo, refresh);
     *   segment   → las acciones contiguas con el mismo valor forman un
     *               control segmentado (por omisión view + edit = «Ver | Editar»).
     * Como en el diseño, el botón naranja relleno es solo Guardar habilitado:
     * «primary» en Crear/Ver/Editar se ignora.
     */
    $headerOn = \App\Http\Controllers\Backend\Nav\NavPagesController::headerOn();
    $user = auth()->user();
    $userName = $user ? trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) : '';
    if ($userName === '' && $user) $userName = $user->name ?? $user->email ?? '';
    $roleName = optional(optional($user)->role)->name_role_es ?: optional(optional($user)->role)->name_role;

    $R = \Illuminate\Support\Facades\Route::class;
    $homeUrl = $R::has('admin.nav.home') && $headerOn ? route('admin.nav.home') : ($R::has('admin.dashboard') ? route('admin.dashboard') : url('/admin'));

    // Acciones: sin permiso no se pintan.
    $visible = collect($actions)->filter(function ($a) use ($user) {
        if (empty($a['permission'])) return true;
        if (! $user) return false;
        [$m, $act] = array_pad((array) $a['permission'], 2, 'view');
        return $user->hasPermission($m, $act);
    })->values();

    // El diseño empieza siempre con «←» (Atrás, solo ícono).
    if (! $visible->contains(fn ($a) => ($a['id'] ?? null) === 'back')) {
        $visible->prepend(['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => -1000, 'shortcut' => 'Alt+←',
            'tooltip' => 'Atrás: regresa a la pantalla anterior', 'href' => $back ?: $homeUrl]);
    }

    // Ver | Editar: si la pantalla trae solo uno, el otro se pinta como el modo actual.
    $hasView = $visible->contains(fn ($a) => ($a['id'] ?? null) === 'view');
    $hasEdit = $visible->contains(fn ($a) => ($a['id'] ?? null) === 'edit');
    if ($hasEdit && ! $hasView && $mode === 'ver') {
        $i = $visible->search(fn ($a) => ($a['id'] ?? null) === 'edit');
        $e = $visible[$i];
        $visible->splice($i, 0, [['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => $e['group'] ?? 0, 'current' => true]]);
    } elseif ($hasView && ! $hasEdit && $mode === 'editar') {
        $i = $visible->search(fn ($a) => ($a['id'] ?? null) === 'view');
        $v = $visible[$i];
        $visible->splice($i + 1, 0, [['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => $v['group'] ?? 0, 'current' => true]]);
    }
    // Ver y Editar quedan juntos en el segmentado aunque la pantalla los separe.
    $vi = $visible->search(fn ($a) => ($a['id'] ?? null) === 'view');
    $ei = $visible->search(fn ($a) => ($a['id'] ?? null) === 'edit');
    if ($vi !== false && $ei !== false && abs($vi - $ei) > 1) {
        $editItem = $visible[$ei];
        $visible->forget($ei);
        $visible = $visible->values();
        $vi = $visible->search(fn ($a) => ($a['id'] ?? null) === 'view');
        $visible->splice($vi + 1, 0, [$editItem]);
    }

    $iconOnlyIds = ['back', 'undo', 'redo', 'refresh'];
    $standardIds = ['create', 'view', 'edit', 'copy', 'discard', 'undo', 'redo', 'delete', 'search', 'refresh', 'export', 'import', 'print', 'preview', 'back'];
    $segLabels = ['view' => 'Ver', 'edit' => 'Editar'];

    $groups = $visible->groupBy(fn ($a) => (int) ($a['group'] ?? 0))->sortKeys();

    // Arma la lista final con separadores y segmentos.
    $items = [];
    foreach ($groups as $group) {
        if ($items) $items[] = ['type' => 'sep'];
        $seg = null;
        foreach ($group as $a) {
            $segName = $a['segment'] ?? (in_array($a['id'], ['view', 'edit'], true) ? 'modo' : null);
            if ($segName) {
                if ($seg && $seg['name'] === $segName) { $items[$seg['at']]['opts'][] = $a; continue; }
                $items[] = ['type' => 'segment', 'name' => $segName, 'opts' => [$a]];
                $seg = ['name' => $segName, 'at' => count($items) - 1];
                continue;
            }
            $seg = null;
            $items[] = ['type' => 'btn', 'a' => $a];
        }
    }

    // Ruta: más de 3 niveles → se recortan los intermedios con «…».
    $crumbs = array_values($breadcrumb);
    $crumbPath = implode(' › ', array_column($crumbs, 'label'));
    if (count($crumbs) > 3) {
        $hidden = array_slice($crumbs, 1, count($crumbs) - 2);
        $crumbs = [$crumbs[0], ['label' => '…', 'url' => null, 'more' => implode(' › ', array_column($hidden, 'label'))], $crumbs[count($crumbs) - 1]];
    }

    // Barra estándar: Atrás → back o Inicio; Finalizar → vista general del módulo; Cancelar → Inicio.
    $current = url()->current();
    $upUrl = $up;
    if (! $upUrl) {
        foreach (array_reverse(array_slice(array_values($breadcrumb), 0, -1)) as $c) {
            if (! empty($c['url']) && rtrim($c['url'], '/') !== rtrim($current, '/')) { $upUrl = $c['url']; break; }
        }
    }
    $stbBack = $back ?: $homeUrl;
    $stbUp = $upUrl ?: $stbBack;
    $stbExit = $exit ?: $homeUrl;

    $modeLabel = ['ver' => 'Ver', 'editar' => 'Editar', 'crear' => 'Crear'][$mode] ?? null;
    $segChecked = ['view' => $mode === 'ver', 'edit' => $mode === 'editar'];
@endphp
@if ($sapDates)
    @push('styles')
        <meta name="sap-dates" content="1">
    @endpush
@endif
@if ($f4Selects)
    @push('styles')
        <meta name="sap-f4-selects" content="1">
    @endpush
@endif
@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/admin/sap/sap.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/admin/sap/sap-shell.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-shell.js')) }}"></script>
        <script src="{{ asset('js/admin/sap/sap-stb.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-stb.js')) }}"></script>
        <script src="{{ asset('js/admin/sap/sap-f4.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-f4.js')) }}"></script>
        <script src="{{ asset('js/admin/sap/sap-tabs.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-tabs.js')) }}"></script>
        <script src="{{ asset('js/admin/sap/sap-datepicker.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-datepicker.js')) }}"></script>
        <script src="{{ asset('js/admin/sap/sap-finance.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-finance.js')) }}"></script>
    @endpush
@endonce
<div class="sap-page" data-sap-page data-stb-scope @if($back) data-sap-back="{{ $back }}" @endif @if($mode) data-sap-mode="{{ $mode }}" @endif
     @if($status) data-sap-initial-status="{{ $status }}" data-sap-initial-tone="{{ $statusTone }}" @endif>
    {{-- El título no se pinta (el diseño no tiene fila de título); lo leen los avisos y «¿Desea guardar los cambios?». --}}
    <span class="sap-sr-only" data-sap-title>{{ $title }}</span>

    <x-sap.standard-bar :title="$title" :back="$stbBack" :up="$stbUp" :exit="$stbExit" :find-scope="$findScope" :search="! $headerOn" />

    <nav class="sap-actionbar" aria-label="Acciones">
        <div class="sap-actionbar__buttons" role="toolbar" aria-label="{{ $toolbarLabel ?: 'Acciones de ' . ($title ?: 'la pantalla') }}">
            @foreach ($items as $it)
                @if ($it['type'] === 'sep')
                    <span class="sap-actionbar__sep" aria-hidden="true"></span>
                @elseif ($it['type'] === 'segment')
                    <div class="sap-seg" role="radiogroup" aria-label="{{ $it['name'] === 'modo' ? 'Abrir ficha en modo' : $it['name'] }}">
                        @foreach ($it['opts'] as $a)
                            @php
                                $enabled = $a['enabled'] ?? true;
                                $enabledAttr = is_bool($enabled) ? ($enabled ? 'true' : 'false') : $enabled;
                                $checked = ! empty($a['current']) || ($segChecked[$a['id']] ?? false);
                                $label = $segLabels[$a['id']] ?? $a['label'];
                                $tip = $a['tooltip'] ?? $a['label'];
                            @endphp
                            <button type="button" class="sap-seg__opt" role="radio" aria-checked="{{ $checked ? 'true' : 'false' }}"
                                    @unless ($checked)
                                        data-sap-action="{{ $a['id'] }}" data-sap-enabled="{{ $enabledAttr }}"
                                        @if (! empty($a['shortcut'])) data-sap-shortcut="{{ $a['shortcut'] }}" @endif
                                        @if (! empty($a['href'])) data-sap-href="{{ $a['href'] }}" @endif
                                        @if ($enabled === false || in_array($enabled, ['one', 'many', 'any'], true)) disabled aria-disabled="true" @endif
                                    @endunless
                                    data-sap-tip="{{ $checked ? 'Modo actual: ' . mb_strtolower($label) : $tip }}"
                                    aria-label="{{ $label }}">
                                <x-sap.icon :name="$a['icon'] ?? $a['id']" class="sap-btn__icon sap-seg__icon" />
                                <span class="sap-btn__label">{{ $label }}</span>
                            </button>
                        @endforeach
                    </div>
                @else
                    @php
                        $a = $it['a'];
                        $enabled = $a['enabled'] ?? true;
                        $enabledAttr = is_bool($enabled) ? ($enabled ? 'true' : 'false') : $enabled;
                        $isPrimary = $a['id'] === 'save' || (! empty($a['primary']) && ! in_array($a['id'], $standardIds, true));
                        $iconOnly = array_key_exists('iconOnly', $a) ? (bool) $a['iconOnly'] : in_array($a['id'], $iconOnlyIds, true);
                        $cls = 'sap-btn' . ($isPrimary ? ' sap-btn--primary' : '') . (! empty($a['danger']) || $a['id'] === 'delete' ? ' sap-btn--danger' : '') . ($iconOnly ? ' sap-btn--icon' : '');
                        $tip = $a['tooltip'] ?? $a['label'];
                    @endphp
                    <button type="button" class="{{ $cls }}"
                            data-sap-action="{{ $a['id'] }}"
                            data-sap-enabled="{{ $enabledAttr }}"
                            data-sap-tip="{{ $tip }}"
                            @if (! empty($a['shortcut'])) data-sap-shortcut="{{ $a['shortcut'] }}" @endif
                            @if (! empty($a['href'])) data-sap-href="{{ $a['href'] }}" @endif
                            @if (! empty($a['menu'])) data-sap-menu="{{ json_encode(array_values($a['menu'])) }}" aria-haspopup="menu" aria-expanded="false" @endif
                            @if ($enabled === false || in_array($enabled, ['one', 'many', 'any'], true)) disabled aria-disabled="true" @endif
                            aria-label="{{ $a['label'] }}">
                        <x-sap.icon :name="$a['icon'] ?? $a['id']" />
                        <span class="sap-btn__label">{{ $a['label'] }}</span>
                        @if (! empty($a['menu']))<x-sap.icon name="chevron-down" class="sap-btn__caret" />@endif
                        @if (! empty($a['badge']))<span class="sap-btn__badge">{{ $a['badge'] }}</span>@endif
                    </button>
                @endif
            @endforeach
        </div>
        <div class="sap-actionbar__crumbs">
            <ol class="sap-crumbs" aria-label="Ruta" title="{{ $crumbPath }}">
                @foreach ($crumbs as $c)
                    @if (! $loop->first)<li class="sap-crumbs__sep" aria-hidden="true">›</li>@endif
                    @if ($loop->last)
                        <li class="sap-crumbs__current" aria-current="page" title="{{ $c['label'] }}">{{ $c['label'] }}</li>
                    @elseif (! empty($c['more']))
                        <li class="sap-crumbs__more" title="{{ $c['more'] }}">…</li>
                    @elseif (! empty($c['url']))
                        <li><a class="sap-crumbs__link" href="{{ $c['url'] }}" data-sap-nav>{{ $c['label'] }}</a></li>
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

    <footer class="sap-statusbar" data-sap-statusbar data-tone="info" role="status" aria-label="Barra de estado" aria-live="polite">
        <div class="sap-statusbar__msg">
            <svg class="sap-statusbar__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path data-sap-status-icon d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01"/></svg>
            <span class="sap-statusbar__text" data-sap-status-text></span>
            <span class="sap-statusbar__acts" data-sap-status-actions></span>
        </div>
        <span class="sap-statusbar__meta">
            {{ $userName }}@if ($roleName) · {{ $roleName }}@endif · {{ $crumbPath ?: $module }}@if ($modeLabel) · {{ $modeLabel }}@endif<span data-sap-status-extra>@if ($statusMeta) · {{ $statusMeta }}@endif</span> · Sincronizado <span data-sap-status-time></span>
        </span>
    </footer>
</div>
