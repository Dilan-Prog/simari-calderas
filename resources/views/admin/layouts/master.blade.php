<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>@yield('title')</title>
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
    @vite(['resources/js/admin/sidebar.js'])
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
    @stack('styles')
    @if (request()->boolean('embed'))
        {{-- Modo incrustado (iframe dentro de un modal): sin menú lateral ni barra móvil. --}}
        <style>#adminSidebar, .sidebar-backdrop, .admin-mobile-bar, #adminNavOverlay { display: none !important; } .admin-main { margin-left: 0 !important; }</style>
        <script>
            /* Todo formulario de la página incrustada manda embed=1: así la redirección (KeepEmbedMode) sigue incrustada. */
            document.addEventListener('submit', function (e) {
                var f = e.target;
                if (!f || f.tagName !== 'FORM' || f.querySelector('input[name="embed"]')) return;
                var i = document.createElement('input');
                i.type = 'hidden'; i.name = 'embed'; i.value = '1';
                f.appendChild(i);
            }, true);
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

<body @class(['wf-embed' => request()->boolean('embed')])>
    <div class="admin-nav-overlay" id="adminNavOverlay">
        <div class="admin-spinner"></div>
    </div>

    @include('admin.layouts.sidebar')
    @include('admin.layouts.toast')
    <div class="eq-toasts" id="eqToasts" aria-live="polite" aria-atomic="false"></div>
    @include('admin.components._image_picker_modal')
    @include('admin.components._confirm_modal')
    <section class="admin-main">
        @include('admin.layouts.navbar')
        @yield('content')
    </section>
    @include('admin.layouts.scripts')
    @stack('scripts')
</body>
</html>
