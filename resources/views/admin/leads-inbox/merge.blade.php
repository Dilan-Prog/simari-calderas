@extends('admin.layouts.master')
@section('title')
    Unificar leads - Admin
@endsection
@push('styles')
    @vite(['resources/css/admin/pages/erp-core.css', 'resources/css/admin/pages/erp-crm.css'])
    <style>
        .lm-page { max-width: 980px; }
        .lm-why { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 14px; }
        .lm-why span { font-size: 12px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: var(--erp-warn-bg, #fef3c7); color: var(--erp-warn, #a16207); }
        .lm-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        @media (max-width: 760px) { .lm-grid { grid-template-columns: 1fr; } }
        .lm-opt { display: block; cursor: pointer; border: 2px solid var(--erp-line, #e5e7eb); border-radius: 12px; padding: 14px; background: var(--erp-surface, #fff); }
        .lm-opt:has(input:checked) { border-color: var(--erp-accent, #ff6213); box-shadow: 0 0 0 3px rgba(255, 98, 19, .12); }
        .lm-opt-head { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; font-weight: 700; }
        .lm-opt-head input { width: 18px; height: 18px; accent-color: var(--erp-accent, #ff6213); }
        .lm-keep-tag { margin-left: auto; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--erp-muted, #6b7280); }
        .lm-opt:has(input:checked) .lm-keep-tag { color: var(--erp-accent-dark, #c4480a); }
        .lm-kv { display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: 4px 10px; margin: 0; font-size: 13px; }
        .lm-kv dt { color: var(--erp-muted, #6b7280); }
        .lm-kv dd { margin: 0; overflow-wrap: anywhere; }
        .lm-has { margin: 10px 0 0; font-size: 12.5px; color: var(--erp-muted, #6b7280); }
        .lm-summary { margin-top: 16px; padding: 12px 14px; border-radius: 10px; border: 1px solid var(--erp-line, #e5e7eb); background: var(--erp-surface-2, #f8fafc); font-size: 13.5px; }
        .lm-summary p { margin: 0 0 6px; }
        .lm-summary p:last-child { margin-bottom: 0; }
        .lm-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; flex-wrap: wrap; }
    </style>
@endpush
@section('content')
    @php
        $back = array_filter([
            'lead'  => $lead->id,
            'inbox' => \App\Models\Lead::inboxOf($lead->source),
            'from'  => request('from') === 'embudo' ? 'embudo' : null,
            'embed' => request()->boolean('embed') ? 1 : null,
        ]);
        $otherOf = fn ($id) => (int) $id === (int) $lead->id ? $other : $lead;
        $bothChats = $lead->whatsapp_conversation_id && $other->whatsapp_conversation_id
            && (int) $lead->whatsapp_conversation_id !== (int) $other->whatsapp_conversation_id;
    @endphp
    <div class="erp-page lm-page">
        <x-erp.page-header title="Unificar leads duplicados" desc="Elige qué lead se queda. Lo del otro pasa a este y el otro queda archivado (no se borra)."
            :crumbs="[['Bandeja de leads', route('admin.leads-inbox.index', $back)], ['Unificar', null]]" />

        @if (session('error'))<div class="crm-flash err" role="alert">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="crm-flash err" role="alert">{{ $errors->first() }}</div>@endif

        @if ($reasons)
            <div class="lm-why" aria-label="Coincidencias">@foreach ($reasons as $why)<span>{{ $why }}</span>@endforeach</div>
        @endif

        <form method="POST" action="{{ route('admin.leads-inbox.merge.store', [$lead->id, $other->id]) }}" data-lm-form>
            @csrf
            @if (request('from') === 'embudo')<input type="hidden" name="from" value="embudo">@endif
            @if (request()->boolean('embed'))<input type="hidden" name="embed" value="1">@endif

            <div class="lm-grid">
                @foreach ($candidates as $c)
                    @php $sum = $summaries[$c->id]; $has = \App\Services\LeadMergeService::describe($sum); @endphp
                    <label class="lm-opt">
                        <span class="lm-opt-head">
                            <input type="radio" name="keep_id" value="{{ $c->id }}" @checked($keepId === (int) $c->id) required>
                            <span>{{ $c->display_name }} <small class="lm-kv-id">#{{ $c->id }}</small></span>
                            <span class="lm-keep-tag">Conservar este</span>
                        </span>
                        <dl class="lm-kv">
                            <dt>Canal</dt><dd>{{ $c->source_label }}</dd>
                            <dt>Creado</dt><dd>{{ optional($c->created_at)->format('d/m/Y H:i') ?: '—' }}</dd>
                            <dt>Estado</dt><dd>{{ $c->status_label }}</dd>
                            <dt>Teléfono</dt><dd>{{ $c->contact_phone ? \App\Support\PhoneFormat::pretty($c->contact_phone) : '—' }}</dd>
                            <dt>WhatsApp</dt><dd>{{ $c->whatsapp_display ? \App\Support\PhoneFormat::pretty($c->whatsapp_display) : '—' }}</dd>
                            <dt>Correo</dt><dd>{{ $c->contact_email ?: '—' }}</dd>
                            <dt>Empresa</dt><dd>{{ $c->contact_company ?: optional($c->customer)->company ?: '—' }}</dd>
                            <dt>Cliente</dt><dd>{{ $c->customer ? trim($c->customer->first_name . ' ' . $c->customer->last_name) : '—' }}</dd>
                            <dt>Responsable</dt><dd>{{ $c->assignee ? trim($c->assignee->first_name . ' ' . $c->assignee->last_name) : '—' }}</dd>
                        </dl>
                        <p class="lm-has">Tiene: {{ $has !== '' ? $has : 'nada más que sus datos de contacto' }}</p>
                    </label>
                @endforeach
            </div>

            <div class="lm-summary" aria-live="polite">
                @foreach ($candidates as $c)
                    @php $from = $otherOf($c->id); $moves = \App\Services\LeadMergeService::describe($summaries[$from->id]); @endphp
                    <div data-lm-if-keep="{{ $c->id }}" @if ($keepId !== (int) $c->id) hidden @endif>
                        <p><strong>Se conserva el lead #{{ $c->id }} ({{ $c->display_name }}).</strong></p>
                        <p>Pasa del lead #{{ $from->id }}: {{ $moves !== '' ? $moves : 'no tiene notas, tareas, llamadas, correos, negocios, cotizaciones ni etiquetas' }}. Los datos vacíos del lead #{{ $c->id }} se completan con los del #{{ $from->id }}; lo que ya tiene no cambia.</p>
                        <p>El lead #{{ $from->id }} queda archivado: sale de la bandeja, los conteos y el Embudo, y su enlace abre el lead #{{ $c->id }}.</p>
                    </div>
                @endforeach
                @if ($bothChats)
                    <p><strong>WhatsApp:</strong> los dos leads tienen chats distintos. Se conserva el chat del lead que se queda y el otro no se mezcla (queda una nota).</p>
                @endif
            </div>

            <div class="lm-actions">
                <a class="erp-btn" href="{{ route('admin.leads-inbox.index', $back) }}">Cancelar</a>
                <button type="submit" class="erp-btn erp-btn--primary">Unificar leads</button>
            </div>
        </form>
    </div>
    <script>
        (function () {
            var form = document.querySelector('[data-lm-form]');
            if (!form) return;
            form.addEventListener('change', function (e) {
                if (!e.target || e.target.name !== 'keep_id') return;
                form.querySelectorAll('[data-lm-if-keep]').forEach(function (el) {
                    el.hidden = el.getAttribute('data-lm-if-keep') !== e.target.value;
                });
            });
            // Doble clic: se envía una sola vez.
            form.addEventListener('submit', function () {
                var btn = form.querySelector('button[type="submit"]');
                if (btn) setTimeout(function () { btn.disabled = true; }, 0);
            });
        })();
    </script>
@endsection
