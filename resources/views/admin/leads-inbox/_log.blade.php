@php
    $__log = \App\Support\LeadLog::for($lead);
    $__kindColor = [
        'origen' => 'var(--erp-accent)', 'sitio' => 'var(--erp-muted)', 'whatsapp' => '#1f9d55', 'correo' => '#2b6cb0',
        'llamada' => '#b7791f', 'asignacion' => 'var(--erp-accent)', 'etapa' => 'var(--erp-accent)', 'estado' => 'var(--erp-accent)',
        'cliente' => '#1f9d55', 'nota' => '#b7791f', 'tarea' => '#2b6cb0', 'contacto' => 'var(--erp-muted)', 'sistema' => 'var(--erp-muted)',
    ];
@endphp
<style>
    /* Bitacora compacta: fecha arriba en gris, titulo en una linea y detalle recortado a 2 lineas (completo al pasar el mouse). */
    .lw-log-list { list-style: none; margin: 0; padding: 4px 10px 8px 14px; max-height: 340px; overflow-y: auto; font-size: 12px; line-height: 1.35; }
    .lw-log-item { position: relative; padding: 5px 0 7px 12px; border-left: 2px solid var(--erp-line); }
    .lw-log-item:last-child { padding-bottom: 2px; }
    .lw-log-item::before { content: ''; position: absolute; left: -4px; top: 9px; width: 6px; height: 6px; border-radius: 50%; background: var(--lw-dot, var(--erp-muted)); box-shadow: 0 0 0 2px var(--erp-card, #fff); }
    .lw-log-time { display: block; font-size: 10.5px; color: var(--erp-muted); font-variant-numeric: tabular-nums; letter-spacing: .01em; }
    .lw-log-title { display: block; font-size: 12px; font-weight: 600; color: var(--erp-ink, inherit); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .lw-log-detail { margin-top: 1px; font-size: 11.5px; color: var(--erp-muted); overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .lw-log-by { margin-top: 1px; font-size: 10.5px; color: var(--erp-muted); font-style: italic; }
    .lw-log-empty { padding: 8px 10px; font-size: 12px; color: var(--erp-muted); }
</style>
<details class="lw-card lw-sec lw-log" data-sec="bitacora">
    <summary class="lw-sec-h"><h3>Bitacora ({{ count($__log) }})</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
    <div class="lw-sec-b">
    @if (count($__log))
        <ul class="lw-log-list">
            @foreach ($__log as $__e)
                <li class="lw-log-item" style="--lw-dot: {{ $__kindColor[$__e['kind']] ?? 'var(--erp-muted)' }}">
                    <span class="lw-log-time">{{ $__e['at']->format('d/m/Y H:i') }}</span>
                    <span class="lw-log-title" title="{{ $__e['title'] }}">{{ $__e['title'] }}</span>
                    @if ($__e['detail'])<div class="lw-log-detail" title="{{ $__e['detail'] }}">{{ $__e['detail'] }}</div>@endif
                    @if ($__e['by'])<div class="lw-log-by">por {{ $__e['by'] }}</div>@endif
                </li>
            @endforeach
        </ul>
    @else
        <div class="lw-log-empty">Sin movimientos.</div>
    @endif
    </div>
</details>
