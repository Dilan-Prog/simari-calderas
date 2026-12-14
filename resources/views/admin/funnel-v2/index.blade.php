@extends('admin.layouts.master')

@section('title', 'Embudo de Venta · Vista general')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/funnel.css') }}?v={{ @filemtime(public_path('css/admin/sap/funnel.css')) }}">
@endpush

@php
    /*
     * Embudo de Venta v2 — Vista general (Embudo-vista.dc.html, aprobado el 13 dic 2026): encabezado con embudo,
     * cuentas de WhatsApp y 5 KPIs; buscador, responsable, orden, Tablero | Lista; chips de filtro y de canal;
     * tablero por etapa (arrastrar mueve la tarjeta) y la «Ficha del lead» en modal (la Bandeja de leads
     * incrustada con embed=1). Las tarjetas, columnas, KPIs y chips los pinta funnel-board.js con los datos de
     * $config (los mismos del Embudo clásico). Contrato: side-session-notes/contratos-leads-embudo-sap.md (FUNNEL).
     * No se portan: campo de comando, Nueva/Cambiar ventana, Temas ni las etiquetas «propuesta» del prototipo.
     */
    $u = $config['urls'];
    $hasBoard = $pipeline && $stages->isNotEmpty();
    $meId = auth()->id();
    $agentMenu = $agentsMenu->map(fn ($a) => [(string) $a['id'], $a['name'] . ((int) $a['id'] === (int) $meId ? ' (yo)' : ''), $a['load'] . ' abiertos'])->values()->all();
    $agentMenu[] = ['none', 'Sin asignar', ''];
    $actions = [
        ['id' => 'new-chat', 'label' => 'Nuevo chat', 'icon' => 'create', 'group' => 0, 'primary' => true, 'shortcut' => 'N',
            'enabled' => (bool) $hasBoard, 'tooltip' => $hasBoard ? 'Nuevo chat' : 'Primero configura un embudo con etapas'],
        ['id' => 'inbox', 'label' => 'Abrir bandeja', 'icon' => 'view', 'group' => 0, 'href' => $u['inbox'], 'tooltip' => 'Abrir bandeja'],
        ['id' => 'quote', 'label' => 'Crear cotización', 'icon' => 'file', 'group' => 1, 'enabled' => false, 'tooltip' => 'Abre una tarjeta primero'],
        ['id' => 'deal', 'label' => 'Convertir en negocio', 'icon' => 'file', 'group' => 1, 'enabled' => false, 'tooltip' => 'Abre una tarjeta primero'],
        ['id' => 'assign', 'label' => 'Asignar', 'icon' => 'create', 'group' => 1, 'enabled' => false, 'tooltip' => 'Abre una tarjeta primero', 'menu' => $agentMenu],
        ['id' => 'settings', 'label' => 'Configuración', 'icon' => 'settings', 'group' => 2, 'permission' => ['sales-funnel', 'edit'],
            'tooltip' => 'Configuración del embudo: WhatsApp y correo'],
        ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 3, 'iconOnly' => true, 'shortcut' => 'F5', 'tooltip' => 'Actualizar'],
        ['id' => 'export', 'label' => 'Exportar', 'icon' => 'download', 'group' => 3, 'iconOnly' => true, 'tooltip' => 'Exportar'],
        ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 3, 'iconOnly' => true, 'tooltip' => 'Imprimir'],
    ];
    $svg = function (string $d, int $size = 14, string $width = '2', string $stroke = 'currentColor') {
        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="' . $stroke . '" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"></path></svg>';
    };
    $I = [
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        'board' => 'M6 5v11M12 5v6M18 5v14',
        'list' => 'M3 12h.01M3 18h.01M3 6h.01M8 12h13M8 18h13M8 6h13',
        'cloud' => 'M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z',
        'qr' => 'M3 3h5v5H3ZM16 3h5v5h-5ZM3 16h5v5H3ZM21 16h-3a2 2 0 0 0-2 2v3M21 21v.01M12 7v3a2 2 0 0 1-2 2H7M3 12h.01M12 3h.01M12 16v.01M16 12h1M21 12v.01M12 21v-1',
        'x' => 'M18 6 6 18M6 6l12 12',
    ];
    $kpiLabels = ['VALOR EN EMBUDO', 'PRONÓSTICO PONDERADO', 'VENTAS CERRADAS', 'REQUIEREN ATENCIÓN', 'VENTANAS 24 H ABIERTAS'];
    $total = count($config['items']);
    // «Configuración» (Embudo-vista.dc.html): la v2 si su interruptor está encendido para el usuario; si no, la clásica. Exige sales-funnel,edit.
    $cfgV2 = \App\Support\SapFunnelUi::settingsEnabled() && \Illuminate\Support\Facades\Route::has('admin.funnel-v2.settings.edit');
    $cfgUrl = auth()->user()?->hasPermission('sales-funnel', 'edit') ? ($cfgV2 ? route('admin.funnel-v2.settings.edit') : $u['settingsClassic']) : null;
@endphp

@section('content')
<x-sap.page
    title="Embudo de Venta"
    :breadcrumb="[
        ['label' => 'Ventas', 'url' => null],
        ['label' => 'Embudo de Venta', 'url' => null],
    ]"
    :actions="$actions"
    module="Ventas › Embudo de Venta"
    find-scope="tarjetas y filas"
    :status-meta="$total . ' ' . ($total === 1 ? 'contacto' : 'contactos')"
    :classic-url="route('admin.whatsapp-funnel.index')">

    <div class="fv2" data-funnel-v2>
        <script type="application/json" data-funnel-config>{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

        <section class="fv2-head" aria-label="Encabezado del Embudo de Venta">
            <div class="fv2-head__row">
                <div class="fv2-head__title">
                    <div class="fv2-head__line">
                        <h1 class="fv2-h1">Embudo de Venta</h1>
                        <label for="fv2-pipe" class="sap-sr-only">Embudo</label>
                        <select data-f4-select id="fv2-pipe" class="fv2-fld fv2-pipe" data-pipeline>
                            @forelse ($pipelines as $p)
                                <option value="{{ $p->id }}" @selected($pipeline && $pipeline->id === $p->id)>{{ $p->name }}{{ $p->is_default ? ' (predeterminado)' : '' }}</option>
                            @empty
                                <option value="">Sin embudos configurados</option>
                            @endforelse
                        </select>
                    </div>
                    <span class="fv2-head__sub">Conversaciones de WhatsApp y demás contactos por etapa · arrastra una tarjeta para moverla · <span data-total>{{ $total }} {{ $total === 1 ? 'contacto' : 'contactos' }}</span></span>
                </div>
                <div class="fv2-accts" aria-label="Cuentas de WhatsApp del embudo" data-accts>
                    @forelse ($config['accounts'] as $a)
                        <span class="fv2-acct" data-acct="{{ $a['id'] }}" title="{{ $a['name'] }}{{ $a['phone'] ? ' · ' . $a['phone'] : '' }} · {{ $a['label'] }} ({{ $a['isQr'] ? 'texto libre, sin plantillas' : 'plantillas y ventana de 24 h' }})">
                            <span class="fv2-acct__dot" style="background: {{ $a['canSend'] ? '#16a34a' : '#dc2626' }};"></span>
                            {!! $svg($a['isQr'] ? $I['qr'] : $I['cloud'], 14, '2', $a['isQr'] ? '#6d28d9' : '#1d4ed8') !!}
                            <b>{{ $a['name'] }}</b> · {{ $a['label'] }} · {{ $a['canSend'] ? 'conectado' : 'desconectado' }}
                            <span class="fv2-acct__pref" data-pref @if (! $a['preferred']) hidden @endif>preferida</span>
                        </span>
                    @empty
                        <span class="fv2-acct" title="No hay cuentas de WhatsApp activas"><span class="fv2-acct__dot" style="background: #9ca3af;"></span><b>WhatsApp</b> · sin configurar</span>
                    @endforelse
                    @if ($cfgUrl)
                        <a class="fv2-lnk" href="{{ $cfgUrl }}" title="Embudo de Venta › Configuración: WhatsApp, correo para responder y visibilidad" style="height: 30px; display: inline-flex; align-items: center; gap: 6px; padding: 0 10px; border: 1px solid #e6e8eb; border-radius: 999px; background: #ffffff; font: 600 12px Inter, sans-serif;">{!! $svg('M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4', 14) !!}Configuración</a>
                    @endif
                </div>
            </div>
            <div class="fv2-kpis" data-kpis aria-label="Indicadores">
                @foreach ($kpiLabels as $l)
                    <div class="fv2-kpi">
                        <span class="fv2-kpi__l">{{ $l }}</span>
                        <span class="fv2-kpi__v">—</span>
                        <span class="fv2-kpi__s">—</span>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="fv2-main">
            <div class="fv2-tools">
                <label class="fv2-search">
                    {!! $svg($I['search'], 15, '2', '#6b7280') !!}
                    <input class="fv2-fld" type="search" data-q aria-label="Buscar nombre, número, empresa o producto" placeholder="Buscar nombre, número, empresa o producto">
                </label>
                <select data-f4-select class="fv2-fld fv2-sel" data-agent aria-label="Responsable">
                    <option value="">Todos los responsables</option>
                    @foreach ($agentsMenu as $a)
                        <option value="{{ $a['id'] }}">{{ $a['name'] }}</option>
                    @endforeach
                    <option value="none">Sin asignar</option>
                </select>
                <select data-f4-select class="fv2-fld fv2-sel" data-sort aria-label="Ordenar">
                    <option value="reciente">Más recientes</option>
                    <option value="valor">Mayor valor</option>
                    <option value="espera">Más tiempo sin respuesta</option>
                </select>
                <div class="fv2-views" role="group" aria-label="Vista">
                    <button type="button" class="fv2-seg" data-view="board" aria-pressed="true">{!! $svg($I['board']) !!}Tablero</button>
                    <button type="button" class="fv2-seg" data-view="list" aria-pressed="false">{!! $svg($I['list']) !!}Lista</button>
                </div>
                <span class="fv2-legend"><b>Tarjeta:</b> último mensaje · canal API o QR · sin responder · ventana 24 h · valor · responsable</span>
            </div>
            <div class="fv2-chips" role="group" aria-label="Filtros rápidos" data-chips></div>

            <div class="fv2-area">
                @if ($hasBoard)
                    <div class="fv2-board fv2-scr" aria-label="Tablero por etapas" data-board>
                        <div class="fv2-cols" data-cols></div>
                    </div>
                    <div class="fv2-list fv2-scr" data-list hidden>
                        <table class="fv2-tbl">
                            <thead>
                                <tr>
                                    <th>CONTACTO</th><th>ETAPA</th><th>CANAL</th><th class="r">VALOR</th><th>RESPONSABLE</th><th>VENTANA 24 H</th><th>SIN RESPONDER</th><th>PRÓXIMA ACTIVIDAD</th>
                                </tr>
                            </thead>
                            <tbody data-rows></tbody>
                        </table>
                        <div class="fv2-none" data-no-rows hidden>Ningún contacto coincide con los filtros.</div>
                    </div>
                @elseif ($pipeline)
                    <div class="fv2-note" data-empty-note>
                        <b>Este embudo no tiene etapas</b>
                        <span>Crea sus etapas en @if ($u['pipelines'])<a class="fv2-lnk" href="{{ $u['pipelines'] }}">Pipelines</a>@else Pipelines @endif.</span>
                    </div>
                @else
                    <div class="fv2-note" data-empty-note>
                        <b>No hay embudos de WhatsApp configurados</b>
                        <span>Crea un pipeline de tipo «Embudo de Venta (WhatsApp)» en @if ($u['pipelines'])<a class="fv2-lnk" href="{{ $u['pipelines'] }}">Pipelines</a>@else Pipelines @endif.</span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Ficha del lead: la Bandeja de leads incrustada (embed=1), como en el Embudo clásico (#wfLeadModal). --}}
    <div class="fv2-lead" role="dialog" aria-modal="true" aria-label="Ficha del lead" data-lead-modal hidden>
        <div class="fv2-lead__box">
            <div class="fv2-lead__bar">
                <span class="fv2-lead__t">Ficha del lead</span>
                <span class="fv2-lead__s" data-lead-who></span>
                <span class="fv2-lead__sp"></span>
                <a class="fv2-sbtn" href="#" data-lead-full title="Abrir la ficha en la Bandeja de leads">Abrir en Bandeja de leads</a>
                <button type="button" class="fv2-sbtn fv2-sbtn--x" data-lead-close aria-label="Cerrar ficha del lead" title="Cerrar (Esc)">{!! $svg($I['x'], 16) !!}</button>
            </div>
            <div class="fv2-lead__body"><iframe title="Ficha del lead" src="about:blank" data-lead-frame></iframe></div>
        </div>
    </div>

    {{-- Nuevo chat --}}
    <div class="fv2-mdl" data-mdl="nc" hidden>
        <div class="fv2-mdl__box" role="dialog" aria-modal="true" aria-labelledby="fv2-nc-title">
            <div class="fv2-mdl__h">
                <div class="fv2-mdl__ht"><h2 id="fv2-nc-title">Nuevo chat</h2><span>Con la API oficial se envía una plantilla aprobada; con WhatsApp QR, un mensaje de texto.</span></div>
                <button type="button" class="fv2-sbtn fv2-sbtn--x32" data-close aria-label="Cerrar">{!! $svg($I['x'], 16) !!}</button>
            </div>
            <div class="fv2-mdl__b">
                <div class="fv2-mdl__err" role="alert" data-err hidden></div>
                <label class="fv2-lbl">Nombre<input class="fv2-fld fv2-in" data-f="name" placeholder="Ej.: Ing. Laura Méndez"></label>
                <label class="fv2-lbl">Empresa<input class="fv2-fld fv2-in" data-f="company" placeholder="Ej.: Hotel Fiesta del Sol"></label>
                <label class="fv2-lbl"><span>Número de WhatsApp <span class="fv2-req">*</span></span><input class="fv2-fld fv2-in" data-f="phone" placeholder="52 81 …"></label>
                <label class="fv2-lbl"><span>Cuenta de WhatsApp <span class="fv2-req">*</span></span>
                    <select data-f4-select class="fv2-fld fv2-in fv2-in--sel" data-f="account"></select>
                </label>
                <label class="fv2-lbl"><span>Etapa <span class="fv2-req">*</span></span>
                    <select data-f4-select class="fv2-fld fv2-in fv2-in--sel" data-f="stage"></select>
                </label>
                <label class="fv2-lbl">Responsable
                    <select data-f4-select class="fv2-fld fv2-in fv2-in--sel" data-f="agent"></select>
                </label>
                <label class="fv2-lbl fv2-lbl--full" data-qr-only><span>Mensaje <span class="fv2-req">*</span></span><textarea class="fv2-fld fv2-ta" rows="3" data-f="text" placeholder="Escribe el primer mensaje…"></textarea><span class="fv2-hint">WhatsApp QR no usa plantillas ni ventana de 24 h.</span></label>
                <label class="fv2-lbl fv2-lbl--full" data-api-only><span>Plantilla <span class="fv2-req">*</span></span>
                    <select data-f4-select class="fv2-fld fv2-in fv2-in--sel" data-f="template"></select>
                </label>
                <div class="fv2-params" data-api-only data-params></div>
                <span class="fv2-preview" data-api-only data-tpl-preview></span>
            </div>
            <div class="fv2-mdl__f">
                <button type="button" class="fv2-sbtn fv2-sbtn--f" data-close>Cancelar</button>
                <button type="button" class="fv2-sbtn fv2-sbtn--pri" data-submit>Iniciar chat</button>
            </div>
        </div>
    </div>

    {{-- Convertir en negocio --}}
    <div class="fv2-mdl fv2-mdl--200" data-mdl="deal" hidden>
        <div class="fv2-mdl__box fv2-mdl__box--540" role="dialog" aria-modal="true" aria-labelledby="fv2-dl-title">
            <div class="fv2-mdl__h fv2-mdl__h--col"><h2 id="fv2-dl-title">Convertir en negocio</h2><span>Se crea un negocio en Negocios, ligado a este lead y prellenado con sus datos. Mover la tarjeta en el embudo no mueve el negocio.</span></div>
            <div class="fv2-mdl__b">
                <div class="fv2-mdl__err" role="alert" data-err hidden></div>
                <label class="fv2-lbl fv2-lbl--full"><span>Nombre del negocio <span class="fv2-req">*</span></span><input class="fv2-fld fv2-in" data-f="name"></label>
                <label class="fv2-lbl"><span>Embudo de Negocios <span class="fv2-req">*</span></span>
                    <select data-f4-select class="fv2-fld fv2-in fv2-in--sel" data-f="pipeline"></select>
                </label>
                <label class="fv2-lbl">Monto estimado (MXN)<input class="fv2-fld fv2-in fv2-in--r" data-f="amount" inputmode="decimal"></label>
            </div>
            <div class="fv2-mdl__f">
                <button type="button" class="fv2-sbtn fv2-sbtn--f" data-close>Cancelar</button>
                <button type="button" class="fv2-sbtn fv2-sbtn--pri" data-submit>Crear negocio</button>
            </div>
        </div>
    </div>

    {{-- Crear cotización --}}
    <div class="fv2-mdl fv2-mdl--200" data-mdl="quote" hidden>
        <div class="fv2-mdl__box fv2-mdl__box--560" role="dialog" aria-modal="true" aria-labelledby="fv2-qt-title">
            <div class="fv2-mdl__h fv2-mdl__h--col">
                <h2 id="fv2-qt-title">Crear cotización</h2>
                <span>Abre un borrador en Cotizaciones con el cliente, el contacto y el negocio de este lead ya puestos.</span>
            </div>
            <div class="fv2-mdl__b">
                <div class="fv2-mdl__err" role="alert" data-err hidden></div>
                <div class="fv2-facts"><span>Cliente <b data-qt-company>—</b></span><span>Contacto <b data-qt-name>—</b></span></div>
                <label class="fv2-lbl fv2-lbl--full">Negocio
                    <select data-f4-select class="fv2-fld fv2-in fv2-in--sel" data-f="deal"></select>
                </label>
                {{-- Se mandan a Cotizaciones · Crear (?delivery_time= y ?validity_days=) y ahí siguen editables. --}}
                <label class="fv2-lbl" title="Entrega general de la cotización; se puede cambiar en la cotización">Tiempo de entrega general<input class="fv2-fld fv2-in" data-f="lead" maxlength="150" list="fv2-qt-leads" placeholder="Ej.: 2 a 3 semanas" autocomplete="off"></label>
                <datalist id="fv2-qt-leads"><option value="Inmediata"><option value="1 semana"><option value="2 a 3 semanas"><option value="4 a 6 semanas"><option value="8 a 10 semanas"></datalist>
                <label class="fv2-lbl" title="Hasta cuándo es válida la cotización; se puede cambiar en la cotización">Vigencia
                    <select data-f4-select data-f4-title="Vigencia de la cotización" class="fv2-fld fv2-in fv2-in--sel" data-f="vig">
                        <option value="15">15 días</option><option value="30" selected>30 días</option><option value="45">45 días</option><option value="60">60 días</option><option value="90">90 días</option>
                    </select>
                </label>
            </div>
            <div class="fv2-mdl__f">
                <button type="button" class="fv2-sbtn fv2-sbtn--f" data-close>Cancelar</button>
                <button type="button" class="fv2-sbtn fv2-sbtn--pri" data-submit>Crear borrador</button>
            </div>
        </div>
    </div>

    {{-- Configuración del embudo --}}
    <div class="fv2-cfg" data-mdl="cfg" hidden>
        <div class="fv2-cfg__box" role="dialog" aria-modal="true" aria-labelledby="fv2-cfg-title">
            <div class="fv2-cfg__h">
                <div class="fv2-mdl__ht"><h2 id="fv2-cfg-title" style="margin: 0; font-size: 17px; font-weight: 800; color: #17191c;">Configuración del embudo</h2><span style="font-size: 12.5px; color: #4b5563;">Con qué WhatsApp se atiende y desde qué correo se contesta.</span></div>
                <button type="button" class="fv2-sbtn fv2-sbtn--x32" data-close aria-label="Cerrar">{!! $svg($I['x'], 16) !!}</button>
            </div>
            <div class="fv2-cfg__b fv2-scr">
                <div class="fv2-mdl__err" role="alert" data-err hidden></div>
                <div class="fv2-cfg__sec">
                    <span class="fv2-cfg__st">WhatsApp</span>
                    <label for="fv2-cfg-acct" style="font-size: 12.5px; font-weight: 600; color: #374151;">WhatsApp para atender</label>
                    <select data-f4-select id="fv2-cfg-acct" class="fv2-fld fv2-in fv2-in--sel" data-f="account">
                        <option value="">Automático (la primera cuenta activa)</option>
                        @foreach ($config['accounts'] as $a)
                            <option value="{{ $a['id'] }}" @selected($a['preferred'])>{{ $a['name'] }}{{ $a['phone'] ? ' · ' . $a['phone'] : '' }} · {{ $a['label'] }}{{ $a['isQr'] ? ($a['canSend'] ? ' (conectado)' : ' (desconectado)') : '' }}</option>
                        @endforeach
                    </select>
                    <span class="fv2-cfg__txt">Decide la cuenta de los chats nuevos. Cada conversación se sigue contestando por su propia cuenta. API: plantillas y ventana de 24 h. QR: texto libre, sin plantillas.</span>
                </div>
                <div class="fv2-cfg__sec">
                    <span class="fv2-cfg__st">Correo para responder</span>
                    <span class="fv2-cfg__mail">Hoy las respuestas salen de <b>{{ $config['mail']['address'] ?: '—' }}</b>
                        @if ($config['mail']['configured'])<span class="fv2-cfg__ok">Buzón configurado</span>@else<span class="fv2-cfg__off">Remitente general</span>@endif
                    </span>
                    <a class="fv2-lnk" href="{{ $cfgUrl ?: $u['settingsClassic'] }}">{{ $cfgV2 ? 'Cambiar buzón, probar el correo y más ajustes →' : 'Cambiar buzón y probar el correo →' }}</a>
                </div>
                <div class="fv2-cfg__sec">
                    <span class="fv2-cfg__st">Etapas y probabilidad</span>
                    @forelse ($config['stages'] as $s)
                        <div class="fv2-cfg__stage"><i style="background: {{ $s['accent'] }};"></i><span>{{ $s['name'] }}</span><em>{{ $s['won'] ? 'Ganada' : ($s['lost'] ? 'Perdida' : $s['prob'] . '%') }}</em></div>
                    @empty
                        <div class="fv2-cfg__stage"><span>—</span></div>
                    @endforelse
                    @if ($u['pipelines'])<a class="fv2-lnk" href="{{ $u['pipelines'] }}">Editar etapas en Pipelines →</a>@endif
                </div>
            </div>
            <div class="fv2-mdl__f">
                <button type="button" class="fv2-sbtn fv2-sbtn--f" data-close>Cancelar</button>
                <button type="button" class="fv2-sbtn fv2-sbtn--pri" data-submit>Guardar configuración</button>
            </div>
        </div>
    </div>
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/funnel-board.js') }}?v={{ @filemtime(public_path('js/admin/sap/funnel-board.js')) }}"></script>
@endpush
