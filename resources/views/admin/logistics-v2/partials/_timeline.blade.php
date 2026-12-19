{{-- Línea de tiempo (k: 'timeline' del diseño). $items = [[cuándo, quién, qué, color del punto?]]; $empty = texto sin movimientos. --}}
@if (count($items))
    <ol class="pyf-tl">
        @foreach ($items as $it)
            <li class="pyf-tl__i"><span class="pyf-tl__dot" style="background: {{ $it[3] ?? '#9ca3af' }}"></span><span class="pyf-tl__when">{{ $it[0] }}</span><span class="pyf-tl__who">{{ $it[1] }}</span><span class="pyf-tl__what">{{ $it[2] }}</span></li>
        @endforeach
    </ol>
@else
    <p class="pyf-empty">{{ $empty ?? 'Sin movimientos todavía.' }}</p>
@endif
