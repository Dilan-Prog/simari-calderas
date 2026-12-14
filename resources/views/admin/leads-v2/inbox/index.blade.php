@extends('admin.layouts.master')

@section('title', $title . ' - Admin')

@push('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/sap.css') }}?v={{ @filemtime(public_path('css/admin/sap/sap.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/leads-inbox.css') }}?v={{ @filemtime(public_path('css/admin/sap/leads-inbox.css')) }}">
    @if ($audience ?? null)
        <link rel="stylesheet" href="{{ asset('css/admin/sap/leads-inbox-audience.css') }}?v={{ @filemtime(public_path('css/admin/sap/leads-inbox-audience.css')) }}">
    @endif
@endpush

@php
    /*
     * Inbox de correo / Inbox de entrada v2 — portada literal de InboxCorreo-vista.dc.html / InboxEntrada-vista.dc.html
     * (difieren solo en INBOX y en el bloque vacío «hasFlow»). Una vista para las dos: $box = correo|entrada.
     * Sin «Flujo del lead», «Accesos rápidos» ni «Lo que lleva este lead» (ninguno de los dos tableros los pinta)
     * ni la «Vista rápida» (solo se abría desde ellos). Lo dinámico lo pinta public/js/admin/sap/leads-inbox.js
     * con el JSON de InboxDataController; aquí van el marco, la barra de acciones y los estados vacíos iniciales.
     * ?embed=1 (Ficha del lead del Embudo): sin barra estándar, barra de acciones, ruta ni barra de estado.
     */
    $R = \Illuminate\Support\Facades\Route::class;
    $isCorreo = $box === 'correo';
    $headerOn = class_exists(\App\Http\Controllers\Backend\Nav\NavPagesController::class) && \App\Http\Controllers\Backend\Nav\NavPagesController::headerOn();
    $homeUrl = $R::has('admin.nav.home') && $headerOn ? route('admin.nav.home') : ($R::has('admin.dashboard') ? route('admin.dashboard') : url('/admin'));
    $leadsHome = \App\Support\SapLeadsUi::enabled() && $R::has('admin.leads-v2.index') ? route('admin.leads-v2.index') : route('admin.leads-inbox.index', ['inbox' => $box]);
    $user = auth()->user();
    $userName = $user ? trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) : '';
    $roleName = optional(optional($user)->role)->name_role_es ?: optional(optional($user)->role)->name_role;
    $hasDelete = $config['can']['delete'];
    $IC = [
        'userPlus' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM19 8v6M22 11h-6',
        'open' => 'M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6',
        'edit' => 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        'trash' => 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        'zap' => 'M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z',
        'moon' => 'M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z',
    ];
    // Barra de acciones del diseño (tb): Nuevo lead · Abrir ficha completa | Respuestas rápidas | Modo oscuro.
    // Editar y Eliminar los pide el contrato (ficha v2 de LIST y su diálogo); se pintan solo si existen.
    $bar = [
        ['id' => 'new', 'n' => 'Nuevo lead', 'icon' => $IC['userPlus'], 'pri' => true, 'tip' => 'Registrar lead manual', 'dis' => ! $config['can']['create']],
        ['id' => 'full', 'n' => 'Abrir ficha completa', 'icon' => $IC['open'], 'tip' => 'Selecciona un lead', 'dis' => true],
    ];
    if ($config['urls']['edit']) {
        $bar[] = ['id' => 'edit', 'n' => 'Editar', 'icon' => $IC['edit'], 'tip' => 'Editar el lead (ficha)', 'dis' => true];
    }
    if ($hasDelete) {
        $bar[] = ['id' => 'delete', 'n' => 'Eliminar', 'icon' => $IC['trash'], 'tip' => 'Eliminar: cierra la conversación (no se borra nada)', 'dis' => true, 'danger' => true];
    }
    $bar[] = ['id' => 'replies', 'n' => 'Respuestas rápidas', 'icon' => $IC['zap'], 'tip' => 'Configurar respuestas rápidas', 'sep' => true, 'dis' => ! $config['urls']['replies']];
    $bar[] = ['id' => 'dark', 'n' => 'Modo oscuro', 'icon' => $IC['moon'], 'tip' => 'Modo oscuro', 'sep' => true, 'iconOnly' => true, 'toggle' => true];
    $rows = $payload['rows'];
@endphp

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-shell.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-shell.js')) }}"></script>
    {{-- Lupa F4 compartida para los select[data-f4-select] (filtros, plantilla, etapa, responsable, tarea). --}}
    <script src="{{ asset('js/admin/sap/sap-f4.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-f4.js')) }}"></script>
    {{-- Calendario SAP compartido (DD/MM/AAAA) para input[data-sap-date] («Vence» de la tarea). --}}
    <script src="{{ asset('js/admin/sap/sap-datepicker.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-datepicker.js')) }}"></script>
    @unless ($embed)
        <script src="{{ asset('js/admin/sap/sap-stb.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-stb.js')) }}"></script>
    @endunless
    <script src="{{ asset('js/admin/sap/leads-inbox.js') }}?v={{ @filemtime(public_path('js/admin/sap/leads-inbox.js')) }}"></script>
    @if ($audience ?? null)
        <script src="{{ asset('js/admin/sap/leads-inbox-audience.js') }}?v={{ @filemtime(public_path('js/admin/sap/leads-inbox-audience.js')) }}"></script>
    @endif
@endpush

@section('content')
<div class="sap-page lvi {{ $embed ? 'lvi--embed' : '' }}" data-sap-page data-stb-scope data-lvi data-box="{{ $box }}">
    <span class="sap-sr-only" data-sap-title>{{ $title }}</span>

    @unless ($embed)
        <x-sap.standard-bar :title="$title" :back="$leadsHome" :up="$leadsHome" :exit="$homeUrl" find-scope="leads, conversación y ficha" />

        <div role="toolbar" aria-label="Acciones de la Bandeja de leads" class="lvi-bar">
            @foreach ($bar as $b)
                @if (! empty($b['sep']))<span aria-hidden="true" class="lvi-bar__sep"></span>@endif
                <button type="button" class="tb-btn {{ ! empty($b['pri']) && empty($b['dis']) ? 'pri' : '' }} {{ ! empty($b['danger']) ? 'tb-danger' : '' }} {{ ! empty($b['iconOnly']) ? 'tb-icon' : '' }}"
                        data-lvi-act="{{ $b['id'] }}" @if (! empty($b['dis'])) disabled @endif
                        aria-label="{{ $b['n'] }}" @if (! empty($b['toggle'])) aria-pressed="false" @endif>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $b['icon'] }}"></path></svg>
                    @if (empty($b['iconOnly']))<span>{{ $b['n'] }}</span>@endif
                    <span class="tb-tip" role="tooltip" data-lvi-tip>{{ $b['tip'] }}</span>
                </button>
            @endforeach
            <div class="lvi-bar__right">
                <nav aria-label="Ruta" class="lvi-crumbs">
                    <a class="crumb" href="{{ $R::has('admin.nav.directories') ? route('admin.nav.directories') : $homeUrl }}" title="Abrir Directorios en Ventas" data-sap-nav>Ventas</a>
                    <span aria-hidden="true" class="lvi-crumbs__sep">›</span>
                    <a class="crumb" href="{{ $leadsHome }}" title="Ir a la Bandeja de leads" data-sap-nav>Bandeja de Leads</a>
                    <span aria-hidden="true" class="lvi-crumbs__sep">›</span>
                    <b aria-current="page" class="lvi-crumbs__cur">{{ $title }}</b>
                </nav>
            </div>
        </div>
    @endunless

    {{-- Registrar lead manual (formulario flotante del diseño; guarda con admin.leads-inbox.store) --}}
    <form class="lvi-new" data-lvi-new hidden aria-label="Registrar lead manual" novalidate>
        <h2 class="lvi-new__h">Registrar lead manual</h2>
        <label class="lvi-lbl">Nombre<input class="lw-f lvi-inp" name="name" maxlength="150"></label>
        <label class="lvi-lbl">Teléfono<input class="lw-f lvi-inp" name="phone" maxlength="40"></label>
        <label class="lvi-lbl">Correo<input class="lw-f lvi-inp" name="email" maxlength="150"></label>
        <label class="lvi-lbl">Origen
            <select data-f4-select class="lw-f lvi-inp lvi-inp--sel" name="source">
                @foreach (\App\Models\Lead::SOURCES as $k => $label)
                    <option value="{{ $k }}" @selected($k === ($isCorreo ? 'correo' : 'manual'))>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="lvi-lbl">Notas<textarea class="lw-f lvi-inp lvi-inp--ta" name="notes" rows="3" maxlength="2000"></textarea></label>
        <span role="alert" class="lvi-err" data-lvi-new-err hidden></span>
        <div class="lvi-new__foot">
            <button type="button" class="lvi-btn" data-lvi-new-cancel>Cancelar</button>
            <button type="submit" class="lvi-btn lvi-btn--pri">Registrar</button>
        </div>
    </form>

    <section class="d-surf d-line lvi-head" aria-label="Encabezado de la bandeja">
        <h1 class="d-ink lvi-head__h">{{ $title }}</h1>
        <nav aria-label="Bandejas" class="d-chip lvi-seg" data-lvi-inboxes></nav>
        <div role="tablist" aria-label="Vista" class="d-chip lvi-seg">
            <button type="button" role="tab" aria-selected="true" class="lvi-seg__on">Bandeja</button>
            <button type="button" role="tab" aria-selected="false" class="d-txt lvi-seg__off" data-lvi-funnel title="Ir al Embudo de Venta" @unless ($config['urls']['funnel']) disabled @endunless>Embudo</button>
        </div>
        <div class="d-mut lvi-kpis" data-lvi-kpis>
            <span><strong>{{ $payload['kpis']['sin_atender'] }}</strong> sin atender</span>
            <span><strong class="d-ink">{{ $payload['kpis']['primera'] ?? '—' }}</strong> 1.ª respuesta</span>
        </div>
    </section>

    <div class="d-bg lvi-grid">
        {{-- Panel izquierdo: lista --}}
        <aside aria-label="Leads" class="d-surf d-line lvi-list" data-lvi-list>
            <div data-lvi-list-top></div>
            <nav aria-label="Conversaciones" class="lvi-rows" data-lvi-rows>
                @if (! count($rows))
                    <div class="lvi-empty"><b class="d-ink">No hay leads con estos filtros</b><span class="d-mut">Ajusta la búsqueda o el canal para ver más conversaciones.</span></div>
                @endif
            </nav>
        </aside>

        {{-- Panel central: conversación --}}
        <section aria-label="Conversación" class="d-surf lvi-conv" data-lvi-conv>
            @unless ($payload['selected'])
                <div class="lvi-nosel"><b class="d-ink">Selecciona un lead</b><span class="d-mut">Elige una conversación de la lista para ver su historial y responder.</span></div>
            @endunless
        </section>

        {{-- Panel derecho: ficha del lead --}}
        <aside aria-label="Datos del lead" class="d-bg d-line lvi-info" data-lvi-info></aside>
    </div>

    @unless ($embed)
        <footer class="sap-statusbar lvi-status" data-sap-statusbar data-tone="info" role="status" aria-label="Barra de estado" aria-live="polite">
            <div class="sap-statusbar__msg">
                <svg class="sap-statusbar__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path data-sap-status-icon d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01"/></svg>
                <span class="sap-statusbar__text" data-sap-status-text></span>
                <span class="sap-statusbar__acts" data-sap-status-actions></span>
            </div>
            <span class="sap-statusbar__meta">
                {{ $userName }}@if ($roleName) · {{ $roleName }}@endif · Ventas › Bandeja de Leads › {{ $title }} · <span data-lvi-urlq>?inbox={{ $box }}</span><span data-sap-status-extra></span> · Sincronizado <span data-sap-status-time></span>
            </span>
        </footer>
    @endunless

    <div data-lvi-modal></div>

    @if ($audience ?? null)
        {{--
            «Agregar a audiencia…» (InboxEntrada-vista / InboxCorreo-vista, bloque «Agregar a audiencia»): botón del encabezado
            de la Ficha del lead, chip «Seleccionar» + barra de selección múltiple y diálogo «¿A qué audiencia?».
            leads-inbox-audience.js clona las plantillas en la lista y la ficha (que pinta leads-inbox.js) y llena el diálogo.
            Solo con SapAudiencesUi::inboxAddEnabled(); apagado no se pinta nada de esto.
        --}}
        <div data-lvi-aud data-lvi-aud-cfg="{{ json_encode($audience, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" hidden>
            <template data-aud-tpl="head"><button type="button" class="lvi-aud-add" data-aud-open aria-haspopup="dialog" title="Agregar este lead a una audiencia personalizada">+ Agregar a audiencia…</button></template>
            <template data-aud-tpl="chip"><button type="button" class="lw-chip lvi-aud-chip" data-aud-sel aria-pressed="false" title="Marcar varios leads para agregarlos a una audiencia">Seleccionar</button></template>
            <template data-aud-tpl="bar"><div role="region" aria-label="Selección múltiple" class="lvi-aud-bar" data-aud-bar><b role="status" class="lvi-aud-bar__n" data-aud-n>0 leads seleccionados</b><button type="button" class="lw-mini lvi-aud-bar__all" data-aud-all>Marcar los 0</button><button type="button" class="lvi-aud-bulk" data-aud-bulk disabled aria-haspopup="dialog">Agregar a audiencia…</button></div></template>
            <template data-aud-tpl="ck"><span role="img" aria-label="Sin seleccionar" class="lvi-aud-ck" data-aud-ck><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg></span></template>
        </div>

        <div class="lvi-aud-dlg" data-aud-dlg hidden>
            <div class="lvi-aud-dlg__dim" data-aud-close></div>
            <form role="dialog" aria-modal="true" aria-labelledby="lvi-aud-t" class="lvi-aud-dlg__card" data-aud-form novalidate>
                <header class="lvi-aud-dlg__head">
                    <div><span class="lvi-aud-dlg__eyebrow" data-aud-eyebrow></span><h2 id="lvi-aud-t" class="lvi-aud-dlg__h">Agregar a audiencia</h2></div>
                    <button type="button" data-aud-close aria-label="Cerrar" class="lw-x lvi-aud-dlg__x">×</button>
                </header>
                <div class="lvi-aud-dlg__body">
                    <div class="lvi-aud-leads" data-aud-leads></div>
                    <div role="radiogroup" aria-label="¿A qué audiencia?" class="lvi-aud-modes">
                        <button type="button" role="radio" aria-checked="true" class="lvi-aud-mode" data-aud-mode="exist"><b>Audiencia existente</b><span>Elige una personalizada (F4)</span></button>
                        <button type="button" role="radio" aria-checked="false" class="lvi-aud-mode" data-aud-mode="new"><b>Nueva audiencia personalizada</b><span data-aud-new-sub>Se crea con este lead</span></button>
                    </div>
                    <div class="lvi-aud-exist" data-aud-pane="exist">
                        <label class="lvi-aud-q"><span class="lvi-aud-q__ic"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M21 21l-4.3-4.3"></path></svg></span><input class="lw-f lvi-aud-q__in" type="search" data-aud-q aria-label="Buscar audiencia (F4)" placeholder="Buscar audiencia (F4)…" autocomplete="off"></label>
                        <div class="lvi-aud-grid">
                            <div class="lvi-aud-grid__scroll">
                                <table role="grid" aria-label="Audiencias" class="lvi-aud-tbl">
                                    <thead><tr>
                                        <th scope="col" class="lvi-aud-tbl__dot"></th>
                                        <th scope="col">Audiencia</th>
                                        <th scope="col">Tipo</th>
                                        <th scope="col">Origen</th>
                                        <th scope="col" class="lvi-aud-tbl__n">Miembros</th>
                                    </tr></thead>
                                    <tbody data-aud-rows></tbody>
                                </table>
                                <div class="lvi-aud-none" data-aud-none hidden></div>
                            </div>
                        </div>
                        <span class="lvi-aud-hint">Las dinámicas no aceptan miembros a mano: sus miembros salen de reglas. <a href="#" data-aud-hub>Abrir Comunicación › Audiencias</a></span>
                    </div>
                    <div class="lvi-aud-new" data-aud-pane="new" hidden>
                        <label class="lvi-aud-lbl">Nombre de la audiencia <span class="lvi-aud-req">*</span><input class="lw-f lvi-aud-inp" data-aud-name maxlength="150" aria-invalid="false" placeholder="Ej. Seguimiento hoteles diciembre"></label>
                        <label class="lvi-aud-lbl">Descripción (opcional)<input class="lw-f lvi-aud-inp" data-aud-desc maxlength="1000"></label>
                        <p class="lvi-aud-p">Se crea como <b>Personalizada manual</b> con origen <b>{{ $audience['inbox'] }}</b>. Después puedes ligarla a una lista de correo en Comunicación › Audiencias.</p>
                    </div>
                    <p class="lvi-aud-note" data-aud-note hidden></p>
                    <span role="alert" class="lvi-aud-err" data-aud-err hidden></span>
                </div>
                <footer class="lvi-aud-dlg__foot">
                    <button type="button" class="lvi-aud-cancel" data-aud-close>Cancelar</button>
                    <button type="submit" class="lvi-aud-ok" data-aud-ok>Agregar a la audiencia</button>
                </footer>
            </form>
        </div>
    @endif

    <script type="application/json" data-lvi-boot>@json(['payload' => $payload, 'config' => $config], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)</script>
</div>

@if ($hasDelete)
    @include('admin.leads-v2.partials.delete-dialog', ['inbox' => $box])
@endif
@endsection
