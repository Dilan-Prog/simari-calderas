{{--
    Ficha del lead: «Posible duplicado». Otros leads de ESTA MISMA bandeja con el mismo teléfono / WhatsApp
    (últimos 10 dígitos), correo o cliente. «Unificar» abre la confirmación (página aparte, sin JS: la ficha se
    reemplaza con innerHTML al cambiar de lead). Las coincidencias con la otra bandeja no salen aquí.
--}}
@php
    $lwDups = \App\Models\Lead::supportsMerge() ? app(\App\Services\LeadDuplicateService::class)->duplicatesOf($lead) : collect();
    $lwCanMerge = (bool) auth()->user()?->hasPermission('leads-inbox', 'edit');
    // Dentro de la Ficha del lead del Embudo (iframe) la confirmación también se abre incrustada.
    $lwDupExtra = array_filter([
        'embed' => request()->boolean('embed') ? 1 : null,
        'from'  => request('from') === 'embudo' ? 'embudo' : null,
    ]);
@endphp
@if ($lwDups->isNotEmpty())
    <style>
        .lw-dup { border-color: var(--erp-warn-dot, #f59e0b); background: var(--erp-warn-bg, #fef3c7); }
        .lw-dup h3 { color: var(--erp-warn, #a16207); display: flex; align-items: center; gap: 6px; }
        .lw-dup-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
        .lw-dup-item { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; padding: 8px; border-radius: 8px; background: var(--erp-surface, #fff); border: 1px solid var(--erp-line, #e5e7eb); }
        .lw-dup-main { min-width: 0; display: grid; gap: 2px; font-size: 12.5px; }
        .lw-dup-name { font-weight: 700; color: var(--erp-ink, #111827); text-decoration: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .lw-dup-name:hover { color: var(--erp-accent-dark, #c4480a); }
        .lw-dup-meta { color: var(--erp-muted, #6b7280); }
        .lw-dup-why { display: flex; flex-wrap: wrap; gap: 4px; }
        .lw-dup-why span { font-size: 11px; font-weight: 600; padding: 1px 6px; border-radius: 999px; background: var(--erp-warn-bg, #fef3c7); color: var(--erp-warn, #a16207); }
        .lw-dup-item .erp-btn { flex: none; }
    </style>
    <section class="lw-card lw-dup" data-lw-duplicates aria-label="Posible duplicado">
        <h3><span aria-hidden="true">⚠</span> Posible duplicado</h3>
        <ul class="lw-dup-list">
            @foreach ($lwDups as $row)
                @php $dup = $row['lead']; @endphp
                <li class="lw-dup-item">
                    <span class="lw-dup-main">
                        <a class="lw-dup-name" href="{{ route('admin.leads-inbox.index', ['lead' => $dup->id, 'inbox' => \App\Models\Lead::inboxOf($dup->source)] + $lwDupExtra) }}" title="Abrir lead #{{ $dup->id }}">{{ $dup->display_name }}</a>
                        <span class="lw-dup-meta">#{{ $dup->id }} · {{ $dup->source_label }} · {{ optional($dup->created_at)->format('d/m/Y') }} · {{ $dup->status_label }}</span>
                        <span class="lw-dup-why">@foreach ($row['reasons'] as $why)<span>{{ $why }}</span>@endforeach</span>
                    </span>
                    @if ($lwCanMerge)
                        <a class="erp-btn erp-btn--sm" href="{{ route('admin.leads-inbox.merge.confirm', [$lead->id, $dup->id] + $lwDupExtra) }}">Unificar</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
