@extends('admin.layouts.master')

@section('title', 'Embudo de Venta · Configuración')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/funnel-settings.css') }}?v={{ @filemtime(public_path('css/admin/sap/funnel-settings.css')) }}">
@endpush

@php
    /*
     * Embudo de Venta · Configuración v2 (Embudo-configuracion.dc.html, 13 dic 2026): encabezado con estado y
     * resumen, pestañas por sección y tarjetas WhatsApp / Correo / Roles y visibilidad / Pipeline y etapas /
     * Tiempos de respuesta. Mismas claves que la configuración clásica (FunnelSettingsController).
     * funnel-settings.js lleva el formulario: cambios sin guardar, errores, Guardar (PUT), Cancelar cambios y
     * «Probar el correo». Contrato: side-session-notes/contratos-audiencias-config-embudo-sap.md (CFG).
     * No se portan: campo de comando, Nueva/Cambiar ventana, Temas, ni el aviso «Solo lectura» (propuesta: hoy
     * sin Embudo de Venta › Editar la página no abre).
     */
    $svg = function (string $d, int $size = 16, string $width = '2', string $stroke = 'currentColor', string $style = '') {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="' . $stroke . '" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . ($style ? ' style="' . $style . '"' : '') . '><path d="' . $d . '"></path></svg>';
    };
    $IC = [
        'save' => 'M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zM17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7M7 3v4a1 1 0 0 0 1 1h7',
        'undo' => 'M3 7v6h6M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13',
        'send' => 'm22 2-7 20-4-9-9-4ZM22 2 11 13',
        'chat' => 'M7.9 20A9 9 0 1 0 4 16.1L2 22Z',
        'mail' => 'M22 6l-10 7L2 6M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
        'board' => 'M6 5v11M12 5v6M18 5v14',
        'users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
        'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
        'lock' => 'M5 11h14a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2ZM7 11V7a5 5 0 0 1 10 0v4',
        'grid' => 'M3 3h7v7H3ZM14 3h7v7h-7ZM14 14h7v7h-7ZM3 14h7v7H3Z',
        'cloud' => 'M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z',
        'qr' => 'M3 3h5v5H3ZM16 3h5v5h-5ZM3 16h5v5H3ZM21 16h-3a2 2 0 0 0-2 2v3M21 21v.01M12 7v3a2 2 0 0 1-2 2H7M3 12h.01M12 3h.01M12 16v.01M16 12h1M21 12v.01M12 21v-1',
        'auto' => 'M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83',
        'ok' => 'M20 6 9 17l-5-5',
        'warn' => 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
    ];
    $config['icons'] = ['send' => $IC['send'], 'board' => $IC['board'], 'chat' => $IC['chat'], 'mail' => $IC['mail'], 'undo' => $IC['undo']];

    $actions = [
        ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 0, 'shortcut' => 'Ctrl+S', 'enabled' => false, 'tooltip' => 'No hay cambios por guardar'],
        ['id' => 'discard', 'label' => 'Cancelar cambios', 'icon' => 'undo', 'group' => 0, 'iconOnly' => false, 'enabled' => false, 'tooltip' => 'No hay cambios'],
        ['id' => 'test-mail', 'label' => 'Probar correo', 'icon' => 'file', 'group' => 1, 'tooltip' => 'Manda un correo de prueba con el remitente guardado'],
        ['id' => 'open-board', 'label' => 'Abrir el embudo', 'icon' => 'file', 'group' => 2, 'href' => $links['board'], 'tooltip' => 'Abrir el embudo'],
    ];
    if ($links['waAccounts']) {
        $actions[] = ['id' => 'wa-accounts', 'label' => 'Cuentas de WhatsApp', 'icon' => 'file', 'group' => 2, 'href' => $links['waAccounts'], 'tooltip' => 'Cuentas de WhatsApp'];
    }
    if ($links['mailAccounts']) {
        $actions[] = ['id' => 'mail-accounts', 'label' => 'Cuentas de correo', 'icon' => 'file', 'group' => 2, 'href' => $links['mailAccounts'], 'tooltip' => 'Cuentas de correo (Integraciones › Correo)'];
    }

    $senderAddr = $sender['address'] ?: '—';
    $savedFrom = trim((string) $state['from']);
    $waName = $savedAccount ? $savedAccount->name . ' · ' . ($savedAccount->isQr() ? 'QR' : 'API') : 'Automático';
    $tabs = [
        ['k' => 'todo', 'n' => 'Todas las secciones', 'icon' => $IC['grid']],
        ['k' => 'wa', 'n' => 'WhatsApp', 'icon' => $IC['chat']],
        ['k' => 'mail', 'n' => 'Correo', 'icon' => $IC['mail']],
        ['k' => 'roles', 'n' => 'Roles y visibilidad', 'icon' => $IC['users']],
        ['k' => 'pipe', 'n' => 'Pipeline y etapas', 'icon' => $IC['board']],
        ['k' => 'aten', 'n' => 'Atención', 'icon' => $IC['clock'], 'prop' => true],
    ];
    $propTitle = 'Se guarda aquí; el tablero todavía cuenta «Sin responder» a las 24 h fijas y «Requieren atención» = sin responder + tareas vencidas';
    $mailFields = [
        ['k' => 'from', 'id' => 'fld-from', 'l' => 'Correo desde el que se responde', 'type' => 'email', 'v' => $state['from'], 'ph' => $suggestion ?: 'administracion@tu-dominio.com', 'help' => 'Donde les llegan los correos a los clientes.'],
        ['k' => 'name', 'id' => 'fld-name', 'l' => 'Nombre que ve el cliente', 'type' => 'text', 'v' => $state['name'], 'ph' => config('app.name'), 'help' => 'Opcional.'],
        ['k' => 'user', 'id' => 'fld-user', 'l' => 'Usuario del buzón', 'type' => 'text', 'v' => $state['user'], 'ph' => 'Normalmente es el mismo correo', 'help' => 'Vacío = el mismo correo.'],
        ['k' => 'pass', 'id' => 'fld-pass', 'l' => 'Contraseña del buzón', 'type' => 'password', 'v' => '', 'ph' => $hasPass ? '•••••••• (vacío = conservar la actual)' : 'La contraseña de ese correo', 'help' => $hasPass ? 'Guardada y cifrada.' : 'Obligatoria la primera vez.'],
    ];
    $me = auth()->user();
@endphp

@section('content')
<x-sap.page
    title="Embudo de Venta · Configuración"
    :breadcrumb="[
        ['label' => 'Ventas', 'url' => null],
        ['label' => 'Embudo de Venta', 'url' => $links['board']],
        ['label' => 'Configuración', 'url' => null],
    ]"
    :actions="$actions"
    :back="$links['board']"
    :up="$links['board']"
    module="Ventas › Embudo de Venta › Configuración"
    find-scope="las secciones de la configuración"
    :status-meta="$savedAt ? 'guardado ' . $savedAt : null"
    :classic-url="$links['classic']">

    <div class="fcfg" data-funnel-settings>
        <script type="application/json" data-fcfg-config>{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

        <section class="fcfg-head" aria-label="Encabezado de la configuración">
            <div class="fcfg-head__row">
                <div class="fcfg-head__title">
                    <div class="fcfg-head__line">
                        <h1 class="fcfg-h1">Embudo de Venta · Configuración</h1>
                        <span class="fcfg-chip" data-chip style="color: #15803d; background: #e6f4ea;"><span class="fcfg-chip__dot" style="background: #16a34a;"></span><span data-chip-t>Guardado</span></span>
                    </div>
                    <span class="fcfg-head__sub">Con qué WhatsApp se atiende, desde qué correo se contesta y quién ve el embudo. Requiere el permiso <b>Embudo de Venta › Editar</b>.</span>
                </div>
                <div class="fcfg-sum">
                    <div class="fcfg-sum__i"><span class="fcfg-sum__l">WHATSAPP GUARDADO</span><span class="fcfg-sum__v" title="{{ $waName }}">{{ $waName }}</span></div>
                    <div class="fcfg-sum__i"><span class="fcfg-sum__l">RESPUESTAS SALEN DE</span><span class="fcfg-sum__v" title="{{ $senderAddr }}" style="color: {{ $usesDefault ? '#a16207' : '#17191c' }};">{{ $senderAddr }}</span></div>
                    <div class="fcfg-sum__i"><span class="fcfg-sum__l">ÚLTIMO CAMBIO</span><span class="fcfg-sum__v" title="{{ $savedAt ?: '—' }}">{{ $savedAt ?: '—' }}</span></div>
                </div>
            </div>
            <div class="fcfg-tabs" role="tablist" aria-label="Secciones de la configuración">
                @foreach ($tabs as $t)
                    <button type="button" class="fcfg-tab" role="tab" data-tab="{{ $t['k'] }}" aria-selected="{{ $t['k'] === 'todo' ? 'true' : 'false' }}">
                        {!! $svg($t['icon'], 15) !!}
                        {{ $t['n'] }}
                        @if (! empty($t['prop']))<span class="fcfg-prop" title="{{ $propTitle }}">propuesta</span>@endif
                        <span class="fcfg-tab__dot" data-tab-dot title="Cambios sin guardar en esta sección" hidden></span>
                        <span class="fcfg-tab__err" data-tab-err title="Campos con error" hidden></span>
                    </button>
                @endforeach
            </div>
        </section>

        <div class="fcfg-main">
            <div class="fcfg-banner fcfg-banner--err" role="alert" data-err-banner hidden>
                {!! $svg($IC['warn']) !!}
                <span class="fcfg-banner__t" data-err-banner-t></span>
                <button type="button" class="fcfg-sbtn fcfg-banner__go" data-go-err>Ir al error →</button>
            </div>
            @if ($okBanner)
                <div class="fcfg-banner fcfg-banner--ok" role="status" data-ok-banner>
                    {!! $svg($IC['ok'], 16, '2.4') !!}
                    <span class="fcfg-banner__t">{{ $okBanner }}</span>
                    <a href="{{ $links['board'] }}" class="fcfg-banner__back">Volver al embudo →</a>
                </div>
            @endif

            <div class="fcfg-grid" data-grid>

                {{-- WHATSAPP --}}
                <section class="fcfg-card" aria-labelledby="h-wa" data-sec="wa">
                    <div class="fcfg-card__h">
                        {!! $svg($IC['chat'], 15, '2', '#c2410c') !!}
                        <h2 id="h-wa" class="fcfg-card__t">WhatsApp para atender</h2>
                        @if ($links['waAccounts'])<a class="fcfg-lnk" href="{{ $links['waAccounts'] }}">Administrar cuentas →</a>@endif
                    </div>
                    <div class="fcfg-card__b">
                        <span class="fcfg-txt">Cuenta que usan el embudo y la bandeja de leads para escribir cuando el lead aún no tiene conversación. También es la primera que aparece en «Nuevo chat».</span>
                        <div class="fcfg-tbl" role="radiogroup" aria-label="WhatsApp para atender">
                            <div class="fcfg-tbl__h fcfg-wa" aria-hidden="true"><span></span><span>CUENTA</span><span>NÚMERO</span><span>TIPO</span><span>ESTADO</span></div>
                            <label class="fcfg-row fcfg-wa" data-wa-row="0">
                                <input type="radio" name="wa-acct" value="0" data-f="wa" @checked((int) $state['wa'] === 0) aria-label="Automático, la primera cuenta activa">
                                <span class="fcfg-wa__n"><b>Automático</b>@if ((int) $state['wa'] === 0)<span class="fcfg-saved" title="La que está guardada hoy">guardada</span>@endif</span>
                                <span class="fcfg-num">—</span>
                                <span class="fcfg-wa__ty" style="color: #4b5563;">{!! $svg($IC['auto'], 13) !!}La primera activa</span>
                                <span class="fcfg-wa__st" style="color: #4b5563;"><span class="fcfg-dot" style="background: #9ca3af;"></span>Según la cuenta</span>
                            </label>
                            @foreach ($accounts as $a)
                                @php
                                    $isQr = $a->isQr();
                                    $send = $a->canSend();
                                    $st = $isQr ? ($send ? 'Conectado' : 'Desconectado') : ($send ? 'Lista para enviar' : 'Sin credenciales');
                                    $type = $isQr ? 'WhatsApp QR' : 'API oficial';
                                @endphp
                                <label class="fcfg-row fcfg-wa" data-wa-row="{{ $a->id }}">
                                    <input type="radio" name="wa-acct" value="{{ $a->id }}" data-f="wa" @checked((int) $state['wa'] === $a->id) aria-label="{{ $a->name }}, {{ $a->phone_number ?: 'sin número' }}, {{ $type }}, {{ $st }}">
                                    <span class="fcfg-wa__n"><b title="{{ $a->name }}">{{ $a->name }}</b>@if ((int) $state['wa'] === $a->id)<span class="fcfg-saved" title="La que está guardada hoy">guardada</span>@endif</span>
                                    <span class="fcfg-num">{{ $a->phone_number ?: '—' }}</span>
                                    <span class="fcfg-wa__ty" style="color: {{ $isQr ? '#6d28d9' : '#1d4ed8' }};">{!! $svg($isQr ? $IC['qr'] : $IC['cloud'], 13) !!}{{ $type }}</span>
                                    <span class="fcfg-wa__st" style="color: {{ $send ? '#15803d' : '#b91c1c' }};"><span class="fcfg-dot" style="background: {{ $send ? '#16a34a' : '#dc2626' }};"></span>{{ $st }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="fcfg-warn" role="alert" data-wa-warn hidden>
                            {!! $svg($IC['warn'], 15, '2', 'currentColor', 'flex-shrink: 0; margin-top: 1px;') !!}
                            <span data-wa-warn-t></span>
                        </div>
                        <div class="fcfg-err-line" role="alert" data-msg="wa" hidden></div>
                        <span class="fcfg-note">Mientras esta cuenta pueda enviar, se escribe por ella; si no, por la cuenta de la conversación del lead. <b>API oficial:</b> plantillas y ventana de 24 h. <b>QR:</b> texto libre, sin plantillas; la sesión debe estar vinculada. Solo se listan cuentas activas.</span>
                    </div>
                </section>

                {{-- CORREO --}}
                <section class="fcfg-card" aria-labelledby="h-mail" data-sec="mail">
                    <div class="fcfg-card__h">
                        {!! $svg($IC['mail'], 15, '2', '#c2410c') !!}
                        <h2 id="h-mail" class="fcfg-card__t">Correo para responder</h2>
                        @if ($links['mailAccounts'])<a class="fcfg-lnk" href="{{ $links['mailAccounts'] }}">Cuentas de correo →</a>@endif
                    </div>
                    <div class="fcfg-card__b">
                        <div class="fcfg-sender">
                            <span>Hoy las respuestas salen de:</span>
                            <b>{{ $senderAddr }}</b>
                            <span class="fcfg-pill" style="color: {{ $usesDefault ? '#a16207' : '#15803d' }}; background: {{ $usesDefault ? '#fef3c7' : '#e6f4ea' }};">{{ $usesDefault ? 'Remitente general (no-reply)' : 'Buzón configurado' }}</span>
                        </div>
                        @if ($usesDefault)
                            <div class="fcfg-warn">
                                {!! $svg($IC['warn'], 15, '2', 'currentColor', 'flex-shrink: 0; margin-top: 1px;') !!}
                                <span>Mientras no captures el buzón, el cliente recibe las respuestas de <b>{{ $senderAddr }}</b> y no puede contestar a tu correo de atención.@if ($suggestion) Sugerido: <button type="button" class="fcfg-lnk fcfg-lnk--sugg" data-suggest="{{ $suggestion }}">usar {{ $suggestion }}</button>@endif</span>
                            </div>
                        @endif
                        <div class="fcfg-fields">
                            @foreach ($mailFields as $m)
                                <div class="fcfg-field">
                                    <label for="{{ $m['id'] }}" class="fcfg-label" data-lbl="{{ $m['k'] }}">{{ $m['l'] }}</label>
                                    <input id="{{ $m['id'] }}" class="fcfg-fld" type="{{ $m['type'] }}" value="{{ $m['v'] }}" data-f="{{ $m['k'] }}" placeholder="{{ $m['ph'] }}" autocomplete="{{ $m['k'] === 'pass' ? 'new-password' : 'off' }}" aria-invalid="false" aria-describedby="msg-{{ $m['k'] }}">
                                    <span id="msg-{{ $m['k'] }}" class="fcfg-msg" data-msg="{{ $m['k'] }}" data-help="{{ $m['help'] }}">{{ $m['help'] }}</span>
                                </div>
                            @endforeach
                        </div>
                        <span class="fcfg-note">El servidor, el puerto y el cifrado son los de Integraciones › Correo. La contraseña se guarda cifrada y nunca se vuelve a mostrar.</span>
                        @if ($savedFrom !== '')
                            <label class="fcfg-check"><input type="checkbox" data-f="clear">Quitar este buzón y usar el remitente general</label>
                        @endif
                        <div class="fcfg-test">
                            <span class="fcfg-sub">Probar el correo</span>
                            @if ($smtpProblem)
                                <div class="fcfg-warn">
                                    {!! $svg($IC['warn'], 15, '2', 'currentColor', 'flex-shrink: 0; margin-top: 1px;') !!}
                                    <span>{{ $smtpProblem }}</span>
                                </div>
                            @endif
                            <div class="fcfg-test__row">
                                <div class="fcfg-field fcfg-test__f">
                                    <label for="fld-test" class="sap-sr-only">Enviar la prueba a</label>
                                    <input id="fld-test" class="fcfg-fld" type="email" value="{{ $me->email ?? '' }}" data-test-to placeholder="Enviar la prueba a…" aria-invalid="false" aria-describedby="msg-test">
                                    <span id="msg-test" class="fcfg-msg" data-msg="test" data-help="Usa el remitente guardado ({{ $senderAddr }}).">Usa el remitente guardado ({{ $senderAddr }}).</span>
                                </div>
                                <button type="button" class="fcfg-sbtn" data-send-test>{!! $svg($IC['send'], 14) !!}Enviar prueba</button>
                            </div>
                            <span class="fcfg-last" data-last-test @if (! $lastTest) hidden @endif style="color: {{ $lastTest && $lastTest['ok'] ? '#15803d' : '#b91c1c' }};">{{ $lastTest['t'] ?? '' }}</span>
                        </div>
                    </div>
                </section>

                {{-- ROLES Y VISIBILIDAD --}}
                <section class="fcfg-card" aria-labelledby="h-roles" data-sec="roles">
                    <div class="fcfg-card__h">
                        {!! $svg($IC['users'], 15, '2', '#c2410c') !!}
                        <h2 id="h-roles" class="fcfg-card__t">Roles y visibilidad</h2>
                        @if ($links['roles'])<a class="fcfg-lnk" href="{{ $links['roles'] }}">Administrar en Roles →</a>@endif
                    </div>
                    <div class="fcfg-card__b">
                        <span class="fcfg-txt">El embudo tiene su propio permiso (antes colgaba de WhatsApp: ese permiso ya no lo abre). Se asigna por rol en Administración › Roles.</span>
                        <div class="fcfg-tbl">
                            <div class="fcfg-tbl__h fcfg-perm" aria-hidden="true"><span>PERMISO</span><span>QUÉ PERMITE</span><span>ROLES CON ÉL</span></div>
                            @foreach ($perms as $p)
                                <div class="fcfg-row fcfg-perm fcfg-row--auto"><b>{{ $p['n'] }}</b><span>{{ $p['d'] }}</span><span>{{ $p['r'] }}</span></div>
                            @endforeach
                        </div>
                        @php $visCols = 'minmax(0, 1fr)' . str_repeat(' 120px', max(1, $accounts->count())) . ' 130px'; @endphp
                        <div class="fcfg-vis">
                            <div class="fcfg-vis__h"><span class="fcfg-sub">Qué canales ve cada agente</span><span class="fcfg-prop" title="Hoy todos los que tienen el permiso ven todas las cuentas">propuesta</span></div>
                            <div class="fcfg-tbl" aria-disabled="true">
                                <div class="fcfg-tbl__h" aria-hidden="true" style="grid-template-columns: {{ $visCols }};">
                                    <span>AGENTE</span>
                                    @forelse ($accounts as $a)
                                        <span title="{{ $a->name }}">{{ mb_strtoupper($a->name) }} · {{ $a->isQr() ? 'QR' : 'API' }}</span>
                                    @empty
                                        <span>WHATSAPP</span>
                                    @endforelse
                                    <span>SOLO SUS LEADS</span>
                                </div>
                                @forelse ($agents as $r)
                                    <div class="fcfg-row fcfg-vis__r" style="grid-template-columns: {{ $visCols }};">
                                        <span class="fcfg-ag"><span class="fcfg-ag__i" style="background: {{ $r['bg'] }}; color: {{ $r['fg'] }};">{{ $r['ini'] }}</span><b>{{ $r['n'] }}</b></span>
                                        @forelse ($accounts as $a)
                                            <label class="fcfg-check"><input type="checkbox" checked disabled aria-label="{{ $r['n'] }} ve {{ $a->name }}">Ve</label>
                                        @empty
                                            <span>—</span>
                                        @endforelse
                                        <label class="fcfg-check"><input type="checkbox" disabled aria-label="{{ $r['n'] }} ve solo sus leads">Sí</label>
                                    </div>
                                @empty
                                    <div class="fcfg-row fcfg-vis__r" style="grid-template-columns: minmax(0, 1fr);"><span>—</span></div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </section>

                {{-- PIPELINE Y ETAPAS --}}
                <section class="fcfg-card" aria-labelledby="h-pipe" data-sec="pipe">
                    <div class="fcfg-card__h">
                        {!! $svg($IC['board'], 15, '2', '#c2410c') !!}
                        <h2 id="h-pipe" class="fcfg-card__t">Pipeline y etapas</h2>
                        @if ($links['pipelines'])<a class="fcfg-lnk" href="{{ $links['pipelines'] }}">Editar en Pipelines →</a>@endif
                    </div>
                    <div class="fcfg-card__b">
                        <span class="fcfg-txt">El embudo abre el pipeline de WhatsApp marcado como <b>predeterminado</b> en Pipelines; los demás se eligen arriba del tablero. Aquí solo se consulta.</span>
                        <div class="fcfg-fields">
                            <div class="fcfg-field">
                                <span class="fcfg-label">Pipeline predeterminado</span>
                                <span class="fcfg-locked">{!! $svg($IC['lock'], 13, '2', '#6b7280') !!}{{ $pipeline?->name ?? '—' }}</span>
                            </div>
                            <div class="fcfg-field">
                                <label for="fld-open" class="fcfg-label fcfg-label--flex">Al abrir el embudo <span class="fcfg-prop" title="Hoy siempre abre el predeterminado">propuesta</span></label>
                                <select id="fld-open" class="fcfg-fld fcfg-sel" disabled>
                                    <option value="pred" selected>Usar el predeterminado</option>
                                    <option value="ultimo">Recordar el último de cada usuario</option>
                                </select>
                            </div>
                        </div>
                        <div class="fcfg-tbl">
                            <div class="fcfg-tbl__h fcfg-stg" aria-hidden="true"><span>ETAPA (COLUMNA DEL TABLERO)</span><span>PROBABILIDAD</span><span>TIPO</span></div>
                            @forelse ($stages as $s)
                                <div class="fcfg-row fcfg-stg fcfg-row--28">
                                    <span class="fcfg-stg__n"><span class="fcfg-stg__ac" style="background: {{ $s['ac'] }};"></span><b>{{ $s['n'] }}</b></span>
                                    <span class="fcfg-num">{{ $s['p'] }}</span><span>{{ $s['t'] }}</span>
                                </div>
                            @empty
                                <div class="fcfg-row fcfg-stg fcfg-row--28"><span>—</span><span>—</span><span>—</span></div>
                            @endforelse
                        </div>
                    </div>
                </section>

                {{-- ATENCIÓN (propuesta: se guarda en funnel.sla.*) --}}
                <section class="fcfg-card fcfg-card--full" aria-labelledby="h-aten" data-sec="aten">
                    <div class="fcfg-card__h">
                        {!! $svg($IC['clock'], 15, '2', '#c2410c') !!}
                        <h2 id="h-aten" class="fcfg-card__t fcfg-card__t--auto">Tiempos de respuesta y «Requieren atención»</h2>
                        <span class="fcfg-prop" title="{{ $propTitle }}">propuesta</span>
                    </div>
                    <div class="fcfg-card__b fcfg-aten">
                        <div class="fcfg-fields fcfg-fields--start">
                            @foreach ([['slaH', 'fld-slah', 'Marcar «Sin responder» después de', 'Chip ámbar en la tarjeta. Hoy: 24 h fijas.'], ['slaRed', 'fld-slar', 'Pasar a rojo después de', 'Chip rojo y cuenta en «Requieren atención».']] as [$k, $id, $l, $help])
                                <div class="fcfg-field">
                                    <label for="{{ $id }}" class="fcfg-label" data-lbl="{{ $k }}">{{ $l }}</label>
                                    <span class="fcfg-hours"><input id="{{ $id }}" class="fcfg-fld fcfg-fld--num" type="number" min="1" max="168" value="{{ $state[$k] }}" data-f="{{ $k }}" aria-invalid="false" aria-describedby="msg-{{ $k }}"><span>horas</span></span>
                                    <span id="msg-{{ $k }}" class="fcfg-msg fcfg-msg--wrap" data-msg="{{ $k }}" data-help="{{ $help }}">{{ $help }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="fcfg-rules">
                            <span class="fcfg-label">Cuentan en el indicador «Requieren atención» del tablero</span>
                            <div class="fcfg-rules__g">
                                @foreach ($rules as $k => [$n, $d])
                                    <label class="fcfg-rule"><input type="checkbox" data-rule="{{ $k }}" @checked($state['rules'][$k] ?? false)><span><b>{{ $n }}</b> · {{ $d }}</span></label>
                                @endforeach
                            </div>
                            <span class="fcfg-err-line" role="alert" data-msg="rules" hidden></span>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/funnel-settings.js') }}?v={{ @filemtime(public_path('js/admin/sap/funnel-settings.js')) }}"></script>
@endpush
