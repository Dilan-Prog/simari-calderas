{{--
    Header único del panel (sin menú lateral). Diseño: página «1 · Header y navegación».
    Logo (clic = Inicio) · buscador compacto (Ctrl K) + botón Directorios · campana · perfil.
    El árbol de navegación viaja en línea (sin petición al cargar); sap-nav.js arma el menú
    compacto, el explorador (Árbol o Columnas) y las versiones de celular.
    Contrato: side-session-notes/contratos-fase6-navegacion.md (sección A).
--}}
@php

    $navUser = auth()->user();
    $navPayload = \App\Http\Controllers\Backend\Nav\NavPagesController::payload($navUser instanceof \App\Models\User ? $navUser : null);
    $navPrefs = $navPayload['prefs'];
    $navName = $navUser ? trim((string) ($navUser->full_name ?? '')) : '';
    if ($navName === '' && $navUser) $navName = (string) ($navUser->name ?? $navUser->email ?? '');
    $navInitials = collect(preg_split('/\s+/', $navName))->filter()->take(2)
        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $navRole = optional(optional($navUser)->role)->name_role_es ?: optional(optional($navUser)->role)->name_role;
    $navHome = \Illuminate\Support\Facades\Route::has('admin.nav.home') ? route('admin.nav.home') : route('admin.dashboard');
    $navNotif = \Illuminate\Support\Facades\Route::has('admin.notifications.feed');
    $navProfileUrl = ($navUser && \Illuminate\Support\Facades\Route::has('admin.users.show') && $navUser->hasPermission('users', 'view'))
        ? route('admin.users.show', $navUser->id) : null;
    $navPrefLabel = ($navPrefs['navMode'] === 'columnas' ? 'Columnas' : 'Árbol (una columna)') . ' · ' . ($navPrefs['iconStyle'] === 'carpetas' ? 'Carpetas' : 'Íconos');
@endphp
<header class="sapnav" id="sapNav" data-pos="{{ $navPrefs['position'] }}" data-mode="{{ $navPrefs['navMode'] }}"
        data-icons="{{ $navPrefs['iconStyle'] }}" data-role="{{ $navRole }}">
    <div class="sapnav__left">
        <a class="sapnav__logo" href="{{ $navHome }}" aria-label="Equiterm Industries — ir al inicio" title="Ir al inicio">
            <img src="{{ asset('images/logo/equiterm-logo-blanco-color-3x.png') }}" alt="" width="128" height="36">
        </a>
    </div>

    <div class="sapnav__center">
        <div class="sapnav__group" data-sapnav-group>
            <div class="sapnav__searchwrap">
                <label class="sapnav__search">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"/></svg>
                    <span class="sapnav__sr">Buscar en el panel</span>
                    <input type="search" class="sapnav__input" data-sapnav-input placeholder="Buscar módulo o acción…"
                           autocomplete="off" spellcheck="false" role="combobox" aria-expanded="false" aria-controls="sapNavMenu" aria-autocomplete="list">
                    <kbd class="sapnav__kbd" data-sapnav-kbd>Ctrl K</kbd>
                </label>
                <div class="sapnav__menu" id="sapNavMenu" role="listbox" aria-label="Resultados del buscador" hidden></div>
            </div>
            <button type="button" class="sapnav__dirs" data-sapnav-dirs aria-expanded="false" aria-haspopup="dialog" aria-label="Directorios">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2.5a1 1 0 0 1-.8-.4l-.9-1.2A1 1 0 0 0 15 3h-2a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM20 21a1 1 0 0 0 1-1v-3a1 1 0 0 0-1-1h-2.9a1 1 0 0 1-.88-.55l-.42-.85a1 1 0 0 0-.92-.6H13a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM3 5a2 2 0 0 0 2 2h3M3 3v13a2 2 0 0 0 2 2h3"/></svg>
                <span class="sapnav__dirs-label">Directorios</span>
                <svg class="sapnav__dirs-chev" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div class="sapnav__panel" data-sapnav-panel role="dialog" aria-label="Directorios del panel" hidden></div>
        </div>
    </div>

    <div class="sapnav__right">
        @stack('sapnav-tools')
        <button type="button" class="sapnav__bell" id="eqNotifBtn" title="Notificaciones" aria-label="Notificaciones" aria-haspopup="dialog" aria-expanded="false"
            @if($navNotif) data-feed-url="{{ route('admin.notifications.feed') }}" data-read-url="{{ route('admin.notifications.read') }}" data-prefs-url="{{ route('admin.notifications.prefs') }}" @else hidden @endif>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
            <span class="sapnav__bell-badge" id="eqNotifBadge" hidden>0</span>
        </button>
        <span class="sapnav__divider" aria-hidden="true"></span>
        <div class="sapnav__profile-wrap">
            <button type="button" class="sapnav__profile" data-sapnav-profile aria-haspopup="menu" aria-expanded="false" aria-label="Menú de perfil">
                <span class="sapnav__avatar">{{ $navInitials }}</span>
                <span class="sapnav__who">
                    <span class="sapnav__name">{{ $navName }}</span>
                    @if ($navRole)<span class="sapnav__role">{{ $navRole }}</span>@endif
                </span>
            </button>
            <div class="sapnav__pmenu" data-sapnav-pmenu role="menu" aria-label="Menú de perfil" hidden>
                <div class="sapnav__pmenu-head">
                    <span class="sapnav__pmenu-name">{{ $navName }}</span>
                    <span class="sapnav__pmenu-role">{{ $navRole }}</span>
                </div>
                @if ($navProfileUrl)
                    <a role="menuitem" class="sapnav__pitem" href="{{ $navProfileUrl }}">Mi perfil</a>
                @endif
                @if (\Illuminate\Support\Facades\Route::has('admin.nav.preferences'))
                    <a role="menuitem" class="sapnav__pitem sapnav__pitem--pref" href="{{ route('admin.nav.preferences') }}">
                        <span class="sapnav__pitem-title">Preferencias de navegación</span>
                        <span class="sapnav__pitem-sub" data-sapnav-preflabel>{{ $navPrefLabel }}</span>
                    </a>
                @endif
                <form method="POST" action="{{ route('logout') }}" class="sapnav__logout">
                    @csrf
                    <button type="submit" role="menuitem" class="sapnav__pitem sapnav__pitem--danger">Cerrar sesión</button>
                </form>
            </div>
        </div>
    </div>

    {{-- Celular: segunda fila con el buscador y Directorios (solo ícono, 44 px). --}}
    <div class="sapnav__mrow">
        <button type="button" class="sapnav__msearch" data-sapnav-msearch aria-label="Buscar módulo o acción">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"/></svg>
            <span>Buscar módulo o acción…</span>
        </button>
        <button type="button" class="sapnav__mdirs" data-sapnav-mdirs aria-label="Directorios">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2.5a1 1 0 0 1-.8-.4l-.9-1.2A1 1 0 0 0 15 3h-2a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM20 21a1 1 0 0 0 1-1v-3a1 1 0 0 0-1-1h-2.9a1 1 0 0 1-.88-.55l-.42-.85a1 1 0 0 0-.92-.6H13a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1ZM3 5a2 2 0 0 0 2 2h3M3 3v13a2 2 0 0 0 2 2h3"/></svg>
        </button>
    </div>

    <script type="application/json" id="sapNavData">@json($navPayload)</script>
</header>
