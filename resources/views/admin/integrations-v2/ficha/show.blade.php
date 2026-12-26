@extends('admin.layouts.master')

{{-- Ficha de Integraciones v2 (Ver / Editar), Ecommerce-integrations.dc.html. Mercado Pago y Correo SMTP se editan aquí;
     las demás muestran su estado y «Administrar» abre su panel clásico. Lógica en public/js/admin/sap/integrations-ficha.js. --}}
@php
    $editing = $mode === 'editar';
    $name = $item[1];
    $listUrl = route('admin.integrations-v2.index');
    $showUrl = route('admin.integrations-v2.show', $slug);
    $editUrl = \App\Http\Controllers\Backend\IntegrationsV2\IntegrationsCatalog::editUrl($slug);
    $breadcrumb = [['label' => 'Ecommerce', 'url' => null], ['label' => 'Integraciones', 'url' => $listUrl], ['label' => $name, 'url' => $editing ? $showUrl : null]];
    if ($editing) {
        $breadcrumb[] = ['label' => 'Editar', 'url' => null];
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa a la ficha'],
            ['id' => 'save', 'label' => 'Guardar', 'icon' => 'save', 'group' => 2, 'shortcut' => 'Ctrl+S', 'permission' => ['settings', 'edit'], 'tooltip' => 'Guardar cambios'],
            ['id' => 'cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 2, 'shortcut' => 'Esc', 'tooltip' => 'Cancelar: descarta los cambios y regresa a la ficha'],
        ];
    } else {
        $actions = [
            ['id' => 'back', 'label' => 'Atrás', 'icon' => 'back', 'group' => 1, 'shortcut' => 'Alt+←', 'tooltip' => 'Atrás: regresa a Integraciones'],
            ['id' => 'view', 'label' => 'Ver', 'icon' => 'view', 'group' => 2, 'href' => $showUrl, 'tooltip' => 'Ver (solo lectura)'],
            ['id' => 'edit', 'label' => 'Editar', 'icon' => 'edit', 'group' => 2, 'href' => $editUrl, 'permission' => ['settings', 'edit'], 'shortcut' => 'Ctrl+E', 'tooltip' => $editable ? 'Editar' : 'Administrar en la pantalla clásica'],
            ['id' => 'refresh', 'label' => 'Actualizar', 'icon' => 'refresh', 'group' => 5, 'shortcut' => 'F5', 'tooltip' => 'Actualizar datos'],
            ['id' => 'print', 'label' => 'Imprimir', 'icon' => 'print', 'group' => 5, 'shortcut' => 'Ctrl+P', 'tooltip' => 'Imprimir'],
        ];
    }
    $config = [
        'slug' => $slug, 'name' => $name, 'editing' => $editing, 'showUrl' => $showUrl, 'listUrl' => $listUrl,
        'urls' => $editable && $canEdit ? [
            'update' => route('admin.integrations-v2.update', $slug), 'test' => route('admin.integrations-v2.test', $slug),
            'clear' => route('admin.integrations-v2.clear-keys'), 'send' => route('admin.integrations-v2.send-mail'),
        ] : new \stdClass(),
    ];
@endphp

@section('title', $name . ' · Integraciones')

@push('styles')
    @foreach (['sap-minitable', 'warehouses', 'integrations'] as $css)
        <link rel="stylesheet" href="{{ asset("css/admin/sap/{$css}.css") }}?v={{ @filemtime(public_path("css/admin/sap/{$css}.css")) }}">
    @endforeach
@endpush

@section('content')
<x-sap.page :title="($editing ? 'Editar ' : '') . $name" :breadcrumb="$breadcrumb" :actions="$actions" :mode="$mode" module="Ecommerce › Integraciones"
            :back="$editing ? $showUrl : $listUrl" :up="$listUrl" :status="($editing ? 'Editando: ' : 'Ficha en modo ver: ') . $name" status-tone="info"
            :classic-url="$classicUrl" find-scope="campos de la integración">
    <x-slot:header>
        @include('admin.integrations-v2.ficha._header')
    </x-slot:header>

    <div class="pvf iv2" data-mode="{{ $mode }}">
        <div class="pvf-main">
            @if ($editing)
                <div class="pvf-band" role="status"><b>Editando: {{ $name }}</b><span id="iv2EditSub">Sin cambios todavía</span></div>
            @endif
            <div class="pvf-ok" role="status" id="iv2Ok" hidden><span class="pvf-ok__t" id="iv2OkText"></span></div>
            <div class="pvf-err" role="alert" id="iv2Err" hidden><span class="pvf-err__t" id="iv2ErrText"></span><button type="button" class="sbtn pvf-err__go" id="iv2ErrGo" hidden>Ir al error →</button></div>

            <form id="iv2Form" class="pvf-form-root {{ $editing ? 'is-edit' : 'is-view' }}" novalidate onsubmit="return false" autocomplete="off">
                @switch($slug)
                    @case('mercadopago') @include('admin.integrations-v2.ficha._mercadopago') @break
                    @case('correo-smtp') @include('admin.integrations-v2.ficha._smtp') @break
                    @case('correo-imap') @include('admin.integrations-v2.ficha._mailbox') @break
                    @default
                        <div class="pvf-panel" data-sap-tab-panel="config" @if ($activeTab !== 'config') hidden @endif>
                            <div class="pvf-secs"><section class="pvf-sec pvf-sec--tables is-main">
                                <x-sap.mini-table :table="$table" />
                                @if ($slug === 'api')<p class="lg-note">URL base: <code>{{ url('/api/v1') }}</code></p>@endif
                            </section></div>
                        </div>
                @endswitch
            </form>

            <div class="pvf-panel" data-sap-tab-panel="historial" @if ($activeTab !== 'historial') hidden @endif>
                <div class="pvf-secs">
                    <section class="pvf-sec is-main">
                        <div class="pvf-sec__head"><span class="pvf-sec__t">Historial</span></div>
                        @if ($historyItems)
                            <ol class="pvf-tl">
                                @foreach ($historyItems as $h)
                                    <li class="pvf-tl__item">
                                        <span class="pvf-tl__rail"><span class="pvf-tl__dot" style="background: {{ $loop->first ? '#f97316' : '#9ca3af' }}"></span>@if (! $loop->last)<span class="pvf-tl__line"></span>@endif</span>
                                        <span class="pvf-tl__body"><span class="pvf-tl__what">{{ $h['what'] }}</span><span class="pvf-tl__who">{{ $h['when_label'] }} · {{ $h['who'] }}</span></span>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <div class="pvf-sec__empty">Sin cambios registrados todavía.</div>
                        @endif
                        <div class="pvf-sec__note">Dice qué clave cambió, nunca su valor.</div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-sap.page>
@include('admin.integrations-v2._tour')

<script>window.SAP_TABLE_EXPORT_URL = @json(route('admin.sap.table-export'));</script>
<script>window.INTEGRATIONS_FICHA = @json($config, JSON_UNESCAPED_UNICODE);</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin/sap/sap-minitable.js') }}?v={{ @filemtime(public_path('js/admin/sap/sap-minitable.js')) }}"></script>
    <script src="{{ asset('js/admin/sap/integrations-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/integrations-ficha.js')) }}"></script>
@endpush
