@extends('admin.layouts.master')

{{-- Logística v2 · Ficha (Crear / Ver / Editar) compartida por Envíos, Recolecciones y Paqueterías (M.head, M.tabs,
     M.form, M.validate de Logistica-*.dc.html). Encabezado del objeto + pestañas; los paneles de cada pantalla vienen
     en $panels (vista parcial). Estilos pyf-* de payables-ficha.css + logistics.css; comportamiento logistics-ficha.js.
     $f = [mode, title, crumb, indexUrl, module, classic, actions, head, tabs, panels, config, pageKey]. --}}
@php
    $tones = ['ok' => ['#15803d', '#e6f4ea'], 'warn' => ['#a16207', '#fef3c7'], 'bad' => ['#b91c1c', '#fde8e8'], 'info' => ['#1d4ed8', '#e8effd'],
        'brand' => ['#6d28d9', '#f1ebfd'], 'neu' => ['#4b5563', '#f0f1f3']];
    $h = $f['head'];
    $st = $tones[$h['status'][1] ?? 'neu'] ?? $tones['neu'];
    $mode = $f['mode'];
    $modeTone = $mode === 'crear' ? ['#c2410c', '#fff4ec', 'Creando'] : ($mode === 'editar' ? ['#a16207', '#fef3c7', 'Editando'] : ['#1d4ed8', '#e8effd', 'Modo ver']);
    $initialStatus = session('success') ?: session('error');
@endphp

@section('title', $f['title'] . ' · ' . $f['crumb'])

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/payables-ficha.css') }}?v={{ @filemtime(public_path('css/admin/sap/payables-ficha.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin/sap/logistics.css') }}?v={{ @filemtime(public_path('css/admin/sap/logistics.css')) }}">
@endpush

@section('content')
<x-sap.page :title="$f['title']" :breadcrumb="[['label' => $f['section'] ?? 'Logística', 'url' => null], ['label' => $f['crumb'], 'url' => $f['indexUrl']], ['label' => $f['title'], 'url' => null]]"
            :actions="$f['actions']" :mode="$mode" :module="($f['section'] ?? 'Logística') . ' › ' . $f['crumb']" :back="$f['indexUrl']" :up="$f['indexUrl']"
            :classic-url="$f['classic'] ?? null" find-scope="datos de la ficha" :f4-selects="true" :sap-dates="true"
            :status="$initialStatus" :status-tone="session('error') ? 'bad' : 'ok'">
    <x-slot:header>
        <section class="pyf-head lgx-head" aria-label="Encabezado">
            <div class="pyf-head__row">
                <div class="pyf-head__tile" aria-hidden="true" style="background: {{ $h['tint'] ?? '#fff4ec' }}; color: {{ $h['tileColor'] ?? '#c2410c' }}">
                    @if (! empty($h['initials']))
                        <span class="lgx-head__ini">{{ $h['initials'] }}</span>
                    @elseif (! empty($h['svg']))
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $h['svg'] }}"></path></svg>
                    @else
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.29 7 12 12l8.71-5M7.5 4.27l9 5.15"></path></svg>
                    @endif
                </div>
                <div class="pyf-head__main">
                    <span class="pyf-head__eyebrow">{{ $h['eyebrow'] }}</span>
                    <div class="pyf-head__titlebar">
                        <h1 class="pyf-head__title">{{ $h['name'] }}</h1>
                        <span class="pyf-chip" style="color: {{ $st[0] }}; background: {{ $st[1] }};"><span class="pyf-chip__dot" style="background: {{ $st[0] }};"></span>{{ $h['status'][0] }}</span>
                        <span class="pyf-chip" style="color: {{ $modeTone[0] }}; background: {{ $modeTone[1] }};">{{ $modeTone[2] }}</span>
                        <span class="pyf-dirty" data-sap-dirty-pill hidden>Cambios sin guardar</span>
                    </div>
                    <div class="pyf-head__keys">
                        <span>{{ $h['idLabel'] }} <b class="pyf-mono">{{ $h['id'] }}</b></span>
                        @foreach ($h['keys'] as [$l, $v])
                            <span>{{ $l }} <b>{{ $v }}</b></span>
                        @endforeach
                    </div>
                </div>
                @if ($mode !== 'crear' && ! empty($h['chips']))
                    <div class="pyf-head__chips">
                        @foreach ($h['chips'] as $c)
                            <div class="pyf-kpi"><span class="pyf-kpi__l">{{ $c[0] }}</span><span class="pyf-kpi__v" style="color: {{ $c[2] ?? '#17191c' }};">{{ $c[1] }}</span></div>
                        @endforeach
                    </div>
                @endif
            </div>
            <x-sap.tabs class="pyf-tabs" :tabs="$f['tabs']" :active="$f['tabs'][0]['key']" :page-key="$f['pageKey']" />
        </section>
    </x-slot:header>

    <div class="pyf lgx-ficha" id="lgxRoot" data-mode="{{ $mode }}">
        <script type="application/json" id="lgxConfig">{!! json_encode($f['config'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @if (! empty($f['band']))
            <div class="pyf-band" role="status"><b>{{ $f['band'][0] }}</b> <span>{{ $f['band'][1] }}</span></div>
        @endif
        <div class="pyf-err" role="alert" id="lgxErr" hidden>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6"></path></svg>
            <span class="pyf-err__t" id="lgxErrText"></span>
            <button type="button" class="pyf-err__pri" id="lgxErrGo">Ir al error →</button>
        </div>

        <form id="lgxForm" class="pyf-form" novalidate onsubmit="return false" autocomplete="off">
            @csrf
            @include($f['panels'], $f['data'] ?? [])
        </form>
        @stack('lgx-outside')
    </div>
</x-sap.page>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/logistics-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/logistics-delete.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/logistics-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/logistics-ficha.js')) }}"></script>
@endpush
