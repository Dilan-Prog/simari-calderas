@extends('admin.layouts.master')

{{-- Cotizaciones v2 · Enviar por correo (Plantillas-correo--cotizacion.dc.html). Variables de QuotesV2\EmailController::show. --}}
@php
    $tones = ['ok' => ['#15803d', '#e6f4ea'], 'warn' => ['#a16207', '#fef3c7'], 'bad' => ['#b91c1c', '#fde8e8'], 'info' => ['#1d4ed8', '#e8effd'], 'neu' => ['#4b5563', '#f0f1f3']];
    $tone = $tones[$state[1]];
    $F = 'admin.logistics-v2.partials._field';
    $show = route('admin.quotes-v2.show', $quote);
    $index = route('admin.quotes-v2.index');
    $folio = $quote->quote_number;
    $can = ! $blocked && ! $problem;
@endphp

@section('title', 'Enviar por correo · ' . $folio)

@push('styles')
    @foreach (['payables-ficha', 'logistics', 'email-templates'] as $css)
        <link rel="stylesheet" href="{{ asset("css/admin/sap/$css.css") }}?v={{ @filemtime(public_path("css/admin/sap/$css.css")) }}">
    @endforeach
@endpush

@section('content')
<x-sap.page title="Enviar por correo" :breadcrumb="[['label' => 'Ventas', 'url' => null], ['label' => 'Cotizaciones', 'url' => $index], ['label' => $folio, 'url' => $show], ['label' => 'Enviar por correo', 'url' => null]]"
            :actions="[
                ['id' => 'mail-send', 'label' => $quote->status === 'sent' ? 'Reenviar' : 'Enviar', 'icon' => 'external', 'group' => 1, 'primary' => true, 'enabled' => $can, 'tooltip' => $can ? 'Enviar el correo con el PDF' : ($blocked ?: $problem)],
                ['id' => 'mail-test', 'label' => 'Enviar prueba', 'icon' => 'preview', 'group' => 1, 'enabled' => ! $problem, 'tooltip' => 'Te llega a ti: ' . auth()->user()?->email],
                ['id' => 'mail-cancel', 'label' => 'Cancelar', 'icon' => 'discard', 'group' => 1, 'href' => $show, 'tooltip' => 'Volver a la cotización sin enviar'],
            ]" mode="editar" module="Ventas › Cotizaciones" :back="$show" :up="$show" find-scope="datos del correo" :f4-selects="true"
            :status="session('success') ?: session('error')" :status-tone="session('error') ? 'bad' : 'ok'">
    <x-slot:header>
        <section class="pyf-head lgx-head" aria-label="Encabezado">
            <div class="pyf-head__row">
                <div class="pyf-head__tile" aria-hidden="true" style="background: #fff4ec; color: #c2410c"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM22 7l-10 6L2 7"></path></svg></div>
                <div class="pyf-head__main">
                    <span class="pyf-head__eyebrow">COTIZACIÓN {{ $folio }}</span>
                    <div class="pyf-head__titlebar">
                        <h1 class="pyf-head__title">Enviar por correo</h1>
                        <span class="pyf-chip" style="color: {{ $tone[0] }}; background: {{ $tone[1] }};"><span class="pyf-chip__dot" style="background: {{ $tone[0] }};"></span>{{ $state[0] }}</span>
                    </div>
                    <div class="pyf-head__keys"><span>Total <b>${{ number_format((float) $quote->total, 2) }} {{ $quote->currency }}</b></span>@if ($sentAt)<span>Último envío <b>{{ $sentAt }}</b></span>@endif</div>
                </div>
            </div>
        </section>
    </x-slot:header>

    <div class="pyf lgx-ficha" id="qmRoot">
        <script type="application/json" id="qmConfig">{!! json_encode([
            'folio' => $folio, 'resend' => $quote->status === 'sent',
            'auto' => ['name' => $auto['contact.name'], 'company' => $auto['contact.company'], 'valid_until' => $auto['quote.valid_until'], 'seller' => $auto['quote.seller']],
            'hasText' => $templates->pluck('has_text', 'id'),
            'preview' => route('admin.quotes-v2.email.preview', $quote), 'send' => route('admin.quotes-v2.email.send', $quote), 'test' => route('admin.quotes-v2.email.test', $quote),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @if ($blocked || $problem)
            <div class="pyf-band" role="status"><b>No se puede enviar.</b> <span>{{ $blocked ?: $problem }}</span></div>
        @endif
        <form id="qmForm" class="pyf-form" novalidate onsubmit="return false" autocomplete="off">
            @csrf
            <div class="etl-cols">
                <div class="etl-col">
                    <section class="pyf-sec" aria-label="Destinatario">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">Destinatario</span></div>
                        <div class="pyf-grid">
                            @include($F, ['fid' => 'to', 'label' => 'Para', 'req' => true, 'tab' => 'correo', 'maxlength' => 190, 'inputmode' => 'email', 'value' => $to])
                            @include($F, ['fid' => 'cc', 'label' => 'Copia', 'tab' => 'correo', 'maxlength' => 500, 'inputmode' => 'email', 'hint' => 'Opcional; separa varios con coma'])
                        </div>
                    </section>
                    <section class="pyf-sec" aria-label="Elige la plantilla">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">1. Elige la plantilla</span>@if ($canTemplates)<a class="pyf-lnk pyf-sec__meta" href="{{ route('admin.email-templates-v2.index', ['use' => 'cotizacion']) }}">Abrir Plantillas de correo</a>@endif</div>
                        <div class="pyf-grid">
                            @include($F, ['fid' => 'template_id', 'label' => 'Plantilla', 'type' => 'select', 'full' => true, 'tab' => 'correo', 'options' => $templates->pluck('name', 'id')->all(), 'value' => $selected])
                        </div>
                        <div class="etl" role="radiogroup" aria-label="Plantillas de cotización" data-etl="template_id">
                            <div class="etl__h"><span>PLANTILLAS DE «Cotización»</span><span>ESTADO</span></div>
                            @foreach ($templates as $t)
                                <button type="button" role="radio" aria-checked="{{ $t->id === $selected ? 'true' : 'false' }}" data-value="{{ $t->id }}"><b>{{ $t->name }}</b><small class="{{ $t->is_system ? 'is-ok' : '' }}">{{ $t->is_system ? 'Predeterminada' : 'Disponible' }}</small></button>
                            @endforeach
                        </div>
                    </section>
                    <section class="pyf-sec" aria-label="Ajusta las variables">
                        <div class="pyf-sec__h"><span class="pyf-sec__t">2. Ajusta las variables</span></div>
                        <p class="pyf-note">Salen llenas con los datos de la cotización. Lo que cambies aquí vale solo para este correo; la cotización y la plantilla no se modifican.</p>
                        <div class="pyf-grid">
                            @include($F, ['fid' => 'name', 'label' => 'Nombre del contacto', 'tab' => 'correo', 'maxlength' => 150, 'value' => $auto['contact.name']])
                            @include($F, ['fid' => 'company', 'label' => 'Empresa', 'tab' => 'correo', 'maxlength' => 150, 'value' => $auto['contact.company']])
                            @include($F, ['fid' => 'valid_until', 'label' => 'Vigencia', 'tab' => 'correo', 'maxlength' => 60, 'value' => $auto['quote.valid_until']])
                            @include($F, ['fid' => 'seller', 'label' => 'Asesor', 'tab' => 'correo', 'maxlength' => 120, 'value' => $auto['quote.seller']])
                            @include($F, ['fid' => 'message', 'label' => 'Mensaje del correo', 'type' => 'area', 'full' => true, 'rows' => 4, 'tab' => 'correo', 'maxlength' => 3000])
                        </div>
                        <p class="pyf-note" data-qm-notext hidden>El mensaje de esta plantilla no se cambia desde aquí: está hecha con código. Se edita en Plantillas de correo.</p>
                        <p class="pyf-note"><b>Adjunto:</b> <a class="pyf-lnk" href="{{ route('admin.quotes.pdf-preview', $quote) }}" target="_blank" rel="noopener">{{ $folio }}.pdf</a></p>
                    </section>
                </div>
                <section class="pyf-sec etl-prev" aria-label="Vista previa">
                    <div class="pyf-sec__h"><span class="pyf-sec__t">Vista previa</span><span class="pyf-sec__meta">Cambia mientras escribes</span></div>
                    <div class="etl-meta"><b>Para:</b> <span data-qm-to>{{ $to }}</span><br><b>Asunto:</b> <span data-qm-subject></span></div>
                    <iframe class="etl-view" title="Vista previa del correo" sandbox="" data-qm-view></iframe>
                </section>
            </div>
        </form>
    </div>
</x-sap.page>
@endsection

@push('scripts')
    @foreach (['email-picker', 'quotes-mail'] as $js)
        <script defer src="{{ asset("js/admin/sap/$js.js") }}?v={{ @filemtime(public_path("js/admin/sap/$js.js")) }}"></script>
    @endforeach
@endpush
