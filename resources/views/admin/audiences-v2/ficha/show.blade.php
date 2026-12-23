@extends('admin.layouts.master')

{{-- Ficha de Audiencias v2 (Ver / Editar / Crear). Porte de Comunicacion-audiences.dc.html (pantallas ficha, editar y
     crear; mismo motor que Respuestas rápidas v2). Contrato: contratos-audiencias-config-embudo-sap.md (agente AUD).
     Lógica (validaciones, guardar, deshacer, vista previa de reglas, miembros y «Agregar desde Inbox (F4)») en
     public/js/admin/sap/audiences-ficha.js. --}}
@php
    use App\Http\Controllers\Backend\AudiencesV2\Shape as S;

    $isCreate = $mode === 'crear';
    $isEdit = $mode === 'editar';
    $isView = $mode === 'ver';
    $editing = ! $isView;
    $aid = $audience->id;
    $name = (string) $form['name'];
    $label = $name !== '' ? $name : 'Nueva audiencia';
    $manual = $form['tipo'] === 'manual';

    $listUrl = route('admin.audiences-v2.index');
    $showUrl = $aid ? S::showUrl($aid) : null;
    $editUrl = $aid ? S::showUrl($aid) . '/editar' : null;
    $createUrl = route('admin.audiences-v2.create');
    $emailList = $audience->emailList;

    $title = $isCreate ? 'Nueva audiencia' : ($isEdit ? 'Editar ' . $label : 'Audiencia ' . $label);
    $breadcrumb = [
        ['label' => 'Comunicación', 'url' => null],
        ['label' => 'Audiencias', 'url' => $listUrl],
    ];
    if ($isCreate) {
        $breadcrumb[] = ['label' => 'Nueva', 'url' => null];
    } elseif ($isEdit) {
        $breadcrumb[] = ['label' => $label, 'url' => $showUrl];
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
    } else {
        $breadcrumb[] = ['label' => $label, 'url' => null];
    }

    $icCampaign = 'M22 2 11 13M22 2l-7 20-4-9-9-4 20-7Z';
    $exportMenu = $aid ? [
        ['csv', 'CSV · Lista completa', '', null, false],
        ['csv-match', 'CSV · Google Ads / Meta (hash SHA-256)', '', null, false],
    ] : [];
    if ($isCreate) {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa al listado de Audiencias'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'tooltip' => 'Guardar audiencia (revisa todas las pestañas)'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'x', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: salir sin guardar'],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false],
            ['id' => 'copy', 'label' => 'Duplicar', 'icon' => 'copy', 'group' => 5, 'enabled' => false, 'tooltip' => 'Duplicar: no disponible en Crear'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 5, 'enabled' => false, 'tooltip' => 'Eliminar: no disponible en Crear', 'permission' => ['audiences', 'delete']],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'printer', 'group' => 6, 'enabled' => false, 'iconOnly' => true, 'tooltip' => 'Imprimir: no disponible en Crear'],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => $isEdit ? 'Atrás: regresa a la ficha' : 'Atrás: regresa al listado de Audiencias'],
            ['id' => 'create', 'label' => 'Crear', 'icon' => 'plus', 'group' => 2, 'href' => $createUrl, 'permission' => ['audiences', 'create'], 'enabled' => $isView, 'tooltip' => 'Nueva audiencia'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $showUrl, 'shortcut' => 'Ctrl+E'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $editUrl, 'permission' => ['audiences', 'edit'], 'shortcut' => 'Ctrl+E'],
            ['id' => 'copy', 'label' => 'Duplicar', 'icon' => 'copy', 'group' => 2, 'permission' => ['audiences', 'create'], 'enabled' => $isView, 'shortcut' => 'Ctrl+D', 'tooltip' => 'Duplicar: copia definición y miembros con «(copia)»'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => ['audiences', 'edit'], 'enabled' => $isEdit, 'tooltip' => $isEdit ? 'Guardar cambios (revisa todas las pestañas)' : 'Abre Editar para cambiar datos'],
            $isEdit
                ? ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'x', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha']
                : ['id' => 'discard', 'label' => 'Descartar', 'icon' => 'x', 'group' => 2, 'enabled' => false, 'permission' => ['audiences', 'edit']],
            ['id' => 'undo', 'label' => 'Deshacer', 'icon' => 'undo', 'group' => 3, 'shortcut' => 'Ctrl+Z', 'enabled' => false],
            ['id' => 'redo', 'label' => 'Rehacer', 'icon' => 'redo', 'group' => 3, 'shortcut' => 'Ctrl+Y', 'enabled' => false],
            ['id' => 'sync', 'label' => 'Sincronizar', 'icon' => 'refresh', 'group' => 4, 'iconOnly' => false, 'permission' => ['audiences', 'edit'], 'enabled' => $isView && $count > 0,
                'tooltip' => $isEdit ? 'Sincronizar: guarda primero' : ($count ? 'Sincronizar «' . $label . '» con su lista de correo' : '«' . $label . '» no tiene miembros: no hay nada que sincronizar')],
            ['id' => 'campaign', 'label' => 'Usar en campaña', 'icon' => 'external', 'group' => 4, 'iconOnly' => false, 'enabled' => $isView && (bool) $emailList,
                'tooltip' => $emailList ? 'Usar en campaña: abre Email Marketing con la lista «' . $emailList->name . '»' : 'Usar en campaña: primero sincroniza para tener una lista de correo'],
            ['id' => 'delete', 'label' => 'Eliminar', 'icon' => 'trash', 'group' => 4, 'danger' => true, 'permission' => ['audiences', 'delete'], 'enabled' => $isView, 'shortcut' => 'Supr'],
            ['id' => 'search', 'label' => 'Buscar', 'icon' => 'search', 'group' => 5, 'href' => $listUrl, 'tooltip' => 'Buscar: regresa al índice de Audiencias'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5'],
            ['id' => 'export', 'label' => 'Exportar', 'icon' => 'export', 'group' => 5, 'menu' => $exportMenu, 'tooltip' => 'Exportar los miembros (CSV)'],
            ['id' => 'more', 'label' => 'Más', 'icon' => 'more', 'group' => 5, 'menu' => [['print', 'Imprimir', 'Ctrl+P']], 'tooltip' => 'Más acciones: Imprimir'],
            ['id' => 'flow', 'label' => 'Flujo', 'icon' => 'flow', 'group' => 6, 'enabled' => false, 'tooltip' => 'Flujo de documentos: no aplica en Audiencias'],
        ];
    }

    $statusMsg = $isCreate ? 'Nueva audiencia: llena los campos obligatorios (*) y guarda'
        : ($isEdit ? 'Editando: ' . $label : 'Ficha en modo ver: ' . $label);

    $stageOpts = array_merge([['', 'Cualquier etapa']], array_map(fn ($o) => [$o['value'], $o['label']], $options['stages']));
    $canalOpts = [['', 'Cualquier canal'], ['whatsapp', 'WhatsApp'], ['llamada', 'Llamada'], ['formulario', 'Formulario'], ['manual', 'Manual'], ['correo', 'Correo'], ['cotizacion', 'Cotización']];
    $tagOpts = array_merge([['', 'Cualquier etiqueta']], array_map(fn ($o) => [$o['value'], $o['label']], $options['tags']));
    $respOpts = array_merge([['', 'Cualquiera'], ['none', 'Sin asignar']], array_map(fn ($o) => [$o['value'], $o['label']], $options['users']));
    $actOpts = array_merge([['', 'Cualquier fecha']], array_map(fn ($k, $v) => [$k, $v[0]], array_keys(S::ACT), S::ACT));
    // Una etapa, etiqueta o responsable guardado que ya no está en el catálogo se conserva como opción.
    $keepOpt = function (array $list, string $fk) use ($form) {
        foreach (S::many($form[$fk]) as $v) {
            if (! collect($list)->contains(fn ($o) => (string) $o[0] === $v)) {
                $list[] = [$v, '#' . $v . ' (ya no existe)'];
            }
        }

        return $list;
    };
    $stageOpts = $keepOpt($stageOpts, 'rStage');
    $tagOpts = $keepOpt($tagOpts, 'rTag');
    $respOpts = $keepOpt($respOpts, 'rResp');
    $listOpts = [['', 'Selecciona una lista']];
    if ($emailList) {
        $listOpts[] = [(string) $emailList->id, $emailList->name];
    } else {
        $listOpts[] = ['__nueva', 'Crear lista nueva al sincronizar («' . ($name !== '' ? $audience->emailListName() : 'Audiencia: nombre') . '»)'];
    }

    $config = [
        'mode' => $mode,
        'id' => $aid,
        'values' => [
            'name' => $name, 'desc' => (string) $form['desc'], 'tipo' => $form['tipo'],
            'chEnt' => (bool) $form['chEnt'], 'chCor' => (bool) $form['chCor'], 'chCli' => (bool) $form['chCli'],
            'match' => $form['match'], 'rStage' => $form['rStage'], 'rCanal' => $form['rCanal'], 'rTag' => $form['rTag'],
            'rResp' => $form['rResp'], 'rAct' => $form['rAct'], 'rCli' => $form['rCli'],
            'members' => $form['members'], 'sync' => (bool) $form['sync'], 'list' => $form['list'],
        ],
        'extra' => $form['extra'],
        'members' => $members,
        'mb' => $mb,
        'count' => $count,
        'tones' => S::TONES,
        'src' => S::SRC,
        'tabNames' => array_map(fn ($t) => $t[0], $tabs),
        'storeUrl' => route('admin.audiences-v2.store'),
        'updateUrl' => $aid ? route('admin.audiences-v2.update', $aid) : null,
        'previewUrl' => route('admin.audiences-v2.preview'),
        'f4Url' => route('admin.audiences-v2.leads-f4'),
        'syncUrl' => $aid ? route('admin.audiences-v2.sync', $aid) : null,
        'exportUrl' => $aid ? route('admin.audiences.export', $aid) : null,
        'exportMatchUrl' => $aid ? route('admin.audiences.export-match', [$aid, 'hash' => 1]) : null,
        'campaignsUrl' => \Illuminate\Support\Facades\Route::has('admin.email-marketing.index') ? route('admin.email-marketing.index') : null,
        'showUrl' => $showUrl,
        'editUrl' => $editUrl,
        'listUrl' => $listUrl,
        'createUrl' => $createUrl,
        'listName' => $emailList?->name,
        'canEdit' => $canEdit,
    ];
    $kvRow = function (string $k, string $v, string $cls = '') {
        return '<div class="auf-kv__row"><span class="auf-kv__k">' . e($k) . '</span><span class="auf-kv__v ' . $cls . '">' . e($v) . '</span></div>';
    };
    $originLong = S::originLong($form);
@endphp

@section('title', $title . ' · Audiencias')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/audiences.css') }}?v={{ @filemtime(public_path('css/admin/sap/audiences.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$title" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Comunicación › Audiencias"
            :back="$isEdit ? $showUrl : $listUrl" :up="$listUrl" :status="$statusMsg" status-tone="info"
            :classic-url="$aid ? route('admin.audiences.show', $aid) : route('admin.audiences.create')" find-scope="campos de la audiencia">
    <x-slot:header>
        @include('admin.audiences-v2.ficha._header')
    </x-slot:header>

    <div class="auf" id="aufRoot" data-mode="{{ $mode }}">
        <div class="auf-main">
            @if ($isEdit)
                <div class="auf-band" role="status" id="aufEditBand">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ \App\Http\Controllers\Backend\AudiencesV2\FichaController::IC['pencil'] }}"></path></svg>
                    <b>Editando: {{ $label }}</b>
                    <span id="aufEditSub">Sin cambios todavía · los campos están habilitados en todas las pestañas</span>
                </div>
            @endif
            <div class="auf-ok" role="status" id="aufOk" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                <span class="auf-ok__t" id="aufOkText"></span>
                <button type="button" class="sbtn auf-ok__ver" id="aufOkVer" hidden>Ver ficha →</button>
                <button type="button" class="sbtn auf-ok__otro" id="aufOkOtro" hidden>Crear otra audiencia</button>
            </div>
            <div class="auf-err" role="alert" id="aufErr" hidden>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
                <span class="auf-err__t" id="aufErrText"></span>
                <button type="button" class="sbtn auf-err__go" id="aufErrGo">Ir al error →</button>
                <button type="button" class="sbtn auf-err__next" id="aufErrNext" hidden>Siguiente error</button>
            </div>
            @if ($note)
                <p class="auf-tabnote">{{ $note }}</p>
            @endif

            @if ($isView)
                {{-- ============ Resumen ============ --}}
                <div class="auf-panel" data-sap-tab-panel="resumen" @if ($activeTab !== 'resumen') hidden @endif>
                    <div class="auf-secs">
                        <section class="auf-sec is-main">
                            <div class="auf-sec__head"><span class="auf-sec__t">Datos generales</span></div>
                            <div class="auf-kv">
                                {!! $kvRow('Nombre', $name ?: '—') !!}
                                {!! $kvRow('Descripción', $form['desc'] ?: '—') !!}
                                {!! $kvRow('Tipo', $manual ? 'Personalizada manual' : 'Dinámica por reglas') !!}
                                {!! $kvRow('Origen', $originLong) !!}
                                {!! $kvRow('Cumplir', $manual ? 'No aplica (miembros a mano)' : ($form['match'] === 'all' ? 'Todas las reglas' : 'Cualquiera de las reglas')) !!}
                                {!! $kvRow('Creada por', S::userShort($audience->creator) . ' · ' . S::date($audience->created_at)) !!}
                            </div>
                        </section>
                        <section class="auf-sec is-side">
                            <div class="auf-sec__head"><span class="auf-sec__t">Destino</span></div>
                            <div class="auf-kv">
                                {!! $kvRow('Lista de correo', $emailList ? $emailList->name : 'Sin lista', $emailList ? 'is-brand' : 'is-muted') !!}
                                {!! $kvRow('Última sincronización', '—') !!}
                                {!! $kvRow('Campañas que usan la lista', (string) $campaigns) !!}
                                {!! $kvRow('Difusión por WhatsApp', 'Propuesta · no disponible hoy', 'is-muted') !!}
                            </div>
                            <div class="auf-sec__note">Al sincronizar solo entran clientes con correo; los leads sin registro de cliente se omiten (así funciona hoy).</div>
                        </section>
                        <section class="auf-sec is-side">
                            <div class="auf-sec__head"><span class="auf-sec__t">Etiquetas más comunes</span></div>
                            @if ($topTags)
                                <div class="auf-chips">
                                    <span class="auf-chips__l">Entre los miembros</span>
                                    <div class="auf-chips__row">
                                        @foreach ($topTags as $i => $t)
                                            <span class="auf-chip {{ $i === 0 ? 'is-top' : '' }}">{{ $t }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <div class="auf-sec__empty">— Los miembros no tienen etiquetas.</div>
                            @endif
                        </section>
                        <section class="auf-sec is-wide">
                            <div class="auf-sec__head"><span class="auf-sec__t">Cómo se arma</span></div>
                            <ol class="auf-list">
                                @if ($manual)
                                    <li class="auf-list__row"><span class="auf-list__main"><span class="auf-list__t">Miembros elegidos a mano desde la Bandeja de Leads</span><span class="auf-list__sub">Con «Agregar a audiencia…» en el Inbox de entrada o el Inbox de correo, o con «Agregar desde Inbox…» aquí</span></span><span class="auf-list__chip t-warn">Personalizada</span></li>
                                    <li class="auf-list__row"><span class="auf-list__main"><span class="auf-list__t">No cambian solos</span><span class="auf-list__sub">Un lead entra o sale solo cuando alguien lo agrega o lo quita</span></span><span class="auf-list__chip t-neu">Manual</span></li>
                                @else
                                    @forelse ($ruleItems as $r)
                                        <li class="auf-list__row"><span class="auf-list__main"><span class="auf-list__t">{{ $r['t'] }}</span><span class="auf-list__sub">Regla real · {{ $r['field'] }}</span></span><span class="auf-list__chip t-ok">Real</span></li>
                                    @empty
                                        <li class="auf-list__row"><span class="auf-list__main"><span class="auf-list__t">Sin reglas</span><span class="auf-list__sub">Entran todos los contactos del origen elegido</span></span><span class="auf-list__chip t-neu">Todos</span></li>
                                    @endforelse
                                @endif
                            </ol>
                            @unless ($manual)
                                <div class="auf-sec__note">Los miembros se calculan al vuelo; el conteo se guarda en caché 5 minutos.</div>
                            @endunless
                        </section>
                    </div>
                </div>

                {{-- ============ Reglas (ver) ============ --}}
                <div class="auf-panel" data-sap-tab-panel="reglasv" @if ($activeTab !== 'reglasv') hidden @endif>
                    <div class="auf-secs">
                        <section class="auf-sec is-wide">
                            <div class="auf-sec__head"><span class="auf-sec__t">{{ $manual ? 'Sin reglas' : 'Reglas · ' . ($form['match'] === 'all' ? 'cumplir todas' : 'cumplir cualquiera') }}</span></div>
                            <ol class="auf-list">
                                @if ($manual)
                                    <li class="auf-list__row"><span class="auf-list__main"><span class="auf-list__t">Audiencia personalizada: no usa reglas</span><span class="auf-list__sub">Sus miembros se agregan y quitan a mano desde la Bandeja de Leads</span></span><span class="auf-list__chip t-warn">Personalizada</span></li>
                                @else
                                    @forelse ($ruleItems as $i => $r)
                                        <li class="auf-list__row"><span class="auf-list__n">{{ $i + 1 }}</span><span class="auf-list__main"><span class="auf-list__t">{{ $r['t'] }}</span><span class="auf-list__sub">Campo real: {{ $r['field'] }}</span></span><span class="auf-list__chip t-brand">Regla {{ $i + 1 }}</span></li>
                                    @empty
                                        <li class="auf-list__row"><span class="auf-list__main"><span class="auf-list__t">Sin reglas</span><span class="auf-list__sub">Entran todos los contactos del origen elegido</span></span></li>
                                    @endforelse
                                @endif
                            </ol>
                            @unless ($manual)
                                <div class="auf-sec__note">Sin reglas entran todos los contactos del origen elegido.</div>
                            @endunless
                        </section>
                    </div>
                </div>

                {{-- ============ Registro (propuesta: solo eventos reales) ============ --}}
                <div class="auf-panel" data-sap-tab-panel="registro" @if ($activeTab !== 'registro') hidden @endif>
                    <div class="auf-secs">
                        <section class="auf-sec is-main">
                            <div class="auf-sec__head"><span class="auf-sec__t">Registro</span><span class="auf-sec__meta">Propuesta: hoy no se registra cada sincronización ni quién edita</span></div>
                            @if ($history)
                                <ol class="auf-tl">
                                    @foreach ($history as $h)
                                        <li class="auf-tl__item">
                                            <span class="auf-tl__rail"><span class="auf-tl__dot"></span><span class="auf-tl__line"></span></span>
                                            <span class="auf-tl__body"><span class="auf-tl__what">{{ $h['what'] }}</span><span class="auf-tl__who">{{ $h['who'] }} · {{ $h['when'] }}</span></span>
                                        </li>
                                    @endforeach
                                </ol>
                            @else
                                <div class="auf-sec__empty">Sin eventos registrados todavía.</div>
                            @endif
                        </section>
                    </div>
                </div>
            @endif

            <form id="aufForm" class="auf-form-root {{ $isView ? 'is-view' : 'is-edit' }}" novalidate onsubmit="return false" autocomplete="off">
                @if ($editing)
                    {{-- ============ Datos generales ============ --}}
                    <div class="auf-panel" data-sap-tab-panel="general" @if ($activeTab !== 'general') hidden @endif>
                        <div class="auf-secs">
                            <section class="auf-sec is-main">
                                <div class="auf-sec__head"><span class="auf-sec__t">Datos generales</span></div>
                                <div class="auf-form">
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'name', 'l' => 'Nombre', 'req' => true, 'full' => true, 'hint' => 'Ej. Expo Agua 2027 · invitados', 'value' => $name, 'maxlength' => 150])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'desc', 'l' => 'Descripción', 'type' => 'area', 'full' => true, 'value' => (string) $form['desc'], 'maxlength' => 1000])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'tipo', 'l' => 'Tipo', 'type' => 'select', 'req' => true, 'value' => $form['tipo'], 'opts' => [['dinamica', 'Dinámica por reglas'], ['manual', 'Personalizada manual']]])
                                </div>
                            </section>
                            <section class="auf-sec is-side">
                                <div class="auf-sec__head"><span class="auf-sec__t">Tipo de audiencia</span></div>
                                <div class="auf-kv">
                                    {!! $kvRow('Dinámica por reglas', 'los miembros salen de las reglas y cambian solos') !!}
                                    {!! $kvRow('Personalizada manual', 'eliges cada lead desde el Inbox') !!}
                                </div>
                                <div class="auf-sec__note" id="aufTypeNote">{{ $manual ? 'Siguiente: Origen y canales → Miembros manuales → Destino.' : 'Siguiente: Origen y canales → Reglas → Destino.' }}</div>
                            </section>
                        </div>
                    </div>

                    {{-- ============ Origen y canales ============ --}}
                    <div class="auf-panel" data-sap-tab-panel="origen" @if ($activeTab !== 'origen') hidden @endif>
                        <div class="auf-secs">
                            <section class="auf-sec is-main">
                                <div class="auf-sec__head"><span class="auf-sec__t">Origen de los miembros</span></div>
                                <div class="auf-form">
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'chEnt', 'l' => 'Inbox de entrada', 'type' => 'switch', 'full' => true, 'onT' => 'Incluido · WhatsApp, llamadas, formularios y manuales', 'offT' => 'No incluido', 'value' => $form['chEnt']])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'chCor', 'l' => 'Inbox de correo', 'type' => 'switch', 'full' => true, 'onT' => 'Incluido · leads que llegaron por correo', 'offT' => 'No incluido', 'value' => $form['chCor']])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'chCli', 'l' => 'Clientes', 'type' => 'switch', 'full' => true, 'onT' => 'Incluido · clientes dados de alta', 'offT' => 'No incluido', 'value' => $form['chCli']])
                                </div>
                                <div class="auf-sec__note" id="aufOriginNote">{{ $manual ? 'En una audiencia personalizada el origen limita en qué bandejas busca «Agregar desde Inbox…».' : 'El origen se guarda como reglas reales: tipo de contactos (leads, clientes o ambos) y el canal del lead (correo = Inbox de correo).' }}</div>
                            </section>
                            <section class="auf-sec is-side">
                                <div class="auf-sec__head"><span class="auf-sec__t">Cómo se guarda</span></div>
                                <div class="auf-kv">
                                    {!! $kvRow('Solo bandejas', 'Tipo de contactos = Leads') !!}
                                    {!! $kvRow('Solo Clientes', 'Tipo de contactos = Clientes') !!}
                                    {!! $kvRow('Bandejas + Clientes', 'Leads y clientes') !!}
                                    {!! $kvRow('Solo Inbox de correo', 'regla Origen del lead = Correo') !!}
                                    {!! $kvRow('Solo Inbox de entrada', 'regla Origen del lead ≠ Correo') !!}
                                </div>
                            </section>
                        </div>
                    </div>

                    {{-- ============ Reglas (dinámica) ============ --}}
                    <div class="auf-panel" data-sap-tab-panel="reglas" @if ($activeTab !== 'reglas') hidden @endif>
                        <div class="auf-secs">
                            <section class="auf-sec is-half">
                                <div class="auf-sec__head"><span class="auf-sec__t">Embudo y canal</span></div>
                                <div class="auf-form">
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'rStage', 'l' => 'Etapas del embudo', 'type' => 'multi', 'value' => $form['rStage'], 'opts' => $stageOpts])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'rCanal', 'l' => 'Canales de entrada', 'type' => 'multi', 'value' => $form['rCanal'], 'opts' => $canalOpts])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'rTag', 'l' => 'Etiquetas', 'type' => 'multi', 'value' => $form['rTag'], 'opts' => $tagOpts])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'rResp', 'l' => 'Responsable', 'type' => 'select', 'value' => $form['rResp'], 'opts' => $respOpts])
                                </div>
                            </section>
                            <section class="auf-sec is-half">
                                <div class="auf-sec__head"><span class="auf-sec__t">Actividad y relación</span></div>
                                <div class="auf-form">
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'rAct', 'l' => 'Última actividad', 'type' => 'select', 'value' => $form['rAct'], 'opts' => $actOpts])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'rSinResp', 'l' => 'Sin responder', 'type' => 'select', 'prop' => true, 'value' => '', 'opts' => [['', 'No filtrar'], ['si', 'Sí: el último mensaje es del lead']]])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'rNeg', 'l' => 'Tiene negocio', 'type' => 'select', 'prop' => true, 'value' => '', 'opts' => [['', 'No filtrar'], ['si', 'Sí, con negocio abierto'], ['no', 'Sin negocio']]])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'rCli', 'l' => 'Cliente ligado', 'type' => 'select', 'value' => $form['rCli'], 'opts' => [['', 'No filtrar'], ['si', 'Sí (convertido a cliente)'], ['no', 'No']]])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'match', 'l' => 'Cumplir', 'type' => 'select', 'value' => $form['match'], 'opts' => [['all', 'Todas las reglas'], ['any', 'Cualquiera de las reglas']]])
                                </div>
                            </section>
                            @if ($extraLabels)
                                <section class="auf-sec is-wide">
                                    <div class="auf-sec__head"><span class="auf-sec__t">Otras reglas</span><span class="auf-sec__meta">Se conservan al guardar · se cambian en la pantalla clásica</span></div>
                                    <ul class="auf-extra">
                                        @foreach ($extraLabels as $x)
                                            <li>{{ $x }}</li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endif
                            <section class="auf-sec is-wide" id="aufPreview">
                                <div class="auf-sec__head"><span class="auf-sec__t" id="aufPvTitle">Vista previa · — miembros coinciden</span></div>
                                <div class="auf-kv" id="aufPvRows">
                                    {!! $kvRow('Miembros que coinciden', '—', 'is-ok') !!}
                                </div>
                                <div class="auf-sec__note">Con varias etiquetas, etapas o canales basta con que el lead tenga uno de cada campo. Se recalcula al cambiar cualquier regla (vista previa en el servidor). Abajo, primeros miembros que coinciden.</div>
                            </section>
                        </div>
                    </div>
                @endif

                {{-- ============ Miembros (Ver: todas; Editar / Crear: personalizadas) ============ --}}
                <div class="auf-panel" data-sap-tab-panel="miembros" @if ($activeTab !== 'miembros') hidden @endif>
                    <div class="auf-secs">
                        <section class="auf-sec is-wide auf-mb" id="aufMembers" data-field="members">
                            <div class="auf-sec__head">
                                <span class="auf-sec__t" id="aufMbTitle">{{ $manual ? 'Miembros manuales' : 'Miembros (por reglas)' }}</span>
                                <span class="auf-sec__meta" id="aufMbMeta"></span>
                            </div>
                            <div class="auf-mb__bar" role="toolbar" aria-label="Barra de miembros" id="aufMbBar"></div>
                            <div id="aufMbTable"></div>
                            <div class="auf-mb__foot" role="status" id="aufMbFoot"></div>
                            <span class="auf-f__msg" id="msg-members" hidden style="padding: 4px 12px;"></span>
                            <div class="auf-sec__note" id="aufMbNote" @unless ($manual) hidden @endunless>Quitar a un miembro no borra el lead ni su conversación. También puedes agregar leads desde la ficha del lead en el Inbox con «Agregar a audiencia…».</div>
                        </section>
                    </div>
                </div>

                @if ($editing)
                    {{-- ============ Destino ============ --}}
                    <div class="auf-panel" data-sap-tab-panel="destino" @if ($activeTab !== 'destino') hidden @endif>
                        <div class="auf-secs">
                            <section class="auf-sec is-main">
                                <div class="auf-sec__head"><span class="auf-sec__t">Lista de correo para campañas</span></div>
                                <div class="auf-form">
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'sync', 'l' => 'Sincronizar con lista de correo', 'type' => 'switch', 'full' => true, 'onT' => 'Activa · la lista se actualiza con la audiencia', 'offT' => 'Sin lista', 'value' => $form['sync']])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'list', 'l' => 'Lista de Email Marketing', 'type' => 'select', 'full' => true, 'value' => $form['list'] !== '' ? $form['list'] : ($form['sync'] ? '__nueva' : ''), 'opts' => $listOpts])
                                    @include('admin.audiences-v2.ficha._field', ['k' => 'wa', 'l' => 'Difusión por WhatsApp', 'type' => 'switch', 'prop' => true, 'full' => true, 'onT' => 'Permitir enviar plantillas a los miembros con WhatsApp', 'offT' => 'No disponible hoy', 'value' => false])
                                </div>
                                <div class="auf-sec__note">Solo entran a la lista los clientes con correo; los leads sin registro de cliente se omiten y se avisa cuántos. Al desactivar, la lista se desliga y conserva sus miembros.</div>
                            </section>
                            <section class="auf-sec is-side">
                                <div class="auf-sec__head"><span class="auf-sec__t">Al sincronizar</span></div>
                                <div class="auf-kv">
                                    {!! $kvRow('Clientes con correo', isset($syncTargets) ? number_format($syncTargets['with_email']) : '—') !!}
                                    {!! $kvRow('Leads que se omiten', isset($syncTargets) ? number_format($syncTargets['skipped_leads']) : '—') !!}
                                    {!! $kvRow('Campañas', 'Email Marketing › Crear › Lista') !!}
                                </div>
                                <div class="auf-sec__note">{{ isset($syncTargets) ? 'Cifras con lo guardado; cambian al guardar.' : 'Se calcula al guardar.' }} Botón «Usar en campaña» en la ficha.</div>
                            </section>
                        </div>
                    </div>
                @endif
            </form>
        </div>
    </div>
</x-sap.page>

@unless ($isCreate)
    @include('admin.audiences-v2.partials.delete-dialog')
@endunless

<script>window.AUDIENCES_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/audiences-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/audiences-ficha.js')) }}"></script>
@endpush
