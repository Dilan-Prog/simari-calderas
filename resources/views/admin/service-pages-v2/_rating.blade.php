{{-- Rating del servicio: promedio de las reseñas visibles que vienen de una encuesta. Se repinta tras cada cambio. $s = ServiceReviews::stat --}}
@php
    $avg = $s['average'];
    $full = $avg === null ? 0 : (int) round($avg);
@endphp
<div class="spx-rate">
    <div class="spx-rate__avg">
        <b>{{ $avg === null ? '—' : number_format($avg, 1) }}</b>
        <span class="lgx-stars" role="img" aria-label="{{ $avg === null ? 'Sin calificación' : number_format($avg, 1) . ' de 5 estrellas' }}"><span class="lgx-stars__on">{{ str_repeat('★', $full) }}</span>{{ str_repeat('★', 5 - $full) }}</span>
        <small>{{ $s['total'] ? $s['total'] . ($s['total'] === 1 ? ' servicio calificado' : ' servicios calificados') : 'Todavía sin calificaciones' }}</small>
    </div>
    <ul class="spx-rate__bars" aria-label="Calificaciones por estrellas">
        @for ($i = 5; $i >= 1; $i--)
            @php($n = (int) ($s['distribution'][(string) $i] ?? 0))
            <li><span>{{ $i }} ★</span><span class="spx-bar" aria-hidden="true"><i style="width: {{ $s['total'] ? round($n / $s['total'] * 100) : 0 }}%"></i></span><b>{{ $n }}</b></li>
        @endfor
    </ul>
    @include('admin.logistics-v2.partials._kv', ['rows' => [['Asociadas', $s['all']], ['Visibles en el sitio', $s['visible']], ['De encuesta', $s['survey']], ['Capturadas a mano', $s['manual']]]])
</div>
