{{--
    Tarjeta «También está en Correo / Entrada» de la ficha del lead. Variable: $lead.
    Si el mismo contacto (mismo cliente, correo o teléfono / WhatsApp por sus últimos 10 dígitos) tiene leads en la
    OTRA bandeja, los lista con un enlace para abrirlos allá (Lead::crossInboxMatches). Solo lectura: nunca fusiona.
    Sin JS: la bandeja cambia de lead reemplazando el innerHTML de .lw-info, así que aquí solo hay enlaces normales.
    En la Ficha del lead del Embudo (iframe, ?embed=1) el enlace conserva embed=1.
--}}
@php
    $xMatches = $lead->crossInboxMatches();
@endphp
@if ($xMatches->isNotEmpty())
@php
    $xOther = $lead->otherInbox();
    $xToCorreo = $xOther === \App\Models\Lead::INBOX_CORREO;
    $xEmbed = request()->boolean('embed') ? ['embed' => 1] : [];
    $xAgo = fn ($at) => $at ? $at->locale('es')->diffForHumans() : null;
@endphp
<details class="lw-card lw-sec lw-xin" data-sec="otra-bandeja" open>
<summary class="lw-sec-h"><h3>{{ $xToCorreo ? 'También está en Correo' : 'También está en Entrada' }}@if ($xMatches->count() > 1) ({{ $xMatches->count() }})@endif</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
<div class="lw-sec-b">
    <p class="lw-muted">Este contacto también tiene {{ $xMatches->count() === 1 ? 'un lead' : 'leads' }} en el inbox de {{ $xToCorreo ? 'correo' : 'entrada' }}.</p>
    @foreach ($xMatches as $m)
        @php
            $url = route('admin.leads-inbox.index', ['inbox' => $xOther, 'lead' => $m->id] + $xEmbed);
            if ($xToCorreo) {
                $title = $m->cross_in_subject ?: ($m->cross_out_subject ?: 'Sin asunto');
                $n = (int) $m->cross_in_count + (int) $m->cross_out_count;
                $meta = [$n === 1 ? '1 correo' : $n . ' correos'];
                $btn = 'Ver correo';
            } else {
                $title = $m->source_label ?: 'Lead';
                $meta = [$m->display_name];
                $btn = $m->source === 'whatsapp' ? 'Ver chat' : 'Ver lead';
            }
            if ($ago = $xAgo($m->last_activity_at)) {
                $meta[] = ($xToCorreo ? 'último ' : 'último mensaje ') . $ago;
            }
            if (! $m->isOpen()) {
                $meta[] = $m->status_label;
            } elseif ($m->isInboxClosed()) {
                $meta[] = 'Cerrada';
            }
        @endphp
        <div class="lw-xin-row" data-xin-lead="{{ $m->id }}">
            <div class="lw-xin-main">
                <strong class="lw-xin-t" title="{{ $title }}">{{ $title }}</strong>
                <span class="lw-xin-m">{{ implode(' · ', array_filter($meta)) }}</span>
            </div>
            <a class="erp-btn erp-btn--sm lw-xin-btn" href="{{ $url }}">{{ $btn }}</a>
        </div>
    @endforeach
</div>
</details>
<style>
    .lw-xin-row { display: flex; align-items: center; gap: 8px; padding: 8px 0; border-top: 1px solid var(--erp-line-soft, #eef0f3); }
    .lw-xin-row:first-of-type { border-top: 0; }
    .lw-xin-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
    .lw-xin-t { font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .lw-xin-m { font-size: 12px; color: var(--erp-muted, #6b7280); }
    .lw-xin-btn { flex: none; white-space: nowrap; }
</style>
@endif
