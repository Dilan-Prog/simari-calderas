@extends('admin.layouts.master')
@section('title')
    Respuestas rápidas - Admin
@endsection
@push('styles')
    @vite(['resources/css/admin/pages/erp-core.css', 'resources/css/admin/pages/erp-crm.css'])
    <style>
        .qr-intro { margin: -12px 0 16px; }
        .qr-vars code { background: var(--erp-neu-bg); border-radius: 4px; padding: 1px 5px; font-size: 12px; }
        .qr-grid { display: grid; gap: 14px; }
        .qr-card { padding: 16px 18px; }
        .qr-card.is-off { opacity: .65; }
        .qr-card--new { border: 1px dashed var(--erp-accent, #f97316); }
        .qr-form { display: grid; grid-template-columns: minmax(160px, 240px) minmax(0, 1fr); gap: 12px 16px; align-items: start; }
        .qr-form label.qr-f { display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 700; color: var(--erp-text); }
        .qr-form textarea { min-height: 120px; resize: vertical; field-sizing: content; max-height: 360px; }
        .qr-side { display: flex; flex-direction: column; gap: 10px; }
        .qr-ch { display: flex; flex-wrap: wrap; gap: 6px; }
        .qr-ch label { display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border: 1px solid var(--erp-line, #e6e8eb); border-radius: 999px; font-size: 12.5px; font-weight: 600; cursor: pointer; user-select: none; }
        .qr-ch label:has(input:checked) { border-color: var(--erp-accent, #f97316); background: var(--erp-accent-soft, #ffedd5); color: var(--erp-acc, #c2410c); }
        .qr-ch-title { font-size: 12px; font-weight: 700; color: var(--erp-text); margin-bottom: 4px; }
        .qr-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .qr-row .erp-input[type=number] { width: 90px; }
        .qr-active { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; }
        .qr-foot { grid-column: 1 / -1; display: flex; justify-content: space-between; align-items: center; gap: 8px; border-top: 1px solid var(--erp-line-soft, #eef0f2); padding-top: 10px; }
        .qr-preview { font-size: 12px; color: var(--erp-muted); }
        .qr-preview b { display: inline-block; background: var(--erp-accent-soft, #ffedd5); color: var(--erp-acc, #c2410c); border-radius: 999px; padding: 2px 10px; margin-right: 6px; }
        .qr-err { color: var(--erp-bad, #b91c1c); font-size: 12px; margin: 4px 0 0; }
        .qr-del { position: relative; }
        .qr-del > summary { list-style: none; cursor: pointer; }
        .qr-del > summary::-webkit-details-marker { display: none; }
        .qr-del-pop { position: absolute; right: 0; bottom: calc(100% + 6px); z-index: 5; display: flex; align-items: center; gap: 8px; white-space: nowrap; background: var(--erp-surface, #fff); border: 1px solid var(--erp-line, #e6e8eb); border-radius: 10px; padding: 8px 10px; box-shadow: 0 10px 24px rgba(0,0,0,.12); font-size: 12.5px; }
        .qr-del-yes { background: var(--erp-bad, #b91c1c); border-color: var(--erp-bad, #b91c1c); color: #fff; }
        @media (max-width: 760px) { .qr-form { grid-template-columns: 1fr; } }
    </style>
@endpush
@push('scripts')
    @vite(['resources/js/admin/erp-crm.js'])
@endpush
@section('content')
    @php
        $canEdit = (bool) auth()->user()?->hasPermission('leads-inbox', 'edit');
        $isNewOld = old('_qr') === 'new';
    @endphp
    <div class="erp-page">
        <x-erp.page-header
            title="Respuestas rápidas"
            code="VTA1"
            :crumbs="[['Ventas', null], ['Bandeja de leads', route('admin.leads-inbox.index')], ['Respuestas rápidas', null]]">
            <a class="erp-btn" href="{{ route('admin.leads-inbox.index') }}">Volver a la bandeja</a>
        </x-erp.page-header>
        <p class="erp-subtitle qr-intro qr-vars">
            Son los botones naranjas del compositor del chat. Elige en qué canal aparece cada una: WhatsApp API, WhatsApp Web (QR) y/o Correo.
            Variables: <code>{nombre}</code> = nombre completo como está guardado (p. ej. «Lic Arturo Keri»), <code>{primer_nombre}</code> = solo el nombre sin título («Arturo») <code>{empresa}</code> y <code>{negocio}</code> = nombre del negocio abierto (si el lead tiene varios, al presionar la respuesta te pide elegir cuál). Escribe <b>/</b> en el chat para buscarlas.
        </p>

        @if (session('success'))<div class="crm-flash ok" role="status">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="crm-flash err" role="alert">{{ session('error') }}</div>@endif

        @unless ($supported)
            <div class="crm-flash err" role="alert">Falta ejecutar la migración (<code>php artisan migrate --force</code>) para poder configurar las respuestas. Mientras tanto la bandeja usa las de siempre.</div>
        @else
            <div class="qr-grid">
                @if ($canEdit)
                    <section class="erp-card qr-card qr-card--new">
                        <h3 class="erp-card-title" style="margin:0 0 10px;">Nueva respuesta rápida</h3>
                        @include('admin.leads-inbox.partials._quick_reply_form', ['reply' => null, 'useOld' => $isNewOld])
                    </section>
                @endif

                @forelse ($replies as $reply)
                    <section class="erp-card qr-card {{ $reply->is_active ? '' : 'is-off' }}" id="qr-{{ $reply->id }}">
                        @include('admin.leads-inbox.partials._quick_reply_form', ['reply' => $reply, 'useOld' => old('_qr') === (string) $reply->id])
                    </section>
                @empty
                    <p class="erp-subtitle">Aún no hay respuestas rápidas.</p>
                @endforelse
            </div>
        @endunless
    </div>
@endsection
