<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>@yield('title')</title>
    @php
        // Header SAP: único modo del panel (menú lateral retirado). Nunca en páginas incrustadas (?embed=1).
        $sapNavOn = ! request()->boolean('embed') && \App\Http\Controllers\Backend\Nav\NavPagesController::headerOn();
        $sapNavAssets = auth()->check() && ! request()->boolean('embed');
    @endphp
    @unless (request()->boolean('embed'))
        <script>
            /* Red de seguridad: si esta página carga dentro de la Ficha del lead del Embudo (iframe #wfLeadFrame) sin embed=1,
               se recarga incrustada antes de pintarse. Así ninguna acción vuelve a meter el panel completo, con su menú, en el modal. */
            (function () {
                try {
                    var fe = window.frameElement;
                    if (!fe || (fe.id !== 'wfLeadFrame' && !fe.hasAttribute('data-sap-embed-frame')) || /[?&]embed=1\b/.test(location.search)) return;
                    var u = new URL(location.href);
                    u.searchParams.set('embed', '1');
                    location.replace(u.toString());
                } catch (e) {}
            })();
        </script>
    @endunless
    <link rel="icon" type="image/x-icon" href="/favicon.ico" />
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png" />
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png" />
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png" />
    <link rel="preload" as="style"
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&display=swap"
        media="print" onload="this.media='all'">
    {{-- @vite(['resources/css/app.css', 'resources/js/app.js']) --}}
    @vite(['resources/css/admin/app.css'])
    @unless ($sapNavOn)
        @vite(['resources/js/admin/sidebar.js'])
    @endunless
    @vite(['resources/js/admin/image-picker.js'])
    @vite(['resources/js/admin/spec-name-autocomplete.js'])
    @vite(['resources/js/admin/link-picker.js'])
    @vite(['resources/js/admin/canonical-picker.js'])
    @vite(['resources/js/admin/variable-picker.js'])
    @vite(['resources/js/admin/rule-value-picker.js'])
    @vite(['resources/js/admin/notifications.js'])
    @if (\Illuminate\Support\Facades\Route::has('admin.launchpad.search'))
        <meta name="erp-search-url" content="{{ route('admin.launchpad.search') }}">
        @vite(['resources/css/admin/pages/erp-core.css', 'resources/js/admin/erp-palette.js', 'resources/js/admin/erp-ui.js'])
    @endif
    @if ($sapNavAssets)
        <link rel="stylesheet" href="{{ asset('css/admin/sap/sap-nav.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap-nav.css')) }}">
    @endif
    @stack('styles')
    @if (request()->boolean('embed'))
        {{-- Modo incrustado (iframe dentro de un modal): sin menú lateral ni barra móvil. --}}
        <style>#adminSidebar, .sidebar-backdrop, .admin-mobile-bar, #adminNavOverlay { display: none !important; } .admin-main { margin-left: 0 !important; }</style>
        <script>
            /* Todo formulario de la página incrustada manda embed=1: así la redirección (KeepEmbedMode) sigue incrustada. */
            (function () {
                function addEmbed(f) {
                    if (!f || f.tagName !== 'FORM' || f.querySelector('input[name="embed"]')) return;
                    var i = document.createElement('input');
                    i.type = 'hidden'; i.name = 'embed'; i.value = '1';
                    f.appendChild(i);
                }
                document.addEventListener('submit', function (e) { addEmbed(e.target); }, true);
                /* form.submit() (p. ej. los select de Etapa y Responsable con onchange) no dispara el evento submit. */
                var nativeSubmit = HTMLFormElement.prototype.submit;
                HTMLFormElement.prototype.submit = function () { addEmbed(this); return nativeSubmit.call(this); };
            })();
        </script>
    @endif
    <script>
        // Acomoda un menú desplegable (position:absolute) dentro del área de
        // contenido: sin esto, un menú anclado a la derecha de un botón que está
        // a la izquierda se abría por debajo de la barra lateral y se cortaba
        // (p. ej. "Columnas" en Productos / Editar en lote).
        window.fitDropdownToMain = function (menu) {
            if (!menu) return;
            menu.style.left = ''; menu.style.right = ''; menu.style.maxWidth = '';
            if (!menu.offsetParent) return; // cerrado
            var main = document.querySelector('.admin-main');
            var b = main ? main.getBoundingClientRect() : { left: 0, right: window.innerWidth };
            var pad = 12;
            var minL = Math.max(b.left, 0) + pad;
            var maxR = Math.min(b.right, window.innerWidth) - pad;
            menu.style.boxSizing = 'border-box';
            menu.style.maxWidth = Math.max(240, maxR - minL) + 'px';
            var r = menu.getBoundingClientRect();
            var left = parseFloat(getComputedStyle(menu).left) || 0;
            if (r.left < minL) { left += minL - r.left; }
            else if (r.right > maxR) { left -= Math.min(r.right - maxR, r.left - minL); }
            else { return; }
            menu.style.right = 'auto';
            menu.style.left = left + 'px';
        };
    </script>
    <style>
    .val-error-input,.val-error-select{border-color:#e3342f!important;box-shadow:0 0 0 2px rgba(227,52,47,.18)!important;}
    .val-error-msg{display:block;color:#e3342f;font-size:12px;margin-top:4px;font-weight:500;}
    </style>
</head>

<body @class(['wf-embed' => request()->boolean('embed'), 'sap-nav-on' => $sapNavOn])>
    <div class="admin-nav-overlay" id="adminNavOverlay">
        <div class="admin-spinner"></div>
    </div>

    @unless ($sapNavOn)
        @include('admin.layouts.sidebar')
    @endunless
    @include('admin.layouts.toast')
    <div class="eq-toasts" id="eqToasts" aria-live="polite" aria-atomic="false"></div>
    @include('admin.components._image_picker_modal')
    @include('admin.components._confirm_modal')
    <section class="admin-main">
        @if ($sapNavOn)
            @include('admin.layouts.sap-header')
        @else
            @include('admin.layouts.navbar')
        @endif
        @yield('content')
    </section>
    @include('admin.layouts.scripts')
    @if ($sapNavAssets)
        <script type="application/json" id="sapNavConfig">@json(\App\Http\Controllers\Backend\Nav\NavPagesController::config())</script>
        <script src="{{ asset('js/admin/sap/sap-nav.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-nav.js')) }}" defer
            data-sap-shell="{{ asset('js/admin/sap/sap-shell.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-shell.js')) }}"
            data-sap-css="{{ asset('css/admin/sap/sap.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap.css')) }}"></script>
    @endif
    @stack('scripts')
</body>
</html>
